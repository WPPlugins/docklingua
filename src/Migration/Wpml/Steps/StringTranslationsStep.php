<?php

declare(strict_types=1);

namespace DockLingua\Migration\Wpml\Steps;

use DockLingua\Database\Tables;
use DockLingua\Migration\BatchStep;
use DockLingua\Migration\Wpml\WpmlData;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- One-off copy between tables.

final class StringTranslationsStep extends BatchStep
{
    public function __construct(private readonly WpmlData $data)
    {
    }

    public function id(): string
    {
        return 'string_translations';
    }

    public function label(): string
    {
        return __('Translations of interface texts', 'docklingua');
    }

    public function description(): string
    {
        return __('Translations with their status. Those identical to a language file are marked, so they do not slow the site down.', 'docklingua');
    }

    public function total(): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $this->data->table('string_translations')));
    }

    public function importable(): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i AS t INNER JOIN %i AS s ON s.id = t.string_id WHERE COALESCE(t.value, t.mo_string) IS NOT NULL',
            $this->data->table('string_translations'),
            $this->data->table('strings')
        ));
    }

    protected function nextIds(int $cursor, int $limit): array
    {
        global $wpdb;

        return $wpdb->get_col($wpdb->prepare('SELECT id FROM %i WHERE id > %d ORDER BY id LIMIT %d', $this->data->table('string_translations'), $cursor, $limit));
    }

    protected function import(int $firstId, int $lastId): int
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO %i (string_id, language, value, status)
            SELECT t.string_id, t.language, COALESCE(t.value, t.mo_string),
                CASE
                    WHEN t.value IS NULL OR t.value = t.mo_string THEN 'file'
                    WHEN t.status = 10 THEN 'complete'
                    WHEN t.status = 3 THEN 'outdated'
                    ELSE 'pending'
                END
            FROM %i AS t INNER JOIN %i AS s ON s.id = t.string_id
            WHERE t.id BETWEEN %d AND %d AND COALESCE(t.value, t.mo_string) IS NOT NULL",
            Tables::stringTranslations(),
            $this->data->table('string_translations'),
            Tables::strings(),
            $firstId,
            $lastId
        ));

        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i AS source INNER JOIN %i AS copy ON copy.string_id = source.string_id AND CAST(copy.language AS BINARY) = CAST(source.language AS BINARY) WHERE source.id BETWEEN %d AND %d',
            $this->data->table('string_translations'),
            Tables::stringTranslations(),
            $firstId,
            $lastId
        ));
    }
}
