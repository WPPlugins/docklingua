<?php

declare(strict_types=1);

namespace DockLingua\Url;

use DockLingua\Content\ElementTranslator;
use DockLingua\Language\LanguageContext;
use DockLingua\Query\PostFinder;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Settings\Settings;
use DockLingua\Support\Module;
use DockLingua\Support\Request;
use WP_Post;
use WP_Term;

defined('ABSPATH') || exit;

/**
 * Sends visitors from addresses without a language, or with a slug of another language, to the right page.
 */
final class LanguageRedirects implements Module
{
    public function __construct(
        private readonly UrlConverter $urls,
        private readonly LanguageContext $context,
        private readonly ElementTranslator $elements,
        private readonly PostFinder $posts,
        private readonly SlugTranslator $slugs,
        private readonly ContentPolicy $policy,
        private readonly Settings $settings,
        private readonly Request $request,
    ) {
    }

    public function register(): void
    {
        if ($this->settings->enabled('follow_content_language')) {
            add_action('template_redirect', $this->redirectToOwnLanguage(...), 20);

            return;
        }

        add_action('template_redirect', $this->redirect(...), 1);
    }

    public function redirect(): void
    {
        if (!$this->applies()) {
            return;
        }

        $this->redirectTranslatedTerm();
        $this->redirectTranslatedPost();
        $this->redirectMissingDirectory();
    }

    /**
     * Content opened at an address of another language moves to the address of its own language. Like Polylang, this
     * runs after WordPress has followed old slugs and guessed the addresses of missing pages.
     */
    public function redirectToOwnLanguage(): void
    {
        if (!$this->applies()) {
            return;
        }

        if (!is_feed()) {
            $this->redirectToLanguageOf(is_404() ? $this->requestedTerm() : get_queried_object());
        }

        $this->redirectMissingDirectory();
    }

    private function applies(): bool
    {
        return !is_admin() && !is_robots() && !is_favicon() && !is_preview() && !is_customize_preview() && $this->request->isRead();
    }

    /**
     * A later page of an archive is empty in the language of the address, so WordPress finds nothing there.
     */
    private function requestedTerm(): ?WP_Term
    {
        foreach ($this->requestedTerms() as $term) {
            return $term;
        }

        return null;
    }

    private function redirectToLanguageOf(mixed $object): void
    {
        $language = match (true) {
            $object instanceof WP_Post && is_singular() && $this->policy->isPostTypeTranslatable($object->post_type) => $this->elements->postLanguage($object->ID),
            $object instanceof WP_Term && $this->policy->isTaxonomyTranslatable($object->taxonomy) => $this->elements->termLanguage($object->term_id),
            default => null,
        };

        if ($language === null || $language === $this->context->current()) {
            return;
        }

        $url = $object instanceof WP_Post ? get_permalink($object) : get_term_link($object);

        if (is_string($url)) {
            $this->send($this->withPage($url), 301);
        }
    }

    private function withPage(string $url): string
    {
        global $wp_rewrite;

        $page = (int) get_query_var('paged');

        return $page > 1 ? user_trailingslashit(trailingslashit($url) . $wp_rewrite->pagination_base . '/' . $page, 'paged') : $url;
    }

    private function redirectTranslatedTerm(): void
    {
        if (!is_404() && !is_category() && !is_tag() && !is_tax()) {
            return;
        }

        foreach ($this->requestedTerms() as $requested => $term) {
            $translated = get_term($this->elements->termOrSelf($term->term_id), $term->taxonomy);

            if ($translated instanceof WP_Term && sanitize_title($requested) !== $translated->slug) {
                $this->send(get_term_link($translated), 302);
            }
        }
    }

    /**
     * Terms of translated taxonomies named by the query, keyed by the requested slug.
     *
     * @return iterable<string, WP_Term>
     */
    private function requestedTerms(): iterable
    {
        foreach ($this->policy->taxonomies() as $taxonomy) {
            $queryVar = get_taxonomy($taxonomy)->query_var ?? false;
            $requested = $queryVar ? basename((string) get_query_var($queryVar)) : '';
            $term = $requested === '' ? false : get_term_by('slug', $requested, $taxonomy);

            if ($term instanceof WP_Term) {
                yield $requested => $term;
            }
        }
    }

    private function redirectTranslatedPost(): void
    {
        if (is_feed() || (!is_404() && !is_singular())) {
            return;
        }

        $post = is_404() ? $this->posts->inOtherLanguage() : get_queried_object();

        if (!$post instanceof WP_Post) {
            return;
        }

        $translated = $this->elements->publicPost($post->ID);

        if ($translated !== null && ($translated !== $post->ID || $this->hasForeignBase($post))) {
            $this->send(get_permalink($translated), 301);
        }
    }

    private function redirectMissingDirectory(): void
    {
        $hasDirectory = $this->urls->languageFromPath($this->request->relativePath()) !== null;

        if ($hasDirectory || $this->urls->directory($this->context->current()) === '' || is_404() || is_search() || (is_feed() && !is_singular() && !is_archive())) {
            return;
        }

        $path = $this->request->relativePath();
        $query = strpbrk($this->request->uri(), '?');

        $this->send($this->urls->convert($this->urls->root() . ($path === '' ? '/' : $path) . ($query === false ? '' : $query), $this->context->current()), 301);
    }

    /**
     * Whether the address mixes a translated post with the URL base of another language.
     */
    private function hasForeignBase(WP_Post $post): bool
    {
        $url = $this->urls->root() . $this->request->path();

        return $this->slugs->localizePostTypeUrl($url, $post->post_type, $this->context->current()) !== $url;
    }

    private function send(mixed $url, int $status): void
    {
        if (!is_string($url) || $url === '') {
            return;
        }

        if (wp_safe_redirect($url, $status, 'DockLingua')) {
            exit;
        }
    }
}
