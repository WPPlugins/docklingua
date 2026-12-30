<?php

declare(strict_types=1);

namespace DockLingua\Frontend;

use DockLingua\Language\Language;
use DockLingua\Language\LanguageContext;
use DockLingua\Language\LanguageRepository;
use DockLingua\Settings\Settings;
use DockLingua\Support\Module;
use DockLingua\Url\UrlConverter;

defined('ABSPATH') || exit;

/**
 * Provides the [docklingua_switcher] shortcode and the list of links behind every language switcher.
 */
final class LanguageSwitcher implements Module
{
    public const SHORTCODE = 'docklingua_switcher';

    public function __construct(
        private readonly AlternateLinks $links,
        private readonly LanguageRepository $languages,
        private readonly LanguageContext $context,
        private readonly Settings $settings,
        private readonly UrlConverter $urls,
    ) {
    }

    public function register(): void
    {
        add_shortcode(self::SHORTCODE, $this->renderShortcode(...));
    }

    /**
     * @return array<string, array{language: Language, url: string, missing: bool, current: bool}>
     */
    public function items(bool $hideMissing): array
    {
        $items = [];

        foreach ($this->links->all() as $code => $url) {
            $language = $this->languages->get((string) $code);

            if ($language === null || ($url === null && $hideMissing)) {
                continue;
            }

            $items[$language->code] = [
                'language' => $language,
                'url' => $url ?? $this->homeOf($language->code),
                'missing' => $url === null,
                'current' => $language->code === $this->context->current(),
            ];
        }

        return $items;
    }

    /**
     * @param array<string, string>|string $attributes
     */
    public function renderShortcode(array|string $attributes): string
    {
        $attributes = shortcode_atts([
            'show_current' => '1',
            'show_flags' => '0',
            'names' => 'native',
        ], (array) $attributes, self::SHORTCODE);

        $html = '';

        foreach ($this->items($this->settings->enabled('hide_missing_languages')) as $item) {
            if ($item['current'] && $attributes['show_current'] !== '1') {
                continue;
            }

            $language = $item['language'];
            $label = match ($attributes['names']) {
                'code' => strtoupper($language->code),
                'translated' => $language->nameIn($this->context->current()),
                default => $language->nativeName,
            };
            $flag = $attributes['show_flags'] === '1' ? '<span aria-hidden="true">' . esc_html($language->flag()) . '</span> ' : '';

            $html .= sprintf(
                '<li class="docklingua-switcher__item"><a class="docklingua-switcher__link" href="%1$s" hreflang="%2$s" lang="%2$s"%3$s>%4$s%5$s</a></li>',
                esc_url($item['url']),
                esc_attr($language->hreflang),
                $item['current'] ? ' aria-current="true"' : '',
                $flag,
                esc_html($label)
            );
        }

        if ($html === '') {
            return '';
        }

        return sprintf(
            '<nav class="docklingua-switcher" aria-label="%s"><ul class="docklingua-switcher__list">%s</ul></nav>',
            esc_attr__('Language', 'docklingua'),
            $html
        );
    }

    private function homeOf(string $code): string
    {
        return $this->context->within($code, function () use ($code): string {
            /**
             * Home page of a language in the switcher.
             *
             * @param string $url  Address of the home page.
             * @param string $code Language code.
             */
            return (string) apply_filters('docklingua_language_home_url', $this->urls->home($code), $code);
        });
    }
}
