<?php

declare(strict_types=1);

namespace DockLingua\Migration\Polylang;

use DockLingua\Migration\SourceLanguages;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Data of another plugin, read once during the migration.

/**
 * Read-only access to the settings, languages and string translations Polylang left in the database.
 */
final class PolylangData implements SourceLanguages
{
    public const LANGUAGE_TAXONOMY = 'language';
    public const TERM_LANGUAGE_TAXONOMY = 'term_language';
    public const POST_GROUPS = 'post_translations';
    public const TERM_GROUPS = 'term_translations';

    private const SETTINGS = 'polylang';
    private const STRINGS_META = '_pll_strings_translations';
    private const WPML_STRINGS = 'polylang_wpml_strings';
    private const ALWAYS_TRANSLATED_POST_TYPES = ['post', 'page', 'wp_block'];
    private const ALWAYS_TRANSLATED_TAXONOMIES = ['category', 'post_tag'];

    /** @var list<array{id: int, name: string, slug: string, locale: string, rtl: bool, flag: string, active: bool}>|null */
    private ?array $languages = null;

    /** @var array<string, array<string, string>>|null */
    private ?array $dictionaries = null;

    /** @var list<string>|null */
    private ?array $postTypesWithLanguage = null;

    /** @var list<string>|null */
    private ?array $taxonomiesWithLanguage = null;

    public function setting(string $key, mixed $default = null): mixed
    {
        $settings = get_option(self::SETTINGS, []);

        return is_array($settings) ? $settings[$key] ?? $default : $default;
    }

    public function isComplete(): bool
    {
        return (string) $this->setting('default_lang', '') !== '' && $this->languageCodes() !== [];
    }

    /**
     * Languages in the order Polylang shows them.
     *
     * @return list<array{id: int, name: string, slug: string, locale: string, rtl: bool, flag: string, active: bool}>
     */
    public function languages(): array
    {
        global $wpdb;

        if ($this->languages !== null) {
            return $this->languages;
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT terms.term_id, terms.name, terms.slug, taxonomy.description FROM %i AS terms INNER JOIN %i AS taxonomy ON taxonomy.term_id = terms.term_id
            WHERE taxonomy.taxonomy = %s ORDER BY terms.term_group, terms.term_id',
            $wpdb->terms,
            $wpdb->term_taxonomy,
            self::LANGUAGE_TAXONOMY
        )) ?: [];

        $this->languages = [];

        foreach ($rows as $row) {
            $data = $this->unserialize((string) $row->description);
            $this->languages[] = [
                'id' => (int) $row->term_id,
                'name' => (string) $row->name,
                'slug' => (string) $row->slug,
                'locale' => (string) ($data['locale'] ?? $row->slug),
                'rtl' => !empty($data['rtl']),
                'flag' => (string) ($data['flag_code'] ?? ''),
                'active' => ($data['active'] ?? true) !== false,
            ];
        }

