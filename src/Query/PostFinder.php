<?php

declare(strict_types=1);

namespace DockLingua\Query;

use DockLingua\Content\ElementTranslator;
use DockLingua\Language\LanguageContext;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Support\Module;
use DockLingua\Support\Request;
use DockLingua\Url\UrlConverter;
use WP_Post;

defined('ABSPATH') || exit;

/**
 * Finds posts by slug when several languages use the same one.
 */
final class PostFinder implements Module
{
    private bool $resolvingUrl = false;

    public function __construct(
        private readonly ElementTranslator $elements,
        private readonly ContentPolicy $policy,
        private readonly LanguageContext $context,
        private readonly UrlConverter $urls,
        private readonly Request $request,
    ) {
    }

    public function register(): void
    {
        add_filter('request', $this->resolvePage(...));
        add_filter('url_to_postid', $this->resolveUrl(...));
        add_filter('wp_unique_post_slug', $this->allowSameSlugInOtherLanguage(...), 10, 6);
    }

    /**
     * WordPress looks pages up by path without knowing about languages and may pick the wrong one. Themes also add rewrite
     * rules with the path of the original page, which have to lead to its translation.
     *
     * @param array<string, mixed> $vars
     * @return array<string, mixed>
     */
    public function resolvePage(array $vars): array
    {
        if (empty($vars['pagename']) || !$this->request->isVisitorFacing()) {
            return $vars;
        }

        $found = get_page_by_path((string) $vars['pagename']);

        if (!$found instanceof WP_Post || $this->elements->postLanguage($found->ID) === $this->context->current()) {
            return $vars;
        }

        foreach ($this->bySlug($found->post_name, $found->post_type) as $post) {
            if ($this->elements->postLanguage($post->ID) === $this->context->current() && get_page_uri($post) === trim((string) $vars['pagename'], '/')) {
                unset($vars['pagename']);

                return ['page_id' => $post->ID] + $vars;
            }
        }

        $translated = $this->elements->publicPost($found->ID);
        $isFromRewriteRule = !str_contains($this->request->path(), '/' . $found->post_name);

        return $translated !== null && $isFromRewriteRule ? ['page_id' => $translated] + array_diff_key($vars, ['pagename' => true]) : $vars;
    }

    /**
     * Looks an address up in the language it belongs to and hands WordPress a plain link with the id.
     */
    public function resolveUrl(string $url): string
    {
        $language = $this->urls->languageFromUrl($url);

        if ($this->resolvingUrl || $language === null) {
            return $url;
        }

        $this->resolvingUrl = true;
        $postId = $this->context->within($language, fn (): int => $this->isHome($url, $language) ? (int) get_option('page_on_front') : url_to_postid($url));
        $this->resolvingUrl = false;

        return $postId > 0 ? $this->urls->root() . '/?p=' . $postId : $url;
    }

    /**
     * The post a 404 address belongs to in another language.
     */
    public function inOtherLanguage(): ?WP_Post
    {
        $path = (string) (get_query_var('pagename') ?: get_query_var('name'));

        if ($path === '') {
            return null;
        }

        $slug = sanitize_title(basename($path));
        $postType = get_query_var('post_type') ?: ['page', 'post'];

        foreach ($this->bySlug($slug, $postType) as $post) {
            if ($this->policy->isPostTypeTranslatable($post->post_type) && $this->elements->publicPost($post->ID) !== null) {
                return $post;
            }
        }

        return null;
    }

    public function allowSameSlugInOtherLanguage(string $slug, int $postId, string $status, string $postType, int $parent, string $requested): string
    {
        if ($slug === $requested || !$this->policy->isPostTypeTranslatable($postType)) {
            return $slug;
        }

        $language = $this->elements->postLanguage($postId);

        if ($language === null) {
            return $slug;
        }

        foreach ($this->bySlug($requested, $postType, 'any') as $post) {
            if ($post->ID !== $postId && $this->elements->postLanguage($post->ID) === $language) {
                return $slug;
            }
        }

        return $requested;
    }

    private function isHome(string $url, string $language): bool
    {
        return untrailingslashit($url) === untrailingslashit($this->urls->home($language)) && get_option('show_on_front') === 'page';
    }

    /**
     * @param string|list<string> $postType
     * @return list<WP_Post>
     */
    private function bySlug(string $slug, string|array $postType, string $status = 'publish'): array
    {
        return get_posts([
            'name' => $slug,
            'post_type' => $postType,
            'post_status' => $status,
            'numberposts' => 20,
            'no_found_rows' => true,
            PostQueryFilter::SKIP => true,
        ]);
    }
}
