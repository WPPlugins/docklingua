<?php

declare(strict_types=1);

namespace DockLingua;

use DockLingua\Content\ElementMeta;
use DockLingua\Database\Schema;
use DockLingua\Database\Tables;
use DockLingua\Migration\MigrationLock;
use DockLingua\Migration\MigrationState;
use DockLingua\Settings\ConfigFiles;
use DockLingua\Settings\FieldPolicy;
use DockLingua\Settings\Settings;
use DockLingua\Strings\OptionStrings;
use DockLingua\Strings\ScriptTranslations;

defined('ABSPATH') || exit;

/**
 * Removes the data of DockLingua when the plugin is deleted, but only where the administrator asked for it.
 */
final class Uninstaller
{
    private const OPTIONS = [
        Settings::OPTION,
        FieldPolicy::POST_FIELDS_OPTION,
        FieldPolicy::TERM_FIELDS_OPTION,
        OptionStrings::OPTION,
        MigrationState::OPTION,
        MigrationLock::OPTION,
        Schema::OPTION,
        ScriptTranslations::DOMAINS_OPTION,
    ];

    public function run(): void
    {
        if (!is_multisite()) {
            $this->cleanSite();

            return;
        }

        foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $siteId) {
            switch_to_blog((int) $siteId);
            $this->cleanSite();
            restore_current_blog();
        }
    }

    private function cleanSite(): void
    {
        global $wpdb;

        if (!(new Settings())->enabled('delete_data')) {
            return;
        }

        foreach (Tables::all() as $table) {
            $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $table)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }

        array_map('delete_option', self::OPTIONS);
        delete_transient(ConfigFiles::CACHE);
        delete_post_meta_by_key(ElementMeta::DUPLICATE_OF);
    }
}
