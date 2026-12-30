<?php

declare(strict_types=1);

namespace DockLingua\Compat\Polylang;

use DockLingua\Language\LanguageContext;
use DockLingua\Support\Module;

defined('ABSPATH') || exit;

/**
 * Keeps plugins and themes written for Polylang working without it.
 */
final class PolylangCompatibility implements Module
{
    public function __construct(private readonly LanguageContext $context)
    {
    }

    public function register(): void
    {
        require_once __DIR__ . '/functions.php';

        add_action('wp_enqueue_scripts', $this->registerScript(...));
        add_filter('widget_display_callback', $this->hideWidget(...));
    }

    public function registerScript(): void
    {
        wp_register_script(PolylangSwitcher::SCRIPT, plugins_url('assets/js/switcher.js', DOCKLINGUA_FILE), [], DOCKLINGUA_VERSION, ['in_footer' => true]);
    }

    /**
     * Polylang lets a widget appear in one language only.
     */
    public function hideWidget(mixed $instance): mixed
    {
        if (!is_array($instance) || empty($instance['pll_lang']) || $this->context->isAll()) {
            return $instance;
        }

        return $instance['pll_lang'] === $this->context->currentOrDefault() ? $instance : false;
    }
}
