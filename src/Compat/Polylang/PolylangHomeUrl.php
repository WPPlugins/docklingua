<?php

declare(strict_types=1);

namespace DockLingua\Compat\Polylang;

use DockLingua\Language\LanguageContext;
use DockLingua\Support\Module;
use DockLingua\Url\UrlConverter;

defined('ABSPATH') || exit;

/**
 * Polylang gives the home page of the current language only to the theme, menus, the logo, the site title and SEO
 * plugins. Other plugins, e.g. those building addresses for logging in or for their API, get the main address, and the
 * search form keeps searching the whole site. Canonical redirects keep the language directory, which DockLingua puts in
 * the home address where Polylang uses rewrite rules.
 */
final class PolylangHomeUrl implements Module
{
    private const HOME_FUNCTIONS = ['home_url', 'get_home_url', 'bloginfo', 'get_bloginfo'];

    /** @var list<array{file?: string, function?: string}>|null */
    private ?array $allowed = null;

    /** @var list<array{file?: string, function?: string}>|null */
    private ?array $denied = null;

    public function __construct(
        private readonly UrlConverter $urls,
        private readonly LanguageContext $context,
    ) {
    }

    public function register(): void
    {
        add_filter('docklingua_translate_home_url', $this->decide(...), 10, 3);
        add_filter('woocommerce_ajax_get_endpoint', $this->translateShopEndpoint(...));
    }

    /**
     * Polylang for WooCommerce sends the requests of the shop to the address of the current language.
     */
    public function translateShopEndpoint(mixed $url): mixed
    {
        return is_string($url) && str_starts_with($url, '/') ? $this->urls->convertPath($url, $this->context->currentOrDefault()) : $url;
    }

    /**
     * Polylang decides only about the home page itself. Until the page is rendered, and in addresses with a path, the
     * language directory stays: WordPress reads it from the home address, and plugins build addresses from the request
     * path, which in DockLingua does not contain it. The home page with a query or a fragment stays in the main
     * language, as in Polylang.
     */
    public function decide(mixed $translate, mixed $url, mixed $path): bool
    {
        $route = trim((string) $path, '/');
        $withPath = $route !== '' && !in_array($route[0], ['?', '#'], true);

        if (!$translate || $withPath || !(did_action('template_redirect') || did_action('login_init'))) {
            return (bool) $translate;
        }

        if ($route !== '') {
            return false;
        }

        $allowed = false;

        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Polylang decides by the caller, so the same rule needs the caller.
            if ($this->matches($frame, $this->denied(), false)) {
                return false;
            }

            $allowed = $allowed || $this->matches($frame, $this->allowed(), true);
        }

        return $allowed;
    }

    /**
     * @param array<string, mixed> $frame
     * @param list<array{file?: string, function?: string}> $rules
     * @param bool $fileNeedsHomeFunction Files count only where they call one of the home functions.
     */
    private function matches(array $frame, array $rules, bool $fileNeedsHomeFunction): bool
    {
        $function = (string) ($frame['function'] ?? '');
        $file = (string) ($frame['file'] ?? '');

        foreach ($rules as $rule) {
            if (!empty($rule['function']) && $rule['function'] === $function) {
                return true;
            }

            if (!empty($rule['file']) && $file !== '' && str_contains($file, $rule['file']) && (!$fileNeedsHomeFunction || in_array($function, self::HOME_FUNCTIONS, true))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{file?: string, function?: string}>
     */
    private function allowed(): array
    {
        if ($this->allowed === null) {
            $rules = [
                ['file' => get_theme_root()],
                ['function' => 'wp_nav_menu'],
                ['function' => 'login_footer'],
                ['function' => 'get_custom_logo'],
                ['function' => 'render_block_core_site_title'],
                ['function' => 'render_block_core_home_link'],
                ['function' => 'redirect_canonical'],
                ['file' => 'class-wp-sitemaps-posts'],
            ];

            if (defined('WPSEO_PATH')) {
                $rules[] = ['file' => (string) WPSEO_PATH];
            }

            /**
             * Callers that get the home page of the current language in Polylang mode.
             *
             * @param list<array{file?: string, function?: string}> $rules A file path or a function name per rule.
             */
            $this->allowed = (array) apply_filters('docklingua_home_url_allowed_callers', $rules);
        }

        return $this->allowed;
    }

    /**
     * @return list<array{file?: string, function?: string}>
     */
    private function denied(): array
    {
        /**
         * Callers that always get the main address in Polylang mode.
         *
         * @param list<array{file?: string, function?: string}> $rules A file path or a function name per rule.
         */
        return $this->denied ??= (array) apply_filters('docklingua_home_url_denied_callers', [['file' => 'searchform.php'], ['function' => 'get_search_form']]);
    }
}
