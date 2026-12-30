<?php

declare(strict_types=1);

namespace DockLingua\Compat\Polylang;

use DockLingua\Database\ElementType;
use DockLingua\Database\Tables;
use DockLingua\Database\TranslationRepository;
use DockLingua\Frontend\AlternateLinks;
use DockLingua\Language\LanguageContext;
use DockLingua\Language\LanguageRepository;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Settings\Settings;
use DockLingua\Strings\StringRepository;
use DockLingua\Strings\StringTranslator;
use DockLingua\Support\Request;
use DockLingua\Url\UrlConverter;
use WP_Error;
use WP_Term;

defined('ABSPATH') || exit;

/**
 * Answers the questions plugins and themes ask through the Polylang API.
 */
final class PolylangApi
{
    /** Domain of texts translated by Polylang whose theme or plugin has not registered them again yet. */
    public const STRING_DOMAIN = 'Polylang';

    private const NOT_LISTED = ['nav_menu_item', 'nav_menu'];

    /** @var array<string, LanguageView>|null */
    private ?array $views = null;

    /** @var array<string, int>|null */
    private ?array $postCounts = null;

    public function __construct(
        private readonly LanguageContext $context,
        private readonly LanguageRepository $languages,
        private readonly TranslationRepository $translations,
        private readonly StringRepository $strings,
        private readonly StringTranslator $translator,
        private readonly ContentPolicy $policy,
        private readonly UrlConverter $urls,
        private readonly AlternateLinks $links,
        private readonly Settings $settings,
        private readonly Request $request,
    ) {
    }

    /**
     * @return array<string, LanguageView>
     */
    public function languages(): array
    {
        if ($this->views === null) {
            $this->views = [];
            $position = 0;

            foreach ($this->languages->all() as $code => $language) {
                $this->views[$code] = new LanguageView($language, ++$position, $this->urls->home($code));
            }
        }

        return $this->views;
    }

    public function current(): ?LanguageView
    {
        $code = $this->context->current();

        return $this->context->isAll() ? null : $this->languages()[$code] ?? null;
    }

    public function default(): ?LanguageView
    {
        return $this->languages()[$this->context->default()] ?? null;
    }

    /**
     * Finds a language by its code, locale, W3C tag or id, as Polylang does.
     */
    public function find(mixed $value): ?LanguageView
    {
        if ($value instanceof LanguageView) {
            return $this->languages()[$value->slug] ?? null;
        }

        if (is_object($value) && isset($value->slug)) {
            $value = $value->slug;
        }

        if (!is_scalar($value) || (string) $value === '') {
            return null;
        }

        foreach ($this->languages() as $language) {
            if (in_array((string) $value, [$language->slug, $language->locale, $language->w3c, (string) $language->term_id], true)) {
                return $language;
            }
        }

        return null;
    }

    /**
     * A property of the language, the language itself for "OBJECT", or false as Polylang returns for an unknown language.
     */
    public function field(?LanguageView $language, string $field): mixed
    {
        if ($language === null) {
            return false;
        }

        return $field === \OBJECT ? $language : $language->get_prop($field);
    }

    public function translation(ElementType $type, int $id, mixed $language): int
    {
        $code = $this->find($language === '' || $language === null ? $this->current() ?? $this->default() : $language)?->slug;

        return $code === null || $id <= 0 ? 0 : (int) $this->translations->translatedId($type, $id, $code);
    }

    public function elementLanguage(ElementType $type, int $id): ?LanguageView
    {
        $code = $id > 0 ? $this->translations->language($type, $id) : null;

        return $code === null ? null : $this->languages()[$code] ?? null;
    }

    /**
     * @return array<string, int>
     */
    public function elementTranslations(ElementType $type, int $id): array
    {
        $translations = [];

        foreach ($this->translations->translations($type, $id) as $code => $record) {
            if (isset($this->languages()[$code])) {
                $translations[(string) $code] = $record->elementId;
            }
        }

        return $translations;
    }

