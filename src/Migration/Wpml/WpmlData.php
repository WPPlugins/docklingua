<?php

declare(strict_types=1);

namespace DockLingua\Migration\Wpml;

use DockLingua\Migration\SourceLanguages;

defined('ABSPATH') || exit;

/**
 * Read-only access to the settings and tables WPML left in the database.
 */
final class WpmlData implements SourceLanguages
{
    private const SETTINGS = 'icl_sitepress_settings';

    public function table(string $name): string
    {
        global $wpdb;

        return $wpdb->prefix . 'icl_' . $name;
    }

    public function hasTable(string $name): bool
    {
        global $wpdb;

        $table = $this->table($name);

        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        $settings = get_option(self::SETTINGS, []);

        return is_array($settings) ? $settings[$key] ?? $default : $default;
    }

    /**
     * Tables are created on activation; only a finished setup has languages to migrate.
     */
    public function isComplete(): bool
    {
        return (string) $this->setting('default_language', '') !== '' && $this->hasTable('languages') && $this->hasTable('translations');
    }

    /**
     * @return list<string>
     */
    public function languageCodes(): array
    {
        global $wpdb;

        $codes = array_map('strval', $wpdb->get_col($wpdb->prepare('SELECT code FROM %i WHERE active = 1 ORDER BY id', $this->table('languages')))); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $order = array_values(array_intersect((array) $this->setting('languages_order', []), $codes));

        return array_merge($order, array_values(array_diff($codes, $order)));
    }

    /**
     * Locale of a language, or an empty string when WPML does not name one.
     */
    public function locale(string $code): string
    {
        global $wpdb;

        $mapped = $wpdb->get_var($wpdb->prepare('SELECT locale FROM %i WHERE code = %s', $this->table('locale_map'), $code)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

        return (string) ($mapped ?: $wpdb->get_var($wpdb->prepare('SELECT default_locale FROM %i WHERE code = %s', $this->table('languages'), $code))); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }

    public function locales(): array
    {
        $locales = [];

        foreach ($this->languageCodes() as $code) {
            $locales[$this->locale($code) ?: $code] = $code;
        }

        return $locales;
    }
}
