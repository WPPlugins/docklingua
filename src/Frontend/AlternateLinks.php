<?php

declare(strict_types=1);

namespace DockLingua\Frontend;

use DockLingua\Content\ElementTranslator;
use DockLingua\Language\LanguageContext;
use DockLingua\Language\LanguageRepository;
use DockLingua\Query\PostQueryFilter;
use DockLingua\Query\TermQueryFilter;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Settings\Settings;
use DockLingua\Settings\TranslationMode;
use DockLingua\Url\SlugTranslator;
use DockLingua\Url\UrlConverter;
use WP_Post;
use WP_Post_Type;
use WP_Term;

defined('ABSPATH') || exit;

/**
 * Finds the address of the current page in every language.
 */
final class AlternateLinks
{
    /** @var array<string, string|null>|null */
    private ?array $links = null;

    public function __construct(
        private readonly LanguageRepository $languages,
        private readonly LanguageContext $context,
        private readonly ElementTranslator $elements,
        private readonly ContentPolicy $policy,
        private readonly UrlConverter $urls,
        private readonly SlugTranslator $slugs,
        private readonly TermQueryFilter $terms,
        private readonly Settings $settings,
    ) {
    }

    /**
     * @return array<string, string|null> URL per language code, null when the page does not exist in that language.
     */
    public function all(): array
    {
        if ($this->links === null) {
            $links = [];

            foreach ($this->languages->codes() as $code) {
                $links[$code] = $this->context->within($code, fn (): ?string => $this->link($code));
            }

            if (did_action('wp') === 0) {
                return $links;
            }

            $this->links = apply_filters('docklingua_alternate_links', $links);
        }

        return $this->links;
    }

    private function link(string $code): ?string
    {
        global $wp_query;

        if (!isset($wp_query)) {
            return $this->urls->home($code);
        }

        $object = $wp_query->get_queried_object();

        return match (true) {
            $wp_query->is_404(), $wp_query->is_home() && !$object instanceof WP_Post, $wp_query->is_front_page() && !$object instanceof WP_Post => $this->urls->home($code),
            $wp_query->is_search() => $this->searchLink($code),
            $object instanceof WP_Post => $this->postLink($object, $code),
            $object instanceof WP_Term => $this->termLink($object, $code),
            $object instanceof WP_Post_Type => $this->archiveLink($object, $code),
            $wp_query->is_archive() => $this->emptyIn($code, $this->archiveArgs()) ? null : $this->requestLink($code),
            default => null,
        };
    }

    /**
     * Keys are encoded too: a visitor chooses them in the search address.
     */
    private function searchLink(string $code): string
    {
        global $wp_query;

        $query = http_build_query(wp_unslash(array_diff_key((array) $wp_query->query, ['paged' => true])), '', '&', PHP_QUERY_RFC3986);

        return $this->urls->home($code) . ($query === '' ? '' : '?' . $query);
    }

    private function postLink(WP_Post $post, string $code): ?string
    {
        if (!$this->policy->isPostTypeTranslatable($post->post_type)) {
            return null;
        }

        $translated = $this->elements->publicPost($post->ID, $code);

        if ($translated !== null) {
            return (int) get_option('page_on_front') === $translated && get_option('show_on_front') === 'page'
                ? $this->urls->home($code)
                : (string) get_permalink($translated);
        }

        $original = $this->elements->originalPost($post->ID);

        return $this->elements->postFallsBack($original)
            ? $this->urls->convert($this->slugs->localizePostTypeUrl((string) get_permalink($original), $post->post_type, $code), $code)
            : null;
    }

    private function termLink(WP_Term $term, string $code): ?string
    {
        if (!$this->policy->isTaxonomyTranslatable($term->taxonomy)) {
            return null;
        }

        $fallsBack = $this->policy->taxonomyMode($term->taxonomy) === TranslationMode::Fallback;
        $translated = $this->elements->term($term->term_id, $code) ?? ($fallsBack ? $this->elements->originalTerm($term->term_id) : null);

        if ($translated === null) {
            return null;
        }

        return $this->terms->withoutAdjusting(function () use ($translated, $term, $code): ?string {
            if ($translated !== $term->term_id && $this->emptyIn($code, ['taxonomy' => $term->taxonomy], fn (): bool => !$this->termHasPosts($translated, $term->taxonomy))) {
                return null;
            }

            $link = get_term_link($translated, $term->taxonomy);

            return is_string($link) ? $this->urls->convert($link, $code) : null;
        });
    }

    private function archiveLink(WP_Post_Type $postType, string $code): ?string
    {
        if (!$this->policy->isPostTypeTranslatable($postType->name)) {
            return null;
        }

        $hasPosts = get_posts([
            'post_type' => $postType->name,
            'numberposts' => 1,
            'fields' => 'ids',
            'suppress_filters' => false,
            'no_found_rows' => true,
            PostQueryFilter::SKIP => false,
        ]) !== [];

        if (!$hasPosts && $this->emptyIn($code, ['post_type' => $postType->name], static fn (): bool => true)) {
            return null;
        }

        $link = $hasPosts ? get_post_type_archive_link($postType->name) : false;

        return is_string($link) ? $link : $this->urls->home($code);
    }

    /**
     * Whether a link to an archive with nothing in the language should be left out.
     *
     * @param array<string, mixed> $args What the archive lists.
     * @param (callable(): bool)|null $isEmpty Defaults to looking for posts with the arguments.
     */
    private function emptyIn(string $code, array $args, ?callable $isEmpty = null): bool
    {
        if (!$this->settings->enabled('hide_empty_archives')) {
            return false;
        }

        $empty = $isEmpty !== null ? $isEmpty() : $this->hasNoPosts($args);

        /**
         * Filters whether a link to an archive in another language is left out.
         *
         * @param bool                 $hide True when the archive lists nothing in that language.
         * @param string               $code Language code.
         * @param array<string, mixed> $args What the archive lists.
         */
        return (bool) apply_filters('docklingua_hide_empty_archive_link', $empty, $code, $args);
    }

    private function termHasPosts(int $termId, string $taxonomy): bool
    {
        $term = get_term($termId, $taxonomy);

        if (!$term instanceof WP_Term) {
            return false;
        }

        if ($term->count > 0 || !is_taxonomy_hierarchical($taxonomy)) {
            return $term->count > 0;
        }

        $children = get_terms(['taxonomy' => $taxonomy, 'child_of' => $termId, 'hide_empty' => true, 'fields' => 'ids', 'number' => 1]);

        return is_array($children) && $children !== [];
    }

    /**
     * @param array<string, mixed> $args
     */
    private function hasNoPosts(array $args): bool
    {
        return get_posts($args + [
            'numberposts' => 1,
            'fields' => 'ids',
            'suppress_filters' => false,
            'no_found_rows' => true,
            PostQueryFilter::SKIP => false,
        ]) === [];
    }

    /**
     * @return array<string, mixed>
     */
    private function archiveArgs(): array
    {
        global $wp_query;

        $args = array_filter(array_intersect_key($wp_query->query_vars, array_flip(['post_type', 'm', 'year', 'monthnum', 'day', 'w', 'author', 'author_name'])));

        return $args + ['post_type' => 'post'];
    }

    private function requestLink(string $code): string
    {
        global $wp;

        return $this->urls->convert($this->urls->root() . '/' . ltrim((string) ($wp->request ?? ''), '/'), $code);
    }
}
