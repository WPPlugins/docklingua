<?php

declare(strict_types=1);

namespace DockLingua\Content;

use DockLingua\Database\ElementType;
use DockLingua\Database\TranslationRepository;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Settings\Settings;
use DockLingua\Settings\TranslationMode;
use DockLingua\Support\Module;
use WP_Post;
use WP_Term;

defined('ABSPATH') || exit;

/**
 * Keeps the shared parts of translations, such as dates, prices or categories, the same as in the original.
 */
final class PostSynchronizer implements Module
{
    private bool $running = false;

    public function __construct(
        private readonly TranslationRepository $translations,
        private readonly ElementTranslator $elements,
        private readonly FieldCopier $fields,
        private readonly ContentPolicy $policy,
        private readonly Settings $settings,
    ) {
    }

    public function register(): void
    {
        add_action('wp_after_insert_post', $this->synchronize(...), 999);
        add_action('woocommerce_update_product', $this->synchronize(...), 999);
    }

    public function synchronize(int $postId): void
    {
        $record = $this->running ? null : $this->translations->find(ElementType::Post, $postId);
        $source = $record?->isOriginal() ? get_post($postId) : null;

        if (!$source instanceof WP_Post || in_array($source->post_status, ['auto-draft', 'trash'], true)) {
            return;
        }

        $this->running = true;

        try {
            foreach ($this->translations->translations(ElementType::Post, $postId) as $language => $translation) {
                $target = $translation->elementId === $postId ? null : get_post($translation->elementId);

                if ($target instanceof WP_Post && $this->mayChange($target)) {
                    $this->update($source, $target, (string) $language);
                }
            }
        } finally {
            $this->running = false;
        }
    }

    /**
     * Copies categories, tags and other terms, each in the language of the target.
     */
    public function copyTerms(int $sourceId, int $targetId, string $language): void
    {
        foreach (get_object_taxonomies((string) get_post_type($sourceId)) as $taxonomy) {
            $terms = $taxonomy === 'post_format' && !$this->settings->syncs('post_format') ? null : wp_get_object_terms($sourceId, $taxonomy);

            if (is_array($terms)) {
                $ids = array_filter(array_map(fn (WP_Term $term): ?int => $this->termFor($term, $language), $terms));
                wp_set_object_terms($targetId, array_values($ids), $taxonomy);
            }
        }
    }

    /**
     * Whether the content of a post may be copied into a translation made by the current user.
     */
    public function mayCopyFrom(WP_Post $source): bool
    {
        return current_user_can('edit_post', $source->ID) || ($source->post_password === '' && is_post_publicly_viewable($source));
    }

    /**
     * Authors change only the translations they may edit. Customers, scheduled tasks and other users who edit nothing get
     * here when the site itself updates a post, for example after a purchase.
     */
    private function mayChange(WP_Post $target): bool
    {
        return !current_user_can('edit_posts') || current_user_can('edit_post', $target->ID);
    }

    private function mayPublish(WP_Post $target): bool
    {
        return !current_user_can('edit_posts') || current_user_can(get_post_type_object($target->post_type)->cap->publish_posts ?? 'publish_posts');
    }

    private function update(WP_Post $source, WP_Post $target, string $language): void
    {
        $isCopy = (int) get_post_meta($target->ID, ElementMeta::DUPLICATE_OF, true) === $source->ID;

        $this->updateProperties($source, $target, $language, $isCopy);

        if ($isCopy) {
            $this->fields->mirror(ElementType::Post, $source->ID, $target->ID, $language);
        } else {
            $this->fields->synchronize(ElementType::Post, $source->ID, $target->ID, $language);
        }

        if ($this->settings->syncs('page_template') && metadata_exists('post', $source->ID, '_wp_page_template')) {
            update_post_meta($target->ID, '_wp_page_template', wp_slash((string) get_post_meta($source->ID, '_wp_page_template', true)));
        }

        if ($this->settings->syncs('taxonomies') || $isCopy) {
            $this->copyTerms($source->ID, $target->ID, $language);
        }

        if ($this->settings->syncs('sticky') && $source->post_type === 'post') {
            is_sticky($source->ID) ? stick_post($target->ID) : unstick_post($target->ID);
        }

        clean_post_cache($target->ID);

        do_action('docklingua_post_synchronized', $source->ID, $target->ID, $language);
    }

    /**
     * Writes directly to the table: a second wp_update_post() would make other plugins save the submitted form again, this
     * time into the translation.
     */
    private function updateProperties(WP_Post $source, WP_Post $target, string $language, bool $isCopy): void
    {
        global $wpdb;

        $changes = $this->sharedProperties($source, $language);

        if ($isCopy) {
            $changes += [
                'post_title' => $source->post_title,
                'post_content' => $source->post_content,
                'post_excerpt' => $source->post_excerpt,
                'post_status' => $source->post_status,
            ];
        }

        if (in_array($changes['post_status'] ?? '', ['publish', 'future', 'private'], true) && !$this->mayPublish($target)) {
            unset($changes['post_status']);
        }

        $changes = array_filter($changes, static fn (mixed $value, string $name): bool => (string) $target->$name !== (string) $value, ARRAY_FILTER_USE_BOTH);

        if ($changes !== []) {
            $wpdb->update($wpdb->posts, $changes, ['ID' => $target->ID]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /**
     * @return array<string, int|string>
     */
    private function sharedProperties(WP_Post $source, string $language): array
    {
        $properties = [];
        $direct = [
            'page_order' => ['menu_order'],
            'ping_status' => ['ping_status'],
            'comment_status' => ['comment_status'],
            'password' => ['post_password'],
            'post_date' => ['post_date', 'post_date_gmt'],
        ];

        foreach ($direct as $setting => $names) {
            foreach ($this->settings->syncs($setting) ? $names : [] as $name) {
                $properties[$name] = $source->$name;
            }
        }

        if ($this->settings->syncs('page_parent') && $source->post_type !== 'attachment') {
            $properties['post_parent'] = $source->post_parent > 0 ? (int) $this->elements->post($source->post_parent, $language) : 0;
        }

        if ($this->settings->syncs('private_status') && $source->post_status === 'private') {
            $properties['post_status'] = 'private';
        }

        return $properties;
    }

    private function termFor(WP_Term $term, string $language): ?int
    {
        $mode = $this->policy->taxonomyMode($term->taxonomy);

        if (!$mode->isTranslatable()) {
            return $term->term_id;
        }

        return $this->elements->term($term->term_id, $language) ?? ($mode === TranslationMode::Fallback ? $term->term_id : null);
    }
}
