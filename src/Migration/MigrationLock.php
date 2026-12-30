<?php

declare(strict_types=1);

namespace DockLingua\Migration;

defined('ABSPATH') || exit;

/**
 * Stops two browser tabs from copying the same data at once.
 */
final class MigrationLock
{
    public const OPTION = 'docklingua_migration_lock';
    private const LIFETIME = 120;

    public function acquire(): bool
    {
        global $wpdb;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery -- The options API cannot do this atomically.
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d', $wpdb->options, self::OPTION, time() - self::LIFETIME));
        $inserted = $wpdb->query($wpdb->prepare("INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $wpdb->options, self::OPTION, (string) time()));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery

        return $inserted === 1;
    }

    public function release(): void
    {
        global $wpdb;

        $wpdb->delete($wpdb->options, ['option_name' => self::OPTION]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }
}
