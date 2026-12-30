<?php

declare(strict_types=1);

namespace DockLingua\Integrations\Acf;

use DockLingua\Content\ElementTranslator;
use DockLingua\Language\LanguageContext;
use DockLingua\Settings\FieldPolicy;
use DockLingua\Settings\FieldRule;
use DockLingua\Strings\StringRepository;
use DockLingua\Strings\StringTranslator;
use DockLingua\Support\Module;

defined('ABSPATH') || exit;

/**
 * Makes Advanced Custom Fields aware of languages: media and related content, field labels and translation rules.
 */
final class AcfFields implements Module
{
    /**
     * Key in which field definitions already keep the rule.
     */
    private const RULE_SETTING = 'wpml_cf_preferences';

    private const RULES = [
        0 => FieldRule::Ignore,
        1 => FieldRule::Copy,
        2 => FieldRule::Translate,
        3 => FieldRule::CopyOnce,
    ];

    /**
     * Key in which Polylang Pro keeps the rule, with its values.
     */
    private const POLYLANG_RULE_SETTING = 'translations';

    private const POLYLANG_RULES = [
        'ignore' => FieldRule::Ignore,
        'sync' => FieldRule::Copy,
        'translate' => FieldRule::Translate,
        'copy_once' => FieldRule::CopyOnce,
        'translate_once' => FieldRule::CopyOnce,
    ];

    private const MEDIA_TYPES = ['image', 'file', 'gallery'];
    private const POST_TYPES = ['image', 'file', 'gallery', 'post_object', 'relationship', 'page_link'];
    private const LABELS = ['label', 'instructions', 'placeholder', 'prepend', 'append', 'message', 'button_label'];

    /** @var array<int, int> */
    private array $groups = [];

    public function __construct(
        private readonly ElementTranslator $elements,
        private readonly StringTranslator $translator,
        private readonly StringRepository $strings,
        private readonly LanguageContext $context,
    ) {
    }

    public function register(): void
    {
        foreach (self::MEDIA_TYPES as $type) {
            add_filter("acf/load_value/type={$type}", $this->translateMedia(...));
        }

        add_filter('acf/load_field', $this->translateField(...));
        add_filter('acf/load_field_group', $this->translateGroup(...));
        add_action('acf/update_field_group', $this->registerLabels(...));
        add_action('acf/render_field_settings', $this->renderRuleSetting(...));
        add_filter('docklingua_field_rule', $this->fieldRule(...), 5, 2);
        add_filter('docklingua_copied_field', $this->translateCopiedValue(...), 10, 5);
    }

    public function translateMedia(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $this->translatePostId($value);
        }

        foreach ($value as $key => $item) {
            if (is_int($key) || in_array($key, ['id', 'ID'], true)) {
                $value[$key] = $this->translatePostId($item);
            }
        }

