<?php

declare(strict_types=1);

namespace DockLingua\Migration\Wpml\Steps;

use DockLingua\Database\Tables;
use DockLingua\Migration\BatchStep;
use DockLingua\Migration\Wpml\WpmlData;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- One-off copy between tables.

/**
 * Keeps the ids of the source, so translations can be matched in the next step.
 */
final class StringsStep extends BatchStep
{
    public function __construct(private readonly WpmlData $data)
    {
    }

    public function id(): string
    {
        return 'strings';
    }

    public function label(): string
    {
        return __('Interface texts', 'docklingua');
    }

    public function description(): string
    {
        return __('Texts of the theme, plugins, forms, emails and settings, and URL slugs.', 'docklingua');
    }

    public function total(): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $this->data->table('strings')));
    }

    public function importable(): int
    {
        return $this->total();
    }

    protected function nextIds(int $cursor, int $limit): array
    {
        global $wpdb;

        return $wpdb->get_col($wpdb->prepare('SELECT id FROM %i WHERE id > %d ORDER BY id LIMIT %d', $this->data->table('strings'), $cursor, $limit));
    }

    protected function import(int $firstId, int $lastId): int
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO %i (id, domain, context, name, value, language, hash)
            SELECT id, context, gettext_context, name, value, language, MD5(CONCAT(context, '\n', gettext_context, '\n', name))
            FROM %i WHERE id BETWEEN %d AND %d",
            Tables::strings(),
            $this->data->table('strings'),
            $firstId,
            $lastId
        ));

        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE id BETWEEN %d AND %d', Tables::strings(), $firstId, $lastId));
    }
}
