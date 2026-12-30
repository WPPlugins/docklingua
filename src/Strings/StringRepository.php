<?php

declare(strict_types=1);

namespace DockLingua\Strings;

use DockLingua\Database\Tables;
use DockLingua\Language\LanguageRepository;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The plugin owns these tables; runtime data goes through the object cache.

/**
 * Stores texts that do not belong to a post or a term: interface texts, options, form labels, URL bases.
 */
final class StringRepository
{
    private const CACHE_GROUP = 'docklingua';

    /** @var array<string, array<string, array{id: int, value: string}>> */
    private array $registered = [];

    public function __construct(private readonly LanguageRepository $languages)
    {
    }

    public static function hash(string $domain, string $name, string $context = ''): string
    {
        return md5($domain . "\n" . $context . "\n" . $name);
    }

    public function find(string $domain, string $name, string $context = ''): ?StringRecord
    {
        global $wpdb;

        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE hash = %s', Tables::strings(), self::hash($domain, $name, $context)));

        return $row === null ? null : StringRecord::fromRow($row);
    }

    public function get(int $id): ?StringRecord
    {
        global $wpdb;

        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', Tables::strings(), $id));

        return $row === null ? null : StringRecord::fromRow($row);
    }

    /**
     * Adds a string, or updates its text and marks existing translations as outdated.
     */
    public function register(string $domain, string $name, string $value, ?string $language = null, string $context = ''): int
    {
        global $wpdb;

        $hash = self::hash($domain, $name, $context);
        $known = $this->registeredIn($domain)[$hash] ?? null;

        if ($known !== null && $known['value'] === $value) {
            return $known['id'];
        }

        if ($known !== null) {
            $wpdb->update(Tables::strings(), ['value' => $value], ['id' => $known['id']]);
            $wpdb->update(
                Tables::stringTranslations(),
                ['status' => StringStatus::Outdated->value],
                ['string_id' => $known['id'], 'status' => StringStatus::Complete->value]
            );
            $id = $known['id'];
        } else {
            $wpdb->insert(Tables::strings(), [
                'domain' => $domain,
                'context' => $context,
                'name' => $name,
                'value' => $value,
                'language' => $language ?? $this->languages->default(),
                'hash' => $hash,
            ]);
            $id = (int) $wpdb->insert_id;
        }

        $this->registered[$domain][$hash] = ['id' => $id, 'value' => $value];
        $this->flushCache();

        return $id;
    }

    /**
     * Changes the language a text is written in. An empty language means text from the code, translatable into every language.
     */
    /**
     * Gives a string kept under a temporary name the name and domain its plugin registers it with, translations included.
     */
    public function adopt(string $fromDomain, string $fromName, string $domain, string $name, string $context = ''): void
    {
        global $wpdb;

        $hash = self::hash($domain, $name, $context);
        $orphan = $this->registeredIn($fromDomain)[self::hash($fromDomain, $fromName)] ?? null;

        if ($orphan === null || isset($this->registeredIn($domain)[$hash])) {
            return;
        }

        $wpdb->update(Tables::strings(), ['domain' => $domain, 'context' => $context, 'name' => $name, 'hash' => $hash], ['id' => $orphan['id']]);
        unset($this->registered[$fromDomain][self::hash($fromDomain, $fromName)]);
        $this->registered[$domain][$hash] = $orphan;
        $this->flushCache();
    }

    public function changeLanguage(int $id, string $language): void
    {
        global $wpdb;

        $wpdb->update(Tables::strings(), ['language' => $language], ['id' => $id]);
        $this->flushCache();
    }

    public function translation(int $stringId, string $language): ?string
    {
        global $wpdb;

        $value = $wpdb->get_var($wpdb->prepare('SELECT value FROM %i WHERE string_id = %d AND language = %s', Tables::stringTranslations(), $stringId, $language));

        return $value === null ? null : (string) $value;
    }