        return $value;
    }

    /**
     * @param array<string, mixed>|false $field
     * @return array<string, mixed>|false
     */
    public function translateField(array|false $field): array|false
    {
        if ($field === false || empty($field['ID']) || $this->isEditingFields()) {
            return $field;
        }

        $group = $this->groupOf((int) $field['ID']);

        foreach (self::LABELS as $name) {
            if ($group > 0 && is_string($field[$name] ?? null) && $field[$name] !== '') {
                $field[$name] = $this->translator->byName($this->domain($group), $this->stringName('field', (int) $field['ID'], $name, $field[$name])) ?? $field[$name];
            }
        }

        return $field;
    }

    /**
     * @param array<string, mixed>|false $group
     * @return array<string, mixed>|false
     */
    public function translateGroup(array|false $group): array|false
    {
        if ($group !== false && !empty($group['ID']) && !$this->isEditingFields()) {
            $group['title'] = $this->translator->byName($this->domain((int) $group['ID']), $this->stringName('group', (int) $group['ID'], 'title', (string) $group['title'])) ?? $group['title'];
        }

        return $group;
    }

    /**
     * @param array<string, mixed> $group
     */
    public function registerLabels(array $group): void
    {
        $domain = $this->domain((int) $group['ID']);
        $this->strings->register($domain, $this->stringName('group', (int) $group['ID'], 'title', (string) $group['title']), (string) $group['title']);

        $fields = acf_get_fields($group) ?: [];

        while ($fields !== []) {
            $field = array_shift($fields);
            $fields = array_merge($fields, (array) ($field['sub_fields'] ?? []), ...array_column((array) ($field['layouts'] ?? []), 'sub_fields'));

            foreach (self::LABELS as $name) {
                if (!empty($field['ID']) && is_string($field[$name] ?? null) && $field[$name] !== '') {
                    $this->strings->register($domain, $this->stringName('field', (int) $field['ID'], $name, $field[$name]), $field[$name]);
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $field
     */
    public function renderRuleSetting(array $field): void
    {
        acf_render_field_setting($field, [
            'label' => __('In translations', 'docklingua'),
            'instructions' => __('What happens with the value when a translation is saved.', 'docklingua'),
            'type' => 'select',
            'name' => self::RULE_SETTING,
            'default_value' => (int) array_search(self::POLYLANG_RULES[(string) ($field[self::POLYLANG_RULE_SETTING] ?? '')] ?? FieldRule::Translate, self::RULES, true),
            'choices' => [
                2 => __('Translate', 'docklingua'),
                1 => __('Copy from the original', 'docklingua'),
                3 => __('Copy once, then translate', 'docklingua'),
                0 => __('Leave alone', 'docklingua'),
            ],
        ], true);
    }

    /**
     * The field definition decides about fields without a rule of their own, and a reference ("_name") always goes with its field.
     */
    public function fieldRule(FieldRule $rule, string $key): FieldRule
    {
        if ($rule !== FieldRule::Ignore) {
            return $rule;
        }

        if (str_starts_with($key, '_')) {
            return $this->definition(substr($key, 1)) !== null && $this->fieldRule($rule, substr($key, 1)) !== FieldRule::Ignore ? FieldRule::Copy : $rule;
        }

        $field = $this->definition($key);

        return match (true) {
            isset($field[self::RULE_SETTING]) => self::RULES[(int) $field[self::RULE_SETTING]] ?? $rule,
            isset($field[self::POLYLANG_RULE_SETTING]) && is_string($field[self::POLYLANG_RULE_SETTING]) => self::POLYLANG_RULES[$field[self::POLYLANG_RULE_SETTING]] ?? $rule,
            default => $rule,
        };
    }

    /**
     * Copied fields that point to posts or terms have to point to their translations.
     */
    public function translateCopiedValue(mixed $value, string $key, string $elementType, int $sourceId, string $language): mixed
    {
        $reference = get_metadata($elementType, $sourceId, '_' . $key, true);
        $field = is_string($reference) && str_starts_with($reference, 'field_') ? acf_get_field($reference) : null;

        if (!is_array($field)) {
            return $value;
        }

        $translate = match (true) {
            in_array($field['type'], self::POST_TYPES, true) => fn (mixed $id): mixed => is_numeric($id) ? (string) $this->elements->postOrSelf((int) $id, $language) : $id,
            $field['type'] === 'taxonomy' => fn (mixed $id): mixed => is_numeric($id) ? (string) $this->elements->termOrSelf((int) $id, $language) : $id,
            default => null,
        };

        if ($translate === null) {
            return $value;
        }

        return is_array($value) ? array_map($translate, $value) : $translate($value);
    }

    /**
     * Rows of repeaters have keys such as "rows_0_title".
     *
     * @return array<string, mixed>|null
     */
    private function definition(string $key): ?array
    {
        $field = acf_get_field((string) preg_replace('/^.+_\d+_/', '', $key));

        return is_array($field) ? $field : null;
    }

    private function translatePostId(mixed $id): mixed
    {
        return is_int($id) || (is_string($id) && ctype_digit($id)) ? $this->elements->postOrSelf((int) $id) : $id;
    }

    private function groupOf(int $fieldId): int
    {
        if (!isset($this->groups[$fieldId])) {
            $id = $fieldId;

            while ($id > 0 && get_post_type($id) === 'acf-field') {
                $id = (int) wp_get_post_parent_id($id);
            }

            $this->groups[$fieldId] = get_post_type($id) === 'acf-field-group' ? $id : 0;
        }

        return $this->groups[$fieldId];
    }

    private function domain(int $group): string
    {
        return 'acf-field-group-' . $group;
    }

    private function stringName(string $kind, int $id, string $property, string $value): string
    {
        return "{$kind}-{$id}-{$property}-" . md5($value);
    }

    /**
     * Field definitions must be edited in their original language.
     */
    private function isEditingFields(): bool
    {
        return is_admin() && (($GLOBALS['typenow'] ?? '') === 'acf-field-group' || $this->context->isAll());
    }
}
