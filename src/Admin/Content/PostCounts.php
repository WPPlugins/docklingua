<?php

declare(strict_types=1);

namespace DockLingua\Admin\Content;

use DockLingua\Language\LanguageContext;
use DockLingua\Query\LanguageSql;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Support\Module;

defined('ABSPATH') || exit;

/**
 * Makes the numbers above lists of posts ("All", "Published", "Drafts") match the chosen language.
 */
final class PostCounts implements Module
{
    public function __construct(
        private readonly LanguageContext $context,
        private readonly ContentPolicy $policy,
        private readonly LanguageSql $sql,
    ) {
    }

    public function register(): void
    {
        add_action('load-edit.php', function (): void {
            if (!$this->context->isAll()) {
                add_filter('wp_count_posts', $this->count(...), 10, 3);
            }
        });
    }

    public function count(object $counts, string $postType, string $permission): object
    {
        global $wpdb;

        if (!$this->policy->isPostTypeTranslatable($postType)) {
            return $counts;
        }

        $visible = $permission === 'readable' && !current_user_can(get_post_type_object($postType)->cap->read_private_posts)
            ? $wpdb->prepare(" AND (post_status != 'private' OR post_author = %d)", get_current_user_id())
            : '';

        // phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The fragments are prepared above and in LanguageSql.
        $statuses = $wpdb->get_results(
            $wpdb->prepare('SELECT post_status, COUNT(*) AS posts FROM %i ', $wpdb->posts)
            . $this->sql->joinPosts($wpdb->posts)
            . $wpdb->prepare(' WHERE post_type = %s', $postType)
            . $this->sql->wherePosts($wpdb->posts)
            . $visible
            . ' GROUP BY post_status',
            OBJECT_K
        );
        // phpcs:enable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter

        foreach (array_keys(get_object_vars($counts)) as $status) {
            $counts->{$status} = (int) ($statuses[$status]->posts ?? 0);
        }

        return $counts;
    }
}