    public function saveTranslation(int $stringId, string $language, string $value, StringStatus $status = StringStatus::Complete): void
    {
        global $wpdb;

        if ($value === '') {
            $wpdb->delete(Tables::stringTranslations(), ['string_id' => $stringId, 'language' => $language]);
        } else {
            $wpdb->query($wpdb->prepare(
                'INSERT INTO %i (string_id, language, value, status) VALUES (%d, %s, %s, %s) ON DUPLICATE KEY UPDATE value = VALUES(value), status = VALUES(status)',
                Tables::stringTranslations(),
                $stringId,
                $language,
                $value,
                $status->value
            ));
        }

        $this->flushCache();
        do_action('docklingua_string_translated', $stringId, $language, $value);
    }

    /**
     * Translations that have to be applied at runtime.
     *
     * @return list<array{domain: string, context: string, name: string, value: string, translation: string, status: string}>
     */
    public function overrides(string $language): array
    {
        global $wpdb;

        $cached = wp_cache_get($this->cacheKey($language), self::CACHE_GROUP);

        if (is_array($cached)) {
            return $cached;
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT s.domain, s.context, s.name, s.value, t.value AS translation, t.status
            FROM %i AS t INNER JOIN %i AS s ON s.id = t.string_id
            WHERE t.language = %s AND s.language <> t.language AND t.status IN ('complete', 'outdated') AND t.value <> ''",
            Tables::stringTranslations(),
            Tables::strings(),
            $language
        ), ARRAY_A) ?: [];

        wp_cache_set($this->cacheKey($language), $rows, self::CACHE_GROUP, DAY_IN_SECONDS);

        return $rows;
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function search(string $language, string $phrase = '', string $domain = '', string $status = '', int $page = 1, int $perPage = 25): array
    {
        global $wpdb;

        $where = [$wpdb->prepare('s.language <> %s', $language)];

        if ($phrase !== '') {
            $like = '%' . $wpdb->esc_like($phrase) . '%';
            $where[] = $wpdb->prepare('(s.value LIKE %s OR t.value LIKE %s)', $like, $like);
        }

        if ($domain !== '') {
            $where[] = $wpdb->prepare('s.domain = %s', $domain);
        }

        if ($status === 'missing') {
            $where[] = 't.id IS NULL';
        } elseif ($status !== '') {
            $where[] = $wpdb->prepare('t.status = %s', $status);
        }

        $from = $wpdb->prepare('FROM %i AS s LEFT JOIN %i AS t ON t.string_id = s.id AND t.language = %s WHERE ', Tables::strings(), Tables::stringTranslations(), $language)
            . implode(' AND ', $where);

        // phpcs:disable WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Every condition above is prepared.
        $total = (int) $wpdb->get_var("SELECT COUNT(*) {$from}");
        $items = $wpdb->get_results(
            "SELECT s.id, s.domain, s.context, s.name, s.value, s.language, t.value AS translation, t.status {$from} "
            . $wpdb->prepare('ORDER BY s.domain, s.id LIMIT %d OFFSET %d', $perPage, ($page - 1) * $perPage),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL, PluginCheck.Security.DirectDB.UnescapedDBParameter

        return ['items' => $items ?: [], 'total' => $total];
    }

    /**
     * @return array<string, int> Number of strings per domain.
     */
    public function domains(): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare('SELECT domain, COUNT(*) AS total FROM %i GROUP BY domain ORDER BY domain', Tables::strings()));

        return array_map('intval', array_column($rows ?: [], 'total', 'domain'));
    }

    public function flushCache(): void
    {
        foreach ($this->languages->codes() as $code) {
            wp_cache_delete($this->cacheKey($code), self::CACHE_GROUP);
        }

        do_action('docklingua_strings_changed');
    }

    /**
     * @return array<string, array{id: int, value: string}>
     */
    private function registeredIn(string $domain): array
    {
        global $wpdb;

        if (!isset($this->registered[$domain])) {
            $this->registered[$domain] = [];

            foreach ($wpdb->get_results($wpdb->prepare('SELECT id, hash, value FROM %i WHERE domain = %s', Tables::strings(), $domain)) ?: [] as $row) {
                $this->registered[$domain][$row->hash] = ['id' => (int) $row->id, 'value' => (string) $row->value];
            }
        }

        return $this->registered[$domain];
    }

    private function cacheKey(string $language): string
    {
        return 'strings_' . $language;
    }
}
