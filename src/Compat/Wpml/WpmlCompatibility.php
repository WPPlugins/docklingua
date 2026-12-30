<?php

declare(strict_types=1);

namespace DockLingua\Compat\Wpml;

use DockLingua\Language\LanguageContext;
use DockLingua\Settings\Settings;
use DockLingua\Support\Module;

defined('ABSPATH') || exit;

/**
 * Keeps plugins and themes written for WPML working without it.
 */
final class WpmlCompatibility implements Module
{
    private const EMULATED_VERSION = '4.7.4';

    public function __construct(
        private readonly Api $api,
        private readonly ApiHooks $hooks,
        private readonly LanguageContext $context,
        private readonly Settings $settings,
    ) {
    }

    public function register(): void
    {
        $asPolylang = $this->settings->enabled('polylang_api');
        $this->defineConstants($asPolylang);

        require_once __DIR__ . '/functions.php';

        $this->hooks->register();

        if (!$asPolylang) {
            $this->defineGlobals();
            add_action('plugins_loaded', static fn () => do_action('wpml_loaded', $GLOBALS['sitepress']), 2); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Public API of multilingual plugins.
        }
    }

    /**
     * Polylang offers the WPML functions too, but without the constants by which plugins recognize WPML itself.
     * Those plugins would otherwise keep data the WPML way, e.g. ACF its option pages.
     */
    private function defineConstants(bool $asPolylang): void
    {
        $constants = [
            'ICL_LANGUAGE_CODE' => $this->context->current(),
            'ICL_LANGUAGE_NAME' => $this->api->languageList()[$this->context->currentOrDefault()]['display_name'] ?? '',
        ];

        if (!$asPolylang) {
            $constants += [
                'ICL_LANGUAGE_NAME_EN' => $this->api->languageList()[$this->context->currentOrDefault()]['english_name'] ?? '',
                'ICL_SITEPRESS_VERSION' => self::EMULATED_VERSION,
                'WPML_PLUGIN_BASENAME' => plugin_basename(DOCKLINGUA_FILE),
                'ICL_TM_NOT_TRANSLATED' => 0,
                'ICL_TM_NEEDS_UPDATE' => 3,
                'ICL_TM_COMPLETE' => 10,
            ];
        }

        foreach ($constants as $name => $value) {
            defined($name) || define($name, $value); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Public API of multilingual plugins.
        }
    }

    private function defineGlobals(): void
    {
        // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Public API of multilingual plugins.
        $GLOBALS['sitepress'] = new SitePressFacade($this->api);
        $GLOBALS['wpml_post_translations'] = new PostTranslationsFacade($this->api);
        // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals
    }
}
