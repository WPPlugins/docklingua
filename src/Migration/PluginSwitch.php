<?php

declare(strict_types=1);

namespace DockLingua\Migration;

defined('ABSPATH') || exit;

/**
 * Turns the replaced plugins off, and back on when a migration is rolled back.
 */
final class PluginSwitch
{
    private const OPTION = 'active_plugins';

    /**
     * @return list<string>
     */
    public function active(): array
    {
        return array_values(array_map('strval', (array) get_option(self::OPTION, [])));
    }

    /**
     * @param list<string> $files
     */
    public function areNetworkActive(array $files): bool
    {
        return is_multisite() && array_intersect($files, array_keys((array) get_site_option('active_sitewide_plugins', []))) !== [];
    }

    /**
     * @param list<string> $files
     */
    public function deactivate(array $files): void
    {
        if (!function_exists('deactivate_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        deactivate_plugins($files);
    }

    /**
     * Restores the plugins in their original order. They are only loaded by the next request, because their code would
     * clash with the compatibility layer that is running now.
     *
     * @param list<string> $files
     * @param list<string> $previousOrder
     * @return list<string> Files that could not be restored because they are gone.
     */
    public function restore(array $files, array $previousOrder): array
    {
        $available = array_filter($files, static fn (string $file): bool => is_readable(WP_PLUGIN_DIR . '/' . $file));
        $wanted = array_unique(array_merge($this->active(), $available));
        $ordered = array_merge(array_intersect($previousOrder, $wanted), array_diff($wanted, $previousOrder));

        update_option(self::OPTION, array_values($ordered));

        return array_values(array_diff($files, $available));
    }
}
