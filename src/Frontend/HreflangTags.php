<?php

declare(strict_types=1);

namespace DockLingua\Frontend;

use DockLingua\Language\LanguageContext;
use DockLingua\Language\LanguageRepository;
use DockLingua\Settings\Settings;
use DockLingua\Support\Module;
use DockLingua\Url\UrlConverter;

defined('ABSPATH') || exit;

/**
 * Tells search engines about the other language versions of a page.
 */
final class HreflangTags implements Module
{
    public function __construct(
        private readonly AlternateLinks $links,
        private readonly LanguageRepository $languages,
        private readonly LanguageContext $context,
        private readonly UrlConverter $urls,
        private readonly Settings $settings,
    ) {
    }

    public function register(): void
    {
        if ($this->settings->enabled('hreflang')) {
            add_action('wp_head', $this->render(...), 1);
        }
    }

    public function render(): void
    {
        if (is_404() || is_paged() || (is_singular() && get_post_status() !== 'publish')) {
            return;
        }

        $links = array_filter($this->links->all());

        if ($links === [] || (count($links) < 2 && !$this->settings->enabled('hreflang_alone'))) {
            return;
        }

        $tags = [];

        foreach ($links as $code => $url) {
            $tags[strtolower($this->languages->get((string) $code)?->hreflang ?? (string) $code)] = $url;
        }

        $default = $this->xDefault($links);

        if ($default !== null) {
            $tags['x-default'] = $default;
        }

        /**
         * Filters the hreflang links of the page.
         *
         * @param array<string, string> $tags URL per hreflang value.
         */
        $tags = (array) apply_filters('docklingua_hreflang_links', $tags);

        foreach ($tags as $hreflang => $url) {
            printf('<link rel="alternate" hreflang="%s" href="%s" />' . "\n", esc_attr((string) $hreflang), esc_url((string) $url));
        }
    }

    /**
     * @param array<string, string> $links
     */
    private function xDefault(array $links): ?string
    {
        return match ($this->settings->get('hreflang_x_default')) {
            'none' => null,
            'front_page' => is_front_page() ? $this->urls->root() . '/' : null,
            default => $links[$this->context->default()] ?? null,
        };
    }
}
