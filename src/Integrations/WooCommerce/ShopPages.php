<?php

declare(strict_types=1);

namespace DockLingua\Integrations\WooCommerce;

use DockLingua\Content\ElementTranslator;
use DockLingua\Database\Tables;
use DockLingua\Language\LanguageContext;
use DockLingua\Support\Module;
use DockLingua\Support\Request;

defined('ABSPATH') || exit;

/**
 * Points WooCommerce to the cart, checkout and other pages of the current language.
 */
final class ShopPages implements Module
{
    private const PAGES = ['shop', 'cart', 'checkout', 'myaccount', 'terms', 'refund_returns'];

    public function __construct(
        private readonly ElementTranslator $elements,
        private readonly LanguageContext $context,
        private readonly Request $request,
    ) {
    }

    public function register(): void
    {
        foreach (self::PAGES as $page) {
            add_filter("option_woocommerce_{$page}_page_id", $this->translatePageId(...));
        }

        add_filter('docklingua_rewrite_bases', $this->addShopBase(...), 10, 2);
        add_filter('post_type_archive_link', $this->shopLink(...), 20, 2);
        add_filter('docklingua_alternate_links', $this->keepEndpoint(...));
        add_filter('woocommerce_get_script_data', $this->addLanguageToAjax(...));
        add_filter('woocommerce_product_related_posts_query', $this->limitRelatedProducts(...));
        add_filter('woocommerce_json_search_found_products', $this->filterFoundProducts(...));
        add_filter('woocommerce_get_product_subcategories_cache_key', fn (string $key): string => $key . '-' . $this->context->current());
        add_filter('woocommerce_shortcode_products_query', fn (array $arguments): array => $arguments + ['docklingua_language' => $this->context->current()]);
    }

    public function translatePageId(mixed $pageId): mixed
    {
        return (int) $pageId > 0 && !$this->request->isAdminScreen() ? $this->elements->postOrSelf((int) $pageId) : $pageId;
    }

    /**
     * The shop is an archive of products under the address of a page, so every language has its own address of the same archive.
     *
     * @param list<array{from: string, to: string, keep: bool}> $bases
     * @return list<array{from: string, to: string, keep: bool}>
     */
    public function addShopBase(array $bases, string $language): array
    {
        $shopId = wc_get_page_id('shop');

        if ($shopId > 0) {
            $bases[] = [
                'from' => urldecode((string) get_page_uri($this->elements->postOrSelf($shopId, $this->context->default()))),
                'to' => urldecode((string) get_page_uri($this->elements->postOrSelf($shopId, $language))),
                'keep' => false,
            ];
        }

        return $bases;
    }

    public function shopLink(string $url, string $postType): string
    {
        $shopId = $postType === 'product' ? wc_get_page_id('shop') : 0;

        return $shopId > 0 ? (string) get_permalink($shopId) : $url;
    }

    /**
     * Account and checkout steps are parts of one page, so a language switch should not lose the current step.
     *
     * @param array<string, string|null> $links
     * @return array<string, string|null>
     */
    public function keepEndpoint(array $links): array
    {
        global $wp;

        $endpoint = is_wc_endpoint_url() ? WC()->query->get_current_endpoint() : '';

        if ($endpoint === '') {
            return $links;
        }

        foreach (array_filter($links) as $code => $link) {
            $links[$code] = $this->context->within($code, static fn (): string => wc_get_endpoint_url($endpoint, (string) ($wp->query_vars[$endpoint] ?? ''), $link));
        }

        return $links;
    }

    /**
     * Scripts call admin-ajax.php, whose address does not say what language the page is in.
     *
     * @param array<string, mixed>|false $data
     * @return array<string, mixed>|false
     */
    public function addLanguageToAjax(array|false $data): array|false
    {
        if (is_array($data) && isset($data['ajax_url']) && !$this->context->isDefault()) {
            $data['ajax_url'] = add_query_arg('lang', $this->context->current(), $data['ajax_url']);
        }

        return $data;
    }

    /**
     * @param array<string, string> $query
     * @return array<string, string>
     */
    public function limitRelatedProducts(array $query): array
    {
        global $wpdb;

        $query['join'] .= $wpdb->prepare(" INNER JOIN %i AS docklingua_related ON docklingua_related.element_id = p.ID AND docklingua_related.element_type = 'post' ", Tables::translations());
        $query['where'] .= $wpdb->prepare(' AND docklingua_related.language = %s ', $this->context->currentOrDefault());

        return $query;
    }

    /**
     * @param array<int, string> $products
     * @return array<int, string>
     */
    public function filterFoundProducts(array $products): array
    {
        if ($this->context->isAll()) {
            return $products;
        }

        return array_filter(
            $products,
            fn (int $id): bool => in_array($this->elements->postLanguage($id), [null, $this->context->current()], true),
            ARRAY_FILTER_USE_KEY
        );
    }
}
