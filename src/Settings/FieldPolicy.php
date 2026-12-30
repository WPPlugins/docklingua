<?php

declare(strict_types=1);

namespace DockLingua\Settings;

defined('ABSPATH') || exit;

/**
 * Decides what happens with custom fields when an original is saved or translated.
 */
final class FieldPolicy
{
    public const POST_FIELDS_OPTION = 'docklingua_post_fields';
    public const TERM_FIELDS_OPTION = 'docklingua_term_fields';

    /** @var array<string, array<string, string>> */
    private array $rules = [];

    public function __construct(private readonly ConfigFiles $configFiles)
    {
    }

    public function postField(string $key): FieldRule
    {
        return $this->rule(self::POST_FIELDS_OPTION, $key);
    }

    public function termField(string $key): FieldRule
    {
        return $this->rule(self::TERM_FIELDS_OPTION, $key);
    }

    /**
     * @return array<string, string>
     */
    public function rules(string $option): array
    {
        return $this->rules[$option] ??= array_merge($this->configFiles->fieldRules($option), (array) get_option($option, []));
    }

    /**
     * @param array<string, string> $rules
     */
    public function save(string $option, array $rules): void
    {
        update_option($option, $rules, false);
        unset($this->rules[$option]);
    }

    /**
     * Changes single rules and leaves the others as they are.
     *
     * @param array<string, FieldRule> $changes
     */
    public function change(string $option, array $changes): void
    {
        $this->save($option, array_merge((array) get_option($option, []), array_map(static fn (FieldRule $rule): string => $rule->value, $changes)));
    }

    private function rule(string $option, string $key): FieldRule
    {
        $rule = FieldRule::tryFrom((string) ($this->rules($option)[$key] ?? '')) ?? FieldRule::Ignore;

        return apply_filters('docklingua_field_rule', $rule, $key, $option);
    }
}
