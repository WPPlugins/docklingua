<?php

declare(strict_types=1);

namespace DockLingua\Admin\Content;

use DockLingua\Content\ElementMeta;
use DockLingua\Content\PostSynchronizer;
use DockLingua\Database\ElementType;
use DockLingua\Database\TranslationRepository;
use DockLingua\Language\LanguageRepository;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Support\AllowedHtml;
use DockLingua\Support\Module;
use WP_Post;

defined('ABSPATH') || exit;

/**
 * Box in the post editor with the language of the post and links to its translations.
 */
final class TranslationsBox implements Module
{
    private const NONCE = 'docklingua_box';

    public function __construct(
        private readonly TranslationRepository $translations,
        private readonly LanguageRepository $languages,
        private readonly ContentPolicy $policy,
        private readonly TranslationLinks $links,
        private readonly PostSynchronizer $synchronizer,
    ) {
    }

    public function register(): void
    {
        add_action('add_meta_boxes', $this->add(...), 10, 2);
        add_action('save_post', $this->save(...), 5);
        add_action('edit_attachment', $this->save(...), 5);
    }

    public function add(string $postType, mixed $post): void
    {
        if ($post instanceof WP_Post && $this->policy->isPostTypeTranslatable($postType)) {
            add_meta_box('docklingua', __('Language', 'docklingua'), $this->render(...), $postType, 'side', 'high');
        }
    }

    public function render(WP_Post $post): void
    {
        $record = $this->translations->find(ElementType::Post, $post->ID);
        $current = $record?->language ?? $this->languages->default();
        $group = $this->translations->translations(ElementType::Post, $post->ID);

        wp_nonce_field(self::NONCE . $post->ID, self::NONCE, false);
        printf('<p><label for="docklingua-post-language">%s</label> <select id="docklingua-post-language" name="docklingua_language">', esc_html__('Written in', 'docklingua'));

        foreach ($this->languages->all() as $code => $language) {
            if ((string) $code === $current || !isset($group[$code])) {
                printf('<option value="%s"%s>%s</option>', esc_attr((string) $code), selected($current, (string) $code, false), esc_html($language->nativeName));
            }
        }

        echo '</select></p>';

        if ($post->post_status !== 'auto-draft') {
            printf('<p><strong>%s</strong><br>%s</p>', esc_html__('Translations', 'docklingua'), wp_kses($this->links->forPost($post->ID), AllowedHtml::TRANSLATION_LINKS));
        } else {
            printf('<p class="description">%s</p>', esc_html__('Save a draft to add translations.', 'docklingua'));
        }

        if ($this->copyableOriginal($post->ID) !== null) {
            $this->renderCopyOption($post);
        }
    }

    public function save(int $postId): void
    {
        if (!isset($_POST[self::NONCE]) || !wp_verify_nonce(sanitize_key(wp_unslash($_POST[self::NONCE])), self::NONCE . $postId)) {
            return;
        }

        if (!current_user_can('edit_post', $postId)) {
            return;
        }

        if (wp_is_post_autosave($postId)) {
            return;
        }

        $this->changeLanguage($postId, isset($_POST['docklingua_language']) ? sanitize_key(wp_unslash($_POST['docklingua_language'])) : '');

        if (isset($_POST['docklingua_has_copy_option'])) {
            $this->changeCopyOption($postId, !empty($_POST['docklingua_copy']));
        }
    }

    private function renderCopyOption(WP_Post $post): void
    {
        printf(
            '<p><input type="hidden" name="docklingua_has_copy_option" value="1"><label><input type="checkbox" name="docklingua_copy" value="1"%s aria-describedby="docklingua-copy-hint"> %s</label></p><p class="description" id="docklingua-copy-hint">%s</p>',
            checked((int) get_post_meta($post->ID, ElementMeta::DUPLICATE_OF, true) > 0, true, false),
            esc_html__('Keep as a copy of the original', 'docklingua'),
            esc_html__('Every change of the original replaces the content here.', 'docklingua')
        );
    }

    private function changeLanguage(int $postId, string $language): void
    {
        $record = $this->translations->find(ElementType::Post, $postId);

        if (!$this->languages->has($language) || $record?->language === $language || isset($this->translations->translations(ElementType::Post, $postId)[$language])) {
            return;
        }

        $this->translations->save(ElementType::Post, (string) get_post_type($postId), $postId, $language, $record?->groupId, $record?->sourceLanguage);
    }

    private function copyableOriginal(int $postId): ?int
    {
        $id = $this->translations->original(ElementType::Post, $postId)?->elementId;
        $original = $id === null || $id === $postId ? null : get_post($id);

        return $original instanceof WP_Post && $this->synchronizer->mayCopyFrom($original) ? $original->ID : null;
    }

    private function changeCopyOption(int $postId, bool $isCopy): void
    {
        $original = $this->copyableOriginal($postId);
        $wasCopy = (int) get_post_meta($postId, ElementMeta::DUPLICATE_OF, true) > 0;

        if ($original === null || $isCopy === $wasCopy) {
            return;
        }

        if ($isCopy) {
            update_post_meta($postId, ElementMeta::DUPLICATE_OF, $original);
            add_action('wp_after_insert_post', fn () => $this->synchronizer->synchronize($original), 1000);
        } else {
            delete_post_meta($postId, ElementMeta::DUPLICATE_OF);
        }
    }
}
