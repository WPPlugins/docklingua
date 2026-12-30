<?php

declare(strict_types=1);

namespace DockLingua\Url;

use DockLingua\Content\ElementMeta;
use DockLingua\Content\ElementTranslator;
use DockLingua\Language\LanguageContext;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Settings\Settings;
use DockLingua\Settings\TranslationMode;
use DockLingua\Support\Module;
use DockLingua\Support\Request;
use WP_Post;
use WP_Term;

defined('ABSPATH') || exit;

/**
 * Makes every URL WordPress builds point to the right language.
 */
final class UrlFilters implements Module
{
    public function __construct(
        private readonly UrlConverter $urls,
        private readonly SlugTranslator $slugs,
        private readonly LanguageContext $context,
        private readonly ElementTranslator $elements,
        private readonly ContentPolicy $policy,
        private readonly Settings $settings,
        private readonly Request $request,
    ) {
    }

    public function register(): void
    {
        add_filter('home_url', $this->filterHomeUrl(...), -10, 3);
        add_filter('rest_url', $this->toCurrentLanguage(...), 10);
        add_filter('feed_link', $this->toCurrentLanguage(...), 1);
        add_filter('trackback_url', $this->toCurrentLanguage(...), 1);
        add_filter('author_link', $this->toCurrentLanguage(...), 1);

        add_filter('post_link', $this->filterPostLink(...), 1, 2);
        add_filter('page_link', $this->filterPostLink(...), 1, 2);
        add_filter('attachment_link', $this->filterPostLink(...), 1, 2);
        add_filter('attachment_link', $this->toCurrentLanguage(...), 20);
        add_filter('post_type_link', $this->filterPostLink(...), 1, 2);
        add_filter('post_type_archive_link', $this->filterArchiveLink(...), 10, 2);
        add_filter('term_link', $this->filterTermLink(...), 1, 3);
        add_filter('get_canonical_url', $this->filterCanonical(...), 1, 2);
        add_filter('get_edit_post_link', $this->filterEditLink(...), 10, 2);

        add_filter('mod_rewrite_rules', $this->filterServerRules(...));
    }

    public function filterHomeUrl(string $url, mixed $path = '', mixed $scheme = null): string
    {
        /**
         * Whether this call of home_url() gets the address in the language of the page.
         *
         * @param bool   $translate
         * @param string $url
         * @param string $path
         */
        if (!apply_filters('docklingua_translate_home_url', true, $url, (string) $path)) {
            return $url;
        }

        return match ($scheme) {
            'rest', 'json' => $url,
            'relative' => $this->urls->convertPath($url, $this->pageLanguage()),
            default => $this->urls->convert($url, $this->pageLanguage()),
        };
    }

    public function toCurrentLanguage(string $url): string
    {
        return $this->urls->convert($url, $this->context->currentOrDefault());
    }

    public function filterPostLink(string $url, int|WP_Post $post): string
    {
        $post = get_post($post);

        if (!$post instanceof WP_Post || !$this->policy->isPostTypeTranslatable($post->post_type)) {
            return $url;
        }

        $language = $this->elements->postLanguage($post->ID);

        if ($language === null) {
            return $url;
        }

        if ($this->translatesFrontPage($post)) {
            return $this->urls->home($language);
        }

        $current = $this->context->currentOrDefault();
        $directory = $language;

        if ($language !== $current && !$this->request->isAdminScreen()) {
            $translated = $this->elements->publicPost($post->ID, $current);
            $hasTranslation = $translated !== null && $translated !== $post->ID;

            if ($hasTranslation && $this->request->isVisitorFacing() && !$this->settings->enabled('follow_content_language')) {
                return (string) get_permalink($translated);
            }

            if (!$hasTranslation && $this->elements->postFallsBack($post->ID)) {
                $directory = $current;
            }
        }

        return $this->urls->convert($this->slugs->localizePostTypeUrl($url, $post->post_type, $language), $directory);
    }

    /**
     * WordPress recognizes only the front page of the current language.
     */
    private function translatesFrontPage(WP_Post $post): bool
    {
        $front = $post->post_type === 'page' && get_option('show_on_front') === 'page' ? (int) get_option('page_on_front') : 0;

        return $front > 0 && $front !== $post->ID && $this->elements->originalPost($front) === $this->elements->originalPost($post->ID);
    }

    public function filterArchiveLink(string $url, string $postType): string
    {
        if (!$this->policy->isPostTypeTranslatable($postType)) {
            return $url;
        }

        $language = $this->context->currentOrDefault();

        return $this->urls->convert($this->slugs->localizePostTypeUrl($url, $postType, $language), $language);
    }

    public function filterTermLink(string $url, WP_Term $term, string $taxonomy): string
    {
        if (!$this->policy->isTaxonomyTranslatable($taxonomy)) {
            return $url;
        }

        $current = $this->context->currentOrDefault();
        $language = $this->elements->termLanguage($term->term_id) ?? $current;
        $fallsBack = $this->policy->taxonomyMode($taxonomy) === TranslationMode::Fallback && $language === $this->context->default();

        if ($fallsBack && $this->elements->term($term->term_id, $current) === null) {
            $language = $current;
        }

        return $this->urls->convert($this->slugs->localizeTaxonomyUrl($url, $taxonomy, $language), $language);
    }

    /**
     * An original shown in another language, or a plain copy of it, points search engines to the original.
     */
    public function filterCanonical(string|false $url, WP_Post $post): string|false
    {
        $source = (int) get_post_meta($post->ID, ElementMeta::DUPLICATE_OF, true);
        $canonicalPost = $source > 0 ? $source : $post->ID;
        $language = $this->elements->postLanguage($canonicalPost);

        if ($language === null || ($canonicalPost === $post->ID && $language === $this->context->currentOrDefault())) {
            return $url;
        }

        return $this->context->within($language, static fn (): string|false => get_permalink($canonicalPost));
    }

    public function filterEditLink(?string $url, int $postId): ?string
    {
        $language = $this->elements->postLanguage($postId);

        return $url === null || $url === '' || $language === null ? $url : add_query_arg('lang', $language, $url);
    }

    /**
     * Server rules belong to the whole site, so they must not contain a language directory.
     */
    public function filterServerRules(string $rules): string
    {
        $directory = $this->urls->directory($this->pageLanguage());

        return $directory === '' ? $rules : str_replace([$directory . '/index.php', "RewriteBase {$directory}/"], ['/index.php', 'RewriteBase /'], $rules);
    }

    private function pageLanguage(): string
    {
        return $this->urls->languageFromPath($this->request->relativePath()) ?? $this->context->currentOrDefault();
    }
}
