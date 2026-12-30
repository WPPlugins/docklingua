<?php

declare(strict_types=1);

namespace DockLingua\Admin\Content;

use DockLingua\Database\ElementType;
use DockLingua\Database\TranslationRecord;
use DockLingua\Database\TranslationRepository;
use DockLingua\Language\Language;
use DockLingua\Language\LanguageRepository;

defined('ABSPATH') || exit;

/**
 * Small links in lists and boxes: edit a translation, or add it.
 */
final class TranslationLinks
{
    public function __construct(
        private readonly TranslationRepository $translations,
        private readonly LanguageRepository $languages,
    ) {
    }

    /**
     * @return string Escaped HTML.
     */
    public function forPost(int $postId): string
    {
        $type = get_post_type_object((string) get_post_type($postId));

        return $this->render(
            ElementType::Post,
            $postId,
            static fn (int $id): string => current_user_can('edit_post', $id) ? (string) get_edit_post_link($id, 'raw') : '',
            static fn (string $language): string => current_user_can('edit_post', $postId) && $type !== null && current_user_can($type->cap->create_posts) ? TranslatePostAction::url($postId, $language) : ''
        );
    }

    /**
     * @return string Escaped HTML.
     */
    public function forTerm(int $termId, string $taxonomy): string
    {
        $editUrl = static fn (int $id): string => current_user_can('edit_term', $id) ? (string) get_edit_term_link($id, $taxonomy) : '';

        return $this->render(ElementType::Term, $termId, $editUrl, static fn (): string => $editUrl($termId) === '' ? '' : $editUrl($termId) . '#docklingua-translations');
    }

    /**
     * @param callable(int): string $editUrl
     * @param callable(string): string $addUrl
     */
    private function render(ElementType $type, int $id, callable $editUrl, callable $addUrl): string
    {
        $group = $this->translations->translations($type, $id);
        $own = $this->translations->language($type, $id) ?? $this->languages->default();
        $links = '';

        foreach ($this->languages->all() as $code => $language) {
            if ((string) $code !== $own) {
                $record = $group[$code] ?? null;
                $links .= $this->link($language, $record, $record === null ? $addUrl((string) $code) : $editUrl($record->elementId));
            }
        }

        return '<span class="docklingua-links">' . $links . '</span>';
    }

    private function link(Language $language, ?TranslationRecord $record, string $url): string
    {
        [$icon, $label] = match (true) {
            /* translators: %s: name of a language. */
            $record === null => ['plus-alt2', __('Add translation: %s', 'docklingua')],
            /* translators: %s: name of a language. */
            $record->needsUpdate => ['update', __('Edit translation, the original has changed: %s', 'docklingua')],
            /* translators: %s: name of a language. */
            default => ['edit', __('Edit translation: %s', 'docklingua')],
        };

        if ($url === '') {
            return '';
        }

        $label = sprintf($label, $language->nativeName);

        return sprintf(
            '<a href="%s" class="docklingua-link is-%s" title="%s"><span aria-hidden="true">%s</span><span class="dashicons dashicons-%s" aria-hidden="true"></span><span class="screen-reader-text">%s</span></a> ',
            esc_url($url),
            esc_attr($icon),
            esc_attr($label),
            esc_html(strtoupper($language->code)),
            esc_attr($icon),
            esc_html($label)
        );
    }
}
