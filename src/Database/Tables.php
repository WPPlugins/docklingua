<?php

declare(strict_types=1);

namespace DockLingua\Database;

defined('ABSPATH') || exit;

final class Tables
{
    public static function translations(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'docklingua_translations';
    }

    public static function strings(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'docklingua_strings';
    }

    public static function stringTranslations(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'docklingua_string_translations';
    }

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [self::translations(), self::strings(), self::stringTranslations()];
    }
}