        return $this->languages;
    }

    /**
     * @return list<string>
     */
    public function languageCodes(): array
    {
        return array_column($this->languages(), 'slug');
    }

    public function locales(): array
    {
        return array_column($this->languages(), 'slug', 'locale');
    }

    public function defaultLanguage(): string
    {
        return (string) $this->setting('default_lang', '');
    }

    /**
     * Translated strings of each language: original text => translation.
     *
     * @return array<string, array<string, string>>
     */
    public function dictionaries(): array
    {
        global $wpdb;

        if ($this->dictionaries !== null) {
            return $this->dictionaries;
        }

        $this->dictionaries = [];

        foreach ($this->languages() as $language) {
            $stored = $wpdb->get_var($wpdb->prepare(
                'SELECT meta_value FROM %i WHERE term_id = %d AND meta_key = %s ORDER BY meta_id LIMIT 1',
                $wpdb->termmeta,
                $language['id'],
                self::STRINGS_META
            ));
            $dictionary = [];

            foreach ($this->unserialize((string) $stored) as $pair) {
                if (is_array($pair) && isset($pair[0], $pair[1]) && is_scalar($pair[0]) && is_scalar($pair[1]) && (string) $pair[0] !== '' && (string) $pair[1] !== '') {
                    $dictionary[(string) $pair[0]] ??= (string) $pair[1];
                }
            }

            $this->dictionaries[$language['slug']] = $dictionary;
        }

        return $this->dictionaries;
    }

    /**
     * Texts registered by plugins through the WPML functions Polylang offers.
     *
     * @return list<array{context: string, name: string, string: string}>
     */
    public function wpmlStrings(): array
    {
        $strings = [];

        foreach ((array) get_option(self::WPML_STRINGS, []) as $entry) {
            if (is_array($entry) && isset($entry['context'], $entry['name'], $entry['string']) && is_scalar($entry['string'])) {
                $strings[] = ['context' => (string) $entry['context'], 'name' => (string) $entry['name'], 'string' => (string) $entry['string']];
            }
        }

        return $strings;
    }

    /**
     * @return list<string>
     */
    public function translatedPostTypes(): array
    {
        $model = $this->model();

        if ($model !== null && method_exists($model, 'get_translated_post_types')) {
            return array_values(array_map('strval', (array) $model->get_translated_post_types()));
        }

        $types = array_merge(self::ALWAYS_TRANSLATED_POST_TYPES, array_map('strval', (array) $this->setting('post_types', [])));

        if ($this->setting('media_support')) {
            $types[] = 'attachment';
        }

        // Types that themes and plugins added with a filter of Polylang are found by the languages of their posts.
        return array_values(array_unique(array_merge($types, $this->postTypesWithLanguage())));
    }

    /**
     * @return list<string>
     */
    public function translatedTaxonomies(): array
    {
        $model = $this->model();

        if ($model !== null && method_exists($model, 'get_translated_taxonomies')) {
            return array_values(array_map('strval', (array) $model->get_translated_taxonomies()));
        }

        $taxonomies = array_merge(self::ALWAYS_TRANSLATED_TAXONOMIES, array_map('strval', (array) $this->setting('taxonomies', [])));

        // Taxonomies that themes and plugins added with a filter of Polylang are found by the languages of their terms.
        return array_values(array_unique(array_merge($taxonomies, $this->taxonomiesWithLanguage())));
    }

    /**
     * Post types with at least one post that has a language in Polylang's data.
     *
     * @return list<string>
     */
    private function postTypesWithLanguage(): array
    {
        global $wpdb;

        return $this->postTypesWithLanguage ??= array_map('strval', $wpdb->get_col($wpdb->prepare(
            'SELECT DISTINCT posts.post_type FROM %i AS posts
            INNER JOIN %i AS relationships ON relationships.object_id = posts.ID
            INNER JOIN %i AS language ON language.term_taxonomy_id = relationships.term_taxonomy_id
            WHERE language.taxonomy = %s',
            $wpdb->posts,
            $wpdb->term_relationships,
            $wpdb->term_taxonomy,
            self::LANGUAGE_TAXONOMY
        )) ?: []);
    }

    /**
     * Taxonomies with at least one term that has a language in Polylang's data.
     *
     * @return list<string>
     */
    private function taxonomiesWithLanguage(): array
    {
        global $wpdb;

        return $this->taxonomiesWithLanguage ??= array_map('strval', $wpdb->get_col($wpdb->prepare(
            'SELECT DISTINCT terms.taxonomy FROM %i AS terms
            INNER JOIN %i AS relationships ON relationships.object_id = terms.term_id
            INNER JOIN %i AS language ON language.term_taxonomy_id = relationships.term_taxonomy_id
            WHERE language.taxonomy = %s AND terms.taxonomy NOT IN (%s, %s, %s, %s)',
            $wpdb->term_taxonomy,
            $wpdb->term_relationships,
            $wpdb->term_taxonomy,
            self::TERM_LANGUAGE_TAXONOMY,
            self::LANGUAGE_TAXONOMY,
            self::TERM_LANGUAGE_TAXONOMY,
            self::POST_GROUPS,
            self::TERM_GROUPS
        )) ?: []);
    }

    /**
     * Options whose texts Polylang translates, with the keys it translates, when Polylang runs in this request.
     *
     * @return array<string, mixed> Option name => true for a plain value, or a tree of keys where "*" matches anything.
     */
    public function translatedOptions(): array
    {
        global $wp_filter;

        $options = [];

        foreach ((array) $wp_filter as $hook => $callbacks) {
            if (!str_starts_with((string) $hook, 'option_') || !is_object($callbacks) || !isset($callbacks->callbacks)) {
                continue;
            }

            foreach ((array) $callbacks->callbacks as $priority) {
                foreach ((array) $priority as $callback) {
                    $function = $callback['function'] ?? null;

                    if (is_array($function) && is_object($function[0] ?? null) && get_class($function[0]) === 'PLL_Translate_Option') {
                        $keys = (fn (): mixed => $this->keys ?? [])->call($function[0]); // phpcs:ignore -- The keys are only kept in a private property.
                        $options[substr((string) $hook, 7)] = is_array($keys) && $keys !== [] ? $keys : true;
                    }
                }
            }
        }

        return $options;
    }

    public function isRunning(): bool
    {
        return defined('POLYLANG_VERSION') && function_exists('PLL') && is_object(PLL());
    }

    /**
     * @return array<string, mixed>
     */
    private function unserialize(string $value): array
    {
        if (!is_serialized($value)) {
            return [];
        }

        $data = @unserialize(trim($value), ['allowed_classes' => false]); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors -- Data written by Polylang; objects are refused.

        return is_array($data) ? $data : [];
    }

    private function model(): ?object
    {
        if (!$this->isRunning()) {
            return null;
        }

        $model = PLL()->model ?? null;

        return is_object($model) ? $model : null;
    }
}
