<?php

declare(strict_types=1);

namespace DockLingua\Query;

use DockLingua\Content\ElementTranslator;
use DockLingua\Database\ElementType;
use DockLingua\Database\TranslationRepository;
use DockLingua\Language\LanguageContext;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Support\Module;
use DockLingua\Support\Request;
use WP_Post;
use WP_Query;

defined('ABSPATH') || exit;

/**
 * Limits post queries to the current language.
 */
final class PostQueryFilter implements Module
{
    /**
     * Query var that turns the language filter off for a single query. Only a real true counts, so it cannot come from an address.
     */
    public const SKIP = 'docklingua_all_languages';

    /**
     * Query var that narrows a single query to the given language code instead of the current one.
     */
    public const LANGUAGE = 'docklingua_language';

    public function __construct(
        private readonly LanguageSql $sql,
        private readonly LanguageContext $context,
        private readonly ContentPolicy $policy,
        private readonly ElementTranslator $elements,
        private readonly TranslationRepository $translations,
        private readonly Request $request,
    ) {
    }

    public function register(): void
    {
        add_filter('posts_join', $this->filterJoin(...), 10, 2);
        add_filter('posts_where', $this->filterWhere(...), 10, 2);
        add_filter('posts_results', $this->primeTranslations(...), 1);

        add_filter('get_pages', $this->filterPages(...), 10);
        add_filter('option_page_on_front', $this->translatePageOption(...));
        add_filter('option_page_for_posts', $this->translatePageOption(...));
        add_filter('option_wp_page_for_privacy_policy', $this->translatePageOption(...));
        add_filter('option_sticky_posts', $this->translateStickyPosts(...));

        add_filter('get_next_post_join', $this->filterAdjacentJoin(...), 10, 5);
        add_filter('get_previous_post_join', $this->filterAdjacentJoin(...), 10, 5);
        add_filter('get_next_post_where', $this->filterAdjacentWhere(...), 10, 5);
        add_filter('get_previous_post_where', $this->filterAdjacentWhere(...), 10, 5);
        add_filter('getarchives_join', $this->filterArchivesJoin(...));
        add_filter('getarchives_where', $this->filterArchivesWhere(...));
        add_filter('comments_clauses', $this->filterComments(...), 10, 2);
    }

    public function filterJoin(string $join, WP_Query $query): string
    {
        global $wpdb;

        return $this->context->withinIfGiven($query->get(self::LANGUAGE), fn (): string => $this->applies($query) ? $join . $this->sql->joinPosts($wpdb->posts) : $join);
    }

    public function filterWhere(string $where, WP_Query $query): string
    {
        global $wpdb;

        return $this->context->withinIfGiven($query->get(self::LANGUAGE), fn (): string => $this->applies($query) ? $where . $this->sql->wherePosts($wpdb->posts) : $where);
    }

    /**
     * @param array<WP_Post|int|object>|null $posts
     */
    public function primeTranslations(mixed $posts): mixed
    {
        if (is_array($posts) && count($posts) > 1) {
            $this->translations->prime(ElementType::Post, array_map(static fn (mixed $post): int => (int) ($post->ID ?? $post), $posts));
        }

        return $posts;
    }

    /**
     * @param mixed $pages
     */
    public function filterPages(mixed $pages): mixed
    {
        if (!is_array($pages) || $this->context->isAll()) {
            return $pages;
        }

        return array_values(array_filter($pages, function (mixed $page): bool {
            if (!$page instanceof WP_Post || !$this->policy->isPostTypeTranslatable($page->post_type)) {
                return true;
            }

            $language = $this->elements->postLanguage($page->ID) ?? $this->context->default();

            return $language === $this->context->current()
                || ($this->sql->usesFallback() && $this->elements->postFallsBack($page->ID) && $this->elements->publicPost($page->ID) === null);
        }));
    }

    public function translatePageOption(mixed $pageId): mixed
    {
        return (int) $pageId > 0 && !$this->request->isAdminScreen() ? $this->elements->postOrSelf((int) $pageId) : $pageId;
    }

    public function translateStickyPosts(mixed $ids): mixed
    {
        return is_array($ids) && $ids !== [] && $this->request->isVisitorFacing() ? $this->elements->postsOrSelf($ids) : $ids;
    }

    public function filterAdjacentJoin(string $join, mixed $inSameTerm = false, mixed $excluded = '', mixed $taxonomy = '', mixed $post = null): string
    {
        return $this->appliesToPost($post) ? $join . $this->sql->joinPosts('p') : $join;
    }

    public function filterAdjacentWhere(string $where, mixed $inSameTerm = false, mixed $excluded = '', mixed $taxonomy = '', mixed $post = null): string
    {
        return $this->appliesToPost($post) ? $where . $this->sql->wherePosts('p') : $where;
    }

    public function filterArchivesJoin(string $join): string
    {
        global $wpdb;

        return $this->sql->narrows() ? $join . $this->sql->joinPosts($wpdb->posts) : $join;
    }

    public function filterArchivesWhere(string $where): string
    {
        global $wpdb;

        return $this->sql->narrows() ? $where . $this->sql->wherePosts($wpdb->posts) : $where;
    }

    /**
     * @param array<string, string> $clauses
     * @return array<string, string>
     */
    public function filterComments(array $clauses, mixed $query): array
    {
        global $wpdb;

        $vars = (array) ($query->query_vars ?? []);

        $listsForVisitor = $this->context->isAll() && $this->sql->narrows();

        if (!$this->sql->narrows() || (!$this->request->isVisitorFacing() && !$listsForVisitor) || !empty($vars['post_id']) || !empty($vars['comment__in']) || !empty($vars['parent__in'])) {
            return $clauses;
        }

        $posts = 'docklingua_comment_posts';
        $clauses['join'] .= " INNER JOIN {$wpdb->posts} AS {$posts} ON {$posts}.ID = {$wpdb->comments}.comment_post_ID " . $this->sql->joinPosts($posts);
        $clauses['where'] .= $this->sql->wherePosts($posts);

        return $clauses;
    }

    private function applies(WP_Query $query): bool
    {
        if (!$this->sql->narrows() || $query->get(self::SKIP) === true || $query->get('suppress_wpml_where_and_join_filter') === true || $query->is_attachment()) {
            return false;
        }

        $types = array_filter((array) $query->get('post_type'));

        if ($types === [] || in_array('any', $types, true)) {
            return true;
        }

        return array_intersect($types, $this->policy->postTypes()) !== [];
    }

    private function appliesToPost(mixed $post): bool
    {
        return $post instanceof WP_Post && !$this->context->isAll() && $this->policy->isPostTypeTranslatable($post->post_type);
    }
}