    public function setLanguage(ElementType $type, int $id, mixed $language): bool
    {
        $code = $this->find($language)?->slug;
        $subtype = $this->subtype($type, $id);

        if ($code === null || $subtype === null || !$this->isTranslated($type, $subtype)) {
            return false;
        }

        $current = $this->translations->find($type, $id);

        if ($current?->language !== $code) {
            $this->translations->save($type, $subtype, $id, $code, $current !== null && !isset($this->translations->group($current->groupId)[$code]) ? $current->groupId : null);
        }

        return true;
    }

    /**
     * Links the given items as translations of each other.
     *
     * @param array<mixed> $translations Item ids keyed by language.
     * @return array<string, int>
     */
    public function saveTranslations(ElementType $type, array $translations): array
    {
        $ids = [];

        foreach ($translations as $code => $id) {
            if (isset($this->languages()[(string) $code]) && (int) $id > 0 && $this->subtype($type, (int) $id) !== null) {
                $ids[(string) $code] = (int) $id;
            }
        }

        if ($ids === []) {
            return [];
        }

        $group = null;

        foreach ($ids as $id) {
            $group ??= $this->translations->find($type, $id)?->groupId;
        }

        $originalLanguage = isset($ids[$this->context->default()]) ? $this->context->default() : (string) array_key_first($ids);

        foreach ($ids as $code => $id) {
            $this->translations->save($type, (string) $this->subtype($type, $id), $id, $code, $group, $code === $originalLanguage ? null : $originalLanguage);
            $group ??= $this->translations->find($type, $id)?->groupId;
        }

        return $ids;
    }

    public function homeUrl(mixed $language = ''): string
    {
        $code = $this->find($language === '' ? $this->current() ?? $this->default() : $language)?->slug;

        return $code === null ? home_url('/') : $this->urls->home($code);
    }

    public function switchLanguageInLink(string $url, mixed $language): string
    {
        $code = $this->find($language)?->slug;

        return $code === null ? $url : $this->urls->convert($url, $code);
    }

    public function languageOfUrl(string $url = ''): ?LanguageView
    {
        return $url === '' ? $this->current() : $this->find($this->urls->languageFromUrl($url) ?? $this->context->default());
    }

    /**
     * Address of the current page in the given language, or an empty string when it is not translated.
     */
    public function translationUrl(mixed $language): string
    {
        $code = $this->find($language)?->slug;

        return $code === null ? '' : (string) ($this->links->all()[$code] ?? '');
    }

    public function translate(string $text, mixed $language = null): string
    {
        $code = $this->find($language ?? $this->current() ?? $this->default())?->slug;

        return $text === '' ? $text : $this->translator->byTextAnywhere($text, $code) ?? $text;
    }

    /**
     * Texts are only collected in the admin panel, so page views never write to the database.
     */
    public function registerString(string $name, string $text, string $group): void
    {
        if ($text === '' || !$this->request->isAdminScreen()) {
            return;
        }

        $group = $group === '' ? self::STRING_DOMAIN : $group;
        $this->strings->adopt(self::STRING_DOMAIN, $text, $group, $name);
        $this->strings->register($group, $name, $text);
    }

    /**
     * @return array<string, string>
     */
    public function translatedPostTypes(): array
    {
        $types = array_diff($this->policy->postTypes(), self::NOT_LISTED);

        return array_combine($types, $types);
    }

    /**
     * @return array<string, string>
     */
    public function translatedTaxonomies(): array
    {
        $taxonomies = array_diff($this->policy->taxonomies(), self::NOT_LISTED);

        return array_combine($taxonomies, $taxonomies);
    }

