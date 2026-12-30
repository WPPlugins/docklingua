<?php

declare(strict_types=1);

namespace DockLingua\Content;

use DockLingua\Database\ElementType;
use DockLingua\Database\TranslationRepository;
use DockLingua\Language\LanguageContext;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Settings\Settings;
use DockLingua\Support\Module;
use WP_Post;

defined('ABSPATH') || exit;

/**
 * Gives every new post a language and cleans up after deleted ones.
 */
final class PostLifecycle implements Module
{
    private bool $syncingDeletion = false;

    public function __construct(
        private readonly TranslationRepository $translations,
        private readonly LanguageContext $context,
        private readonly ContentPolicy $policy,
        private readonly Settings $settings,
    ) {
    }

    public function register(): void
    {
        add_action('save_post', $this->assignLanguage(...), 1);
        add_action('add_attachment', $this->assignLanguage(...), 1);
        add_action('wp_update_nav_menu_item', $this->assignMenuLanguage(...), 10, 2);
        add_action('post_updated', $this->trackChanges(...), 10, 3);
        add_action('deleted_post', fn (int $postId) => $this->translations->delete(ElementType::Post, $postId));
        add_action('trashed_post', fn (int $postId) => $this->repeatForTranslations($postId, wp_trash_post(...)));
        add_action('untrashed_post', fn (int $postId) => $this->repeatForTranslations($postId, wp_untrash_post(...)));
    }

    public function assignLanguage(int $postId): void
    {
        $post = get_post($postId);

        if (!$post instanceof WP_Post || !$this->policy->isPostTypeTranslatable($post->post_type) || $this->translations->find(ElementType::Post, $postId) !== null) {
            return;
        }

        $language = $post->post_parent > 0 ? $this->translations->language(ElementType::Post, $post->post_parent) : null;

        $this->translations->save(ElementType::Post, $post->post_type, $postId, $language ?? $this->context->currentOrDefault());
    }

    public function assignMenuLanguage(int $menuId, int $itemId): void
    {
        $language = $this->translations->language(ElementType::Term, $menuId) ?? $this->context->currentOrDefault();

        if ($this->translations->language(ElementType::Post, $itemId) !== $language) {
            $this->translations->save(ElementType::Post, 'nav_menu_item', $itemId, $language);
        }
    }

    /**
     * An edited original makes its translations outdated, an edited translation is up to date again.
     */
    public function trackChanges(int $postId, WP_Post $after, WP_Post $before): void
    {
        $record = $this->translations->find(ElementType::Post, $postId);
        $changed = $after->post_title !== $before->post_title || $after->post_content !== $before->post_content || $after->post_excerpt !== $before->post_excerpt;

        if ($record === null || in_array($before->post_status, ['auto-draft', 'new'], true)) {
            return;
        }

        if (!$record->isOriginal()) {
            $this->translations->markOutdated($record->groupId, false, $record->language);
        } elseif ($changed) {
            $this->translations->markOutdated($record->groupId, true);
        }
    }

    /**
     * @param callable(int): mixed $callback
     */
    private function repeatForTranslations(int $postId, callable $callback): void
    {
        if ($this->syncingDeletion || !$this->settings->syncs('deletion') || !$this->translations->find(ElementType::Post, $postId)?->isOriginal()) {
            return;
        }

        $this->syncingDeletion = true;

        foreach ($this->translations->translations(ElementType::Post, $postId) as $record) {
            if ($record->elementId !== $postId && current_user_can('delete_post', $record->elementId)) {
                $callback($record->elementId);
            }
        }

        $this->syncingDeletion = false;
    }
}
