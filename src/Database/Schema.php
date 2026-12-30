<?php

declare(strict_types=1);

namespace DockLingua\Database;

defined('ABSPATH') || exit;

final class Schema
{
    private const VERSION = '1';
    public const OPTION = 'docklingua_db_version';

    public function install(): void
    {
        global $wpdb;

        if (get_option(self::OPTION) === self::VERSION) {
            return;
        }

        $charset = $wpdb->get_charset_collate();

        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        dbDelta('CREATE TABLE ' . Tables::translations() . " (
            translation_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            element_type varchar(10) NOT NULL,
            subtype varchar(64) NOT NULL DEFAULT '',
            element_id bigint(20) unsigned NOT NULL,
            group_id bigint(20) unsigned NOT NULL,
            language varchar(10) NOT NULL,
            source_language varchar(10) DEFAULT NULL,
            needs_update tinyint(1) NOT NULL DEFAULT 0,
            PRIMARY KEY  (translation_id),
            UNIQUE KEY element (element_type,element_id),
            UNIQUE KEY group_language (group_id,language),
            KEY language (language)
        ) {$charset};");

        dbDelta('CREATE TABLE ' . Tables::strings() . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            domain varchar(160) NOT NULL,
            context varchar(191) NOT NULL DEFAULT '',
            name text NOT NULL,
            value longtext NOT NULL,
            language varchar(10) NOT NULL,
            hash char(32) NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY hash (hash),
            KEY domain (domain)
        ) {$charset};");

        dbDelta('CREATE TABLE ' . Tables::stringTranslations() . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            string_id bigint(20) unsigned NOT NULL,
            language varchar(10) NOT NULL,
            value longtext NOT NULL,
            status varchar(10) NOT NULL DEFAULT 'complete',
            PRIMARY KEY  (id),
            UNIQUE KEY string_language (string_id,language),
            KEY language_status (language,status)
        ) {$charset};");

        update_option(self::OPTION, self::VERSION, true);
    }

    public function truncate(): void
    {
        global $wpdb;

        foreach (Tables::all() as $table) {
            $wpdb->query($wpdb->prepare('TRUNCATE TABLE %i', $table)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }
}
