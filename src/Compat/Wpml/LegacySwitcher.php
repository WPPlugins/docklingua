<?php

declare(strict_types=1);

namespace DockLingua\Compat\Wpml;

use DockLingua\Frontend\LanguageSwitcher;
use DockLingua\Language\LanguageContext;
use DockLingua\Settings\Settings;

defined('ABSPATH') || exit;

/**
 * Renders [wpml_language_switcher] with the markup and CSS classes existing theme styles rely on.
 */
final class LegacySwitcher
{
    public function __construct(
        private readonly LanguageSwitcher $switcher,
        private readonly LanguageContext $context,
        private readonly Settings $settings,
    ) {
    }

    /**
     * @param array<string, mixed>|string $attributes
     */
    public function render(array|string $attributes = []): string
    {
        $attributes = wp_parse_args($attributes, ['type' => 'custom', 'flags' => 0, 'link_current' => 1, 'native' => 1, 'translated' => 1]);
        $slot = sanitize_html_class((string) $attributes['type']) ?: 'custom';
        $slotClass = in_array($slot, ['footer', 'post_translations'], true) ? $slot : 'shortcode_actions';
        $items = array_filter(
            $this->switcher->items($this->settings->enabled('hide_missing_languages')),
            static fn (array $item): bool => !$item['current'] || (bool) $attributes['link_current']
        );

        if ($items === []) {
            return '';
        }

        $html = '';
        $codes = array_keys($items);

        foreach ($items as $code => $item) {
            $classes = array_filter([
                "wpml-ls-slot-{$slotClass}",
                'wpml-ls-item',
                "wpml-ls-item-{$code}",
                $item['current'] ? 'wpml-ls-current-language' : '',
                $code === reset($codes) ? 'wpml-ls-first-item' : '',
                $code === end($codes) ? 'wpml-ls-last-item' : '',
                'wpml-ls-item-legacy-list-horizontal',
            ]);

            $html .= sprintf(
                "<li class=\"%s\">\n\t\t\t\t<a href=\"%s\" class=\"wpml-ls-link\">\n                    %s</a>\n\t\t\t</li>",
                esc_attr(implode(' ', $classes)),
                esc_url($item['url']),
                $this->label($item, $attributes)
            );
        }

        return sprintf(
            "\n<div class=\"wpml-ls-statics-%s wpml-ls wpml-ls-legacy-list-horizontal\">\n\t<ul>%s</ul>\n</div>",
            esc_attr($slotClass),
            $html
        );
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, mixed> $attributes
     */
    private function label(array $item, array $attributes): string
    {
        $language = $item['language'];
        $translated = $language->nameIn($this->context->currentOrDefault());
        $showsNative = (bool) $attributes['native'];
        $html = '';

        if ((bool) $attributes['flags'] && $language->flagUrl() !== '') {
            $html .= sprintf('<img class="wpml-ls-flag" src="%s" alt="%s" width="18" height="12" />', esc_url($language->flagUrl()), $showsNative ? '' : esc_attr($translated));
        }

        if ($showsNative) {
            $html .= sprintf('<span class="wpml-ls-native" lang="%s">%s</span>', esc_attr($language->code), esc_html($language->nativeName));
        }

        if ((bool) $attributes['translated'] && (!$showsNative || $translated !== $language->nativeName)) {
            $name = esc_html($translated);
            $html .= sprintf(
                '<span class="wpml-ls-display">%s</span>',
                $showsNative ? '<span class="wpml-ls-bracket"> (</span>' . $name . '<span class="wpml-ls-bracket">)</span>' : $name
            );
        }

        return $html;
    }
}
