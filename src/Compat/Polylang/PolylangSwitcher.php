<?php

declare(strict_types=1);

namespace DockLingua\Compat\Polylang;

use DockLingua\Database\ElementType;
use DockLingua\Database\TranslationRepository;
use DockLingua\Frontend\AlternateLinks;
use DockLingua\Support\AllowedHtml;

defined('ABSPATH') || exit;

/**
 * The language switcher of pll_the_languages(), with the same arguments and markup.
 */
final class PolylangSwitcher
{
    public const SCRIPT = 'docklingua-switcher';

    private const DEFAULTS = [
        'dropdown' => 0,
        'echo' => 1,
        'hide_if_empty' => 1,
        'show_flags' => 0,
        'show_names' => 1,
        'display_names_as' => 'name',
        'force_home' => 0,
        'hide_if_no_translation' => 0,
        'hide_current' => 0,
        'post_id' => null,
        'raw' => 0,
        'item_spacing' => 'preserve',
    ];

    private int $dropdowns = 0;

    public function __construct(
        private readonly PolylangApi $api,
        private readonly AlternateLinks $links,
        private readonly TranslationRepository $translations,
    ) {
    }

    /**
     * @param array<string, mixed>|string $arguments
     * @return array<string, array<string, mixed>>|string
     */
    public function render(array|string $arguments = []): array|string
    {
        $arguments = wp_parse_args($arguments, self::DEFAULTS);
        $items = $this->items($arguments);

        if (!empty($arguments['raw'])) {
            return $items;
        }

        $html = empty($arguments['dropdown']) ? $this->list($items, $arguments) : $this->dropdown($items, $arguments);

        if (!empty($arguments['echo'])) {
            echo wp_kses($html, AllowedHtml::SWITCHER);
        }

        return $html;
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, array<string, mixed>>
     */
    private function items(array $arguments): array
    {
        $current = $this->api->current()?->slug;
        $urls = $this->urls($arguments['post_id'] === null ? null : (int) $arguments['post_id']);
        $items = [];

        foreach ($this->api->languages() as $code => $language) {
            $url = $urls[$code] ?? null;

            if (($arguments['hide_current'] && $code === $current) || ($arguments['hide_if_empty'] && !$this->api->hasPosts($code)) || ($url === null && $arguments['hide_if_no_translation'])) {
                continue;
            }

            $classes = array_values(array_filter([
                'lang-item',
                'lang-item-' . $language->term_id,
                'lang-item-' . esc_attr($code),
                $code === $current ? 'current-lang' : '',
                $url === null ? 'no-translation' : '',
                $items === [] ? 'lang-item-first' : '',
            ]));

            $items[$code] = [
                'id' => $language->term_id,
                'order' => $language->term_group,
                'slug' => $code,
                'locale' => $language->w3c,
                'is_rtl' => $language->is_rtl,
                'name' => $arguments['display_names_as'] === 'slug' ? $code : $language->name,
                'url' => $arguments['force_home'] || $url === null ? $language->home_url : $url,
                'flag' => $language->flag_url,
                'current_lang' => $code === $current,
                'no_translation' => $url === null,
                'classes' => $classes,
                'link_classes' => [],
            ];
        }

        return $items;
    }

    /**
     * @return array<string, string|null>
     */
    private function urls(?int $postId): array
    {
        if ($postId === null) {
            return $this->links->all();
        }

        $urls = [];

        foreach (array_keys($this->api->languages()) as $code) {
            $translation = $this->translations->translatedId(ElementType::Post, $postId, $code);
            $urls[$code] = $translation === null || get_post_status($translation) !== 'publish' ? null : (string) get_permalink($translation);
        }

        return $urls;
    }

    /**
     * @param array<string, array<string, mixed>> $items
     * @param array<string, mixed>                $arguments
     */
    private function list(array $items, array $arguments): string
    {
        [$tab, $newLine] = $arguments['item_spacing'] === 'discard' ? ['', ''] : ["\t", "\n"];
        $html = '';

        foreach ($items as $item) {
            $html .= sprintf(
                '%s<li class="%s"><a lang="%s" hreflang="%s" href="%s"%s>%s</a></li>%s',
                $tab,
                esc_attr(implode(' ', $item['classes'])),
                esc_attr($item['locale']),
                esc_attr($item['locale']),
                esc_url($item['url']),
                $item['current_lang'] ? ' aria-current="true"' : '',
                $this->label($item, $arguments),
                $newLine
            );
        }

        return $html;
    }

    /**
     * @param array<string, array<string, mixed>> $items
     * @param array<string, mixed>                $arguments
     */
    private function dropdown(array $items, array $arguments): string
    {
        $id = 'lang_choice_' . ++$this->dropdowns;
        $options = '';

        foreach ($items as $code => $item) {
            $options .= sprintf(
                '<option value="%s" lang="%s"%s data-lang="%s">%s</option>',
                esc_url($item['url']),
                esc_attr($item['locale']),
                $item['current_lang'] ? ' selected="selected"' : '',
                esc_attr((string) $code),
                esc_html($item['name'])
            );
        }

        wp_enqueue_script(self::SCRIPT);

        return sprintf(
            '<label class="screen-reader-text" for="%1$s">%2$s</label><select name="%1$s" id="%1$s" class="pll-switcher-select">%3$s</select>',
            esc_attr($id),
            esc_html__('Choose a language', 'docklingua'),
            $options
        );
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, mixed> $arguments
     */
    private function label(array $item, array $arguments): string
    {
        $language = $this->api->languages()[$item['slug']];
        $flag = '';

        if ($arguments['show_flags']) {
            $flag = $language->flag_url !== ''
                ? sprintf('<img src="%s" alt="%s" />', esc_url($language->flag_url), $arguments['show_names'] ? '' : esc_attr($item['name']))
                : sprintf('<span aria-hidden="true">%s</span>', esc_html($language->flag));
        }

        if (!$arguments['show_names']) {
            return $flag;
        }

        return $flag === '' ? esc_html($item['name']) : $flag . '<span style="margin-left:0.3em;">' . esc_html($item['name']) . '</span>';
    }
}
