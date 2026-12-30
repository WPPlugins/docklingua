<?php

declare(strict_types=1);

namespace DockLingua\Support;

defined('ABSPATH') || exit;

/**
 * Clears saved copies of pages when texts, settings or the translating plugin change.
 */
final class PageCache implements Module
{
    public function register(): void
    {
        add_action('docklingua_strings_changed', $this->flush(...));
        add_action('docklingua_settings_updated', $this->flush(...));
    }

    /**
     * Also clears saved results of database queries. Needed when another plugin starts to translate the site.
     */
    public function flushWithQueries(): void
    {
        if (function_exists('w3tc_dbcache_flush')) {
            w3tc_dbcache_flush();
        }

        wp_cache_flush();
        $this->flush();
    }

    public function flush(): void
    {
        if (function_exists('w3tc_flush_all')) {
            w3tc_flush_all();
        }

        if (function_exists('rocket_clean_domain')) {
            rocket_clean_domain();
        }

        if (function_exists('wp_cache_clear_cache')) {
            wp_cache_clear_cache();
        }

        do_action('litespeed_purge_all'); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Public hook of LiteSpeed Cache.

        /**
         * Lets other cache plugins and servers clear their copies of pages.
         */
        do_action('docklingua_flush_page_cache');
    }
}
