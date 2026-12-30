<?php

declare(strict_types=1);

namespace DockLingua\Integrations\WooCommerce;

use DockLingua\Content\ElementTranslator;
use DockLingua\Language\LanguageContext;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Support\Module;
use WC_Cart;
use WC_Product;
use WC_Product_Variation;
use WP_Term;

defined('ABSPATH') || exit;

/**
 * Keeps one cart for all languages: after a language switch it holds the translations of the same products.
 */
final class Cart implements Module
{
    public function __construct(
        private readonly ElementTranslator $elements,
        private readonly LanguageContext $context,
        private readonly ContentPolicy $policy,
    ) {
    }

    public function register(): void
    {
        add_filter('woocommerce_cart_hash_key', $this->addLanguage(...));
        add_filter('woocommerce_cart_fragment_name', $this->addLanguage(...));
        add_action('woocommerce_before_calculate_totals', $this->translateItems(...), 100);
        add_filter('woocommerce_cart_item_product', $this->translateName(...));
        add_filter('woocommerce_cart_item_data_to_validate', $this->translateValidatedData(...), 10, 2);
        add_filter('woocommerce_cart_crosssell_ids', fn (array $ids): array => $this->elements->postsOrSelf($ids));
    }

    /**
     * Cart fragments are kept in the browser, separately for every language.
     */
    public function addLanguage(string $key): string
    {
        return $key . '-' . $this->context->currentOrDefault();
    }

    public function translateItems(WC_Cart $cart): void
    {
        $contents = [];

        foreach ($cart->get_cart_contents() as $key => $item) {
            [$key, $item] = $this->translateItem($cart, (string) $key, $item);

            if (isset($contents[$key])) {
                $contents[$key]['quantity'] += $item['quantity'];
                continue;
            }

            $contents[$key] = $item;
        }

        $cart->set_cart_contents($contents);
    }

    public function translateName(mixed $product): mixed
    {
        if ($product instanceof WC_Product) {
            $translated = $this->elements->postOrSelf($product->get_id());

            if ($translated !== $product->get_id()) {
                $product->set_name((string) wc_get_product($translated)?->get_name());
            }
        }

        return $product;
    }

    /**
     * WooCommerce compares the stored attributes with the ones of the product; both must be in the language of the product.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function translateValidatedData(array $data, WC_Product $product): array
    {
        if (!empty($data['attributes'])) {
            $language = $this->elements->postLanguage($product->get_parent_id()) ?? $this->context->default();
            $data['attributes'] = $this->translateAttributes((array) $data['attributes'], $product->get_id(), $language);
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $item
     * @return array{string, array<string, mixed>}
     */
    private function translateItem(WC_Cart $cart, string $key, array $item): array
    {
        $productId = $this->elements->publicPost((int) $item['product_id']);

        if ($productId === null || $productId === (int) $item['product_id'] || !$item['data'] instanceof WC_Product) {
            return [$key, $item];
        }

        $variationId = empty($item['variation_id']) ? 0 : $this->elements->publicPost((int) $item['variation_id']);

        if ($variationId === null) {
            return [$key, $item];
        }

        $item['product_id'] = $productId;
        $item['variation_id'] = $variationId;
        $item['variation'] = $this->translateAttributes((array) ($item['variation'] ?? []), $variationId, $this->context->currentOrDefault());
        $this->translateProduct($item['data'], $productId, $variationId);

        $customData = array_diff_key($item, array_flip([
            'key', 'product_id', 'variation_id', 'variation', 'quantity', 'data', 'data_hash',
            'line_total', 'line_tax', 'line_subtotal', 'line_subtotal_tax', 'line_tax_data',
        ]));
        $item['key'] = $cart->generate_cart_id($productId, $variationId, $item['variation'], $customData);

        $fresh = wc_get_product($variationId ?: $productId);
        $item['data_hash'] = $fresh instanceof WC_Product ? wc_get_cart_item_data_hash($fresh) : '';

        return [$item['key'], $item];
    }

    /**
     * Changes the product object in place, because other plugins may have already set its price.
     */
    private function translateProduct(WC_Product $product, int $productId, int $variationId): void
    {
        $product->set_id($variationId ?: $productId);
        $product->set_name(get_the_title($variationId ?: $productId));

        if ($product instanceof WC_Product_Variation) {
            $product->set_parent_id($productId);
            $product->set_parent_data(['title' => get_the_title($productId)] + $product->get_parent_data());
        }
    }

    /**
     * @param array<string, string> $attributes
     * @return array<string, string>
     */
    private function translateAttributes(array $attributes, int $variationId, string $language): array
    {
        foreach ($attributes as $name => $value) {
            $taxonomy = (string) preg_replace('/^attribute_/', '', (string) $name);

            if ($value === '') {
                continue;
            }

            if (!taxonomy_exists($taxonomy)) {
                $attributes[$name] = $variationId > 0 ? (string) (get_post_meta($variationId, (string) $name, true) ?: $value) : $value;
                continue;
            }

            $term = $this->policy->isTaxonomyTranslatable($taxonomy) ? get_term_by('slug', $value, $taxonomy) : false;
            $translated = $term instanceof WP_Term ? get_term($this->elements->termOrSelf($term->term_id, $language), $taxonomy) : null;
            $attributes[$name] = $translated instanceof WP_Term ? $translated->slug : $value;
        }

        return $attributes;
    }
}
