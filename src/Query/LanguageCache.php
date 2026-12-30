<?php

declare(strict_types=1);

namespace DockLingua\Query;

use DockLingua\Language\LanguageContext;
use DockLingua\Support\Module;
use DockLingua\Support\Request;
use WP_Comment_Query;

defined('ABSPATH') || exit;

/**
 * Keeps results of different languages apart in the object cache.
 *
 * WordPress builds the cache keys of terms and comments from query arguments, which are the same in every language.
 */
final class LanguageCache implements Module
{
    /** @var array<string, array<int, list<int>>> Original term IDs by taxonomy and post. */
    private array $relations = [];

    public function __construct(
        private readonly LanguageContext $context,
        private readonly TermQueryFilter $terms,
        private readonly Request $request,
    ) {
    }

    public function register(): void
    {
        add_filter('get_terms_args', $this->separateTerms(...), 20, 2);
        add_action('pre_get_comments', $this->separateComments(...));
        add_filter('wp_get_object_terms_args', $this->storeRelations(...), 10, 3);
        add_action('shutdown', $this->dropTranslatedRelations(...), 0);
    }

    /**
     * @param array<string, mixed> $arguments
     * @param list<string>|null $taxonomies
     * @return array<string, mixed>
     */
    public function separateTerms(array $arguments, ?array $taxonomies): array
    {
        if ($this->terms->isTranslating((array) $taxonomies)) {
            $arguments['cache_domain'] = ($arguments['cache_domain'] ?? 'core') . '-' . $this->context->current();
        }

        return $arguments;
    }

    public function separateComments(WP_Comment_Query $query): void
    {
        if ($this->request->isVisitorFacing()) {
            $query->query_vars['cache_domain'] = ($query->query_vars['cache_domain'] ?? 'core') . '-' . $this->context->current();
        }
    }

    /**
     * Caches the original terms of a post before WordPress gets the chance to cache the translated ones.
     *
     * @param array<string, mixed> $arguments
     * @param array<int|string> $objectIds
     * @param list<string> $taxonomies
     * @return array<string, mixed>
     */
    public function storeRelations(array $arguments, array $objectIds, array $taxonomies): array
    {
        if (count($objectIds) !== 1 || count($taxonomies) !== 1 || !$this->terms->isTranslating($taxonomies)) {
            return $arguments;
        }

        $postId = (int) reset($objectIds);
        $taxonomy = (string) reset($taxonomies);
        $group = "{$taxonomy}_relationships";
        $postType = get_post_type($postId);

        if ($postType !== false && wp_cache_get($postId, $group) === false && is_object_in_taxonomy($postType, $taxonomy)) {
            update_object_term_cache([$postId], $postType);
            $this->relations[$taxonomy][$postId] = (array) wp_cache_get($postId, $group);
        }

        return $arguments;
    }

    /**
     * has_term() overwrites the stored terms of a post with translated ones and offers no hook to prevent it.
     */
    public function dropTranslatedRelations(): void
    {
        foreach ($this->relations as $taxonomy => $posts) {
            foreach ($posts as $postId => $termIds) {
                if (wp_cache_get($postId, "{$taxonomy}_relationships") !== $termIds) {
                    wp_cache_delete($postId, "{$taxonomy}_relationships");
                }
            }
        }
    }
}