    /**
     * @param array<string>|string $names
     */
    public function isTranslated(ElementType $type, array|string $names): bool
    {
        $translated = $type === ElementType::Term ? $this->translatedTaxonomies() : $this->translatedPostTypes();

        return array_intersect((array) $names, $translated) !== [];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return list<mixed>
     */
    public function languagesList(array $arguments = []): array
    {
        $arguments = wp_parse_args($arguments, ['hide_empty' => false, 'hide_default' => false, 'fields' => 'slug']);
        $list = [];

        foreach ($this->languages() as $code => $language) {
            if (($arguments['hide_empty'] && !$this->hasPosts($code)) || ($arguments['hide_default'] && $code === $this->context->default())) {
                continue;
            }

            $list[] = $arguments['fields'] === '' || $arguments['fields'] === null ? $language : $language->get_prop((string) $arguments['fields']);
        }

        return $list;
    }

    public function hasPosts(string $code): bool
    {
        global $wpdb;

        if ($this->postCounts === null) {
            $types = $this->policy->postTypes();
            $this->postCounts = $types === [] ? [] : array_map('intval', array_column($wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB -- One placeholder per post type.
                'SELECT translation.language, COUNT(*) AS total FROM %i AS translation INNER JOIN %i AS post ON post.ID = translation.element_id
                WHERE translation.element_type = %s AND post.post_status = %s AND post.post_type IN (' . implode(',', array_fill(0, count($types), '%s')) . ') GROUP BY translation.language',
                Tables::translations(),
                $wpdb->posts,
                ElementType::Post->value,
                'publish',
                ...$types
            ), ARRAY_A) ?: [], 'total', 'language'));
        }

        return ($this->postCounts[$code] ?? 0) > 0;
    }

    /**
     * @param array<string, mixed> $arguments
     */
    public function countPosts(mixed $language, array $arguments = []): int
    {
        global $wpdb;

        $code = $this->find($language)?->slug;
        $arguments = wp_parse_args($arguments, ['post_type' => 'post']);

        if ($code === null) {
            return 0;
        }

        $types = array_map('strval', (array) $arguments['post_type']);

        return (int) $wpdb->get_var($wpdb->prepare( // phpcs:ignore WordPress.DB -- One placeholder per post type.
            'SELECT COUNT(*) FROM %i AS translation INNER JOIN %i AS post ON post.ID = translation.element_id
            WHERE translation.element_type = %s AND translation.language = %s AND post.post_status = %s AND post.post_type IN (' . implode(',', array_fill(0, count($types), '%s')) . ')',
            Tables::translations(),
            $wpdb->posts,
            ElementType::Post->value,
            $code,
            'publish',
            ...$types
        ));
    }

    /**
     * Values of Polylang settings, as far as DockLingua has them.
     *
     * @return array<string, mixed>
     */
    public function options(): array
    {
        return [
            'default_lang' => $this->context->default(),
            'force_lang' => 1,
            'hide_default' => !$this->settings->enabled('default_in_directory'),
            'rewrite' => 1,
            'redirect_lang' => 1,
            'browser' => 0,
            'media_support' => $this->policy->isPostTypeTranslatable('attachment'),
            'post_types' => array_values($this->translatedPostTypes()),
            'taxonomies' => array_values($this->translatedTaxonomies()),
            'sync' => [],
        ];
    }

    /**
     * @param array<string, mixed> $post
     */
    public function insertPost(array $post, mixed $language): int|WP_Error
    {
        $id = wp_insert_post($post, true);

        if (!is_wp_error($id)) {
            $this->setLanguage(ElementType::Post, $id, $language);
            $this->linkTranslations(ElementType::Post, $id, $post['translations'] ?? []);
        }

        return $id;
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>|WP_Error
     */
    public function insertTerm(string $name, string $taxonomy, mixed $language, array $arguments = []): array|WP_Error
    {
        $term = wp_insert_term($name, $taxonomy, $arguments);

        if (!is_wp_error($term)) {
            $this->setLanguage(ElementType::Term, (int) $term['term_id'], $language);
            $this->linkTranslations(ElementType::Term, (int) $term['term_id'], $arguments['translations'] ?? []);
        }

        return $term;
    }

    /**
     * @param mixed $translations Ids keyed by language.
     */
    public function linkTranslations(ElementType $type, int $id, mixed $translations): void
    {
        $language = $this->elementLanguage($type, $id);

        if ($language !== null && is_array($translations) && $translations !== []) {
            $this->saveTranslations($type, [$language->slug => $id] + $translations);
        }
    }

    private function subtype(ElementType $type, int $id): ?string
    {
        if ($type === ElementType::Post) {
            $postType = get_post_type($id);

            return $postType === false ? null : $postType;
        }

        $term = get_term($id);

        return $term instanceof WP_Term ? $term->taxonomy : null;
    }
}
