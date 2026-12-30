<?php

declare(strict_types=1);

namespace DockLingua\Admin\Content;

use DockLingua\Settings\ContentPolicy;
use DockLingua\Support\AllowedHtml;
use DockLingua\Support\Module;

defined('ABSPATH') || exit;

/**
 * Adds a "Translations" column to lists of posts and terms.
 */
final class ListColumns implements Module
{
    private const COLUMN = 'docklingua';

    public function __construct(
        private readonly TranslationLinks $links,
        private readonly ContentPolicy $policy,
    ) {
    }

    public function register(): void
    {
        add_action('current_screen', $this->addColumns(...));
        add_action('wp_ajax_inline-save', $this->addColumnsToQuickEdit(...), 0);
    }

    public function addColumns(): void
    {
        $screen = get_current_screen();

        if ($screen === null) {
            return;
        }

        if ($screen->base === 'edit' || $screen->base === 'upload') {
            $this->addPostColumn($screen->post_type ?: 'attachment');
        }

        if ($screen->base === 'edit-tags' && $this->policy->isTaxonomyTranslatable($screen->taxonomy)) {
            add_filter("manage_edit-{$screen->taxonomy}_columns", $this->addColumn(...), 20);
            add_filter("manage_{$screen->taxonomy}_custom_column", fn (mixed $content, string $column, int $termId): mixed => $column === self::COLUMN ? wp_kses($this->links->forTerm($termId, $screen->taxonomy), AllowedHtml::TRANSLATION_LINKS) : $content, 10, 3);
        }
    }

    /**
     * Quick Edit returns the edited row, so the column is added to it. The nonce is the one WordPress checks for Quick Edit.
     */
    public function addColumnsToQuickEdit(): void
    {
        if (!check_ajax_referer('inlineeditnonce', '_inline_edit', false)) {
            return;
        }

        if (!current_user_can('edit_posts')) {
            return;
        }

        $this->addPostColumn(isset($_POST['post_type']) ? sanitize_key(wp_unslash($_POST['post_type'])) : '');
    }

    /**
     * @param array<string, string> $columns
     * @return array<string, string>
     */
    public function addColumn(array $columns): array
    {
        $position = array_search(isset($columns['title']) ? 'title' : 'name', array_keys($columns), true);
        $position = $position === false ? count($columns) : $position + 1;

        return array_slice($columns, 0, $position, true) + [self::COLUMN => __('Translations', 'docklingua')] + array_slice($columns, $position, null, true);
    }

    private function addPostColumn(string $postType): void
    {
        if (!$this->policy->isPostTypeTranslatable($postType)) {
            return;
        }

        $name = $postType === 'attachment' ? 'media' : "{$postType}_posts";

        add_filter("manage_{$name}_columns", $this->addColumn(...), 20);
        add_action("manage_{$name}_custom_column", function (string $column, int $postId): void {
            if ($column === self::COLUMN) {
                echo wp_kses($this->links->forPost($postId), AllowedHtml::TRANSLATION_LINKS);
            }
        }, 10, 2);
    }
}
