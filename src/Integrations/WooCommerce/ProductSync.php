<?php

declare(strict_types=1);

namespace DockLingua\Integrations\WooCommerce;

use DockLingua\Content\ElementTranslator;
use DockLingua\Database\ElementType;
use DockLingua\Database\TranslationRepository;
use DockLingua\Support\Module;
use DockLingua\Support\Request;
use WC_Data_Store;
use WC_Order_Item_Product;
use WC_Product;

defined('ABSPATH') || exit;

/**
 * Treats translations of a product as one product in the warehouse, in coupons and in ratings.
 */
final class ProductSync implements Module
{
    private const COUPON_PRODUCTS = ['product_ids', 'excluded_product_ids'];
    private const COUPON_CATEGORIES = ['product_categories', 'excluded_product_categories'];

    private bool $syncing = false;

    public function __construct(
        private readonly TranslationRepository $translations,
        private readonly ElementTranslator $elements,
        private readonly Request $request,
    ) {
    }

    public function register(): void
    {
        add_action('woocommerce_product_set_stock', $this->shareStock(...));
        add_action('woocommerce_variation_set_stock', $this->shareStock(...));
        add_action('woocommerce_product_set_stock_status', $this->shareStockStatus(...), 10, 2);
        add_action('woocommerce_variation_set_stock_status', $this->shareStockStatus(...), 10, 2);
        add_action('woocommerce_recorded_sales', $this->shareSales(...));
        add_filter('woocommerce_query_for_reserved_stock', $this->shareReservations(...), 10, 2);
        add_filter('wc_product_has_unique_sku', $this->ignoreTranslations(...), 10, 3);
        add_filter('wc_product_has_global_unique_id', $this->ignoreTranslations(...), 10, 3);

        foreach (self::COUPON_PRODUCTS as $property) {
            add_filter("woocommerce_coupon_get_{$property}", fn (mixed $ids): mixed => $this->withTranslations($ids, ElementType::Post));
        }

        foreach (self::COUPON_CATEGORIES as $property) {
            add_filter("woocommerce_coupon_get_{$property}", fn (mixed $ids): mixed => $this->withTranslations($ids, ElementType::Term));
        }

        add_filter('woocommerce_product_get_rating_counts', $this->sumRatings(...), 10, 2);
        add_filter('woocommerce_product_get_review_count', $this->sumReviews(...), 10, 2);
        add_filter('woocommerce_product_get_average_rating', $this->averageRating(...), 10, 2);
    }

    public function shareStock(WC_Product $product): void
    {
        $quantity = $product->get_stock_quantity('edit');

        if ($quantity !== null) {
            $this->forTranslations($product->get_id(), static fn (int $id): mixed => wc_update_product_stock($id, $quantity));
        }
    }

    public function shareStockStatus(int $productId, string $status): void
    {
        $this->forTranslations($productId, static fn (int $id): mixed => wc_update_product_stock_status($id, $status));
    }

    /**
     * Items held by an unpaid order are unavailable in every language.
     */
    public function shareReservations(string $query, mixed $productId): string
    {
        $ids = $this->groupOf((int) $productId);

        return str_replace('stock_table.`product_id` = ' . (int) $productId, 'stock_table.`product_id` IN (' . implode(', ', $ids) . ')', $query);
    }

    public function shareSales(int $orderId): void
    {
        $order = wc_get_order($orderId);

        foreach ($order ? $order->get_items() : [] as $item) {
            $productId = $item instanceof WC_Order_Item_Product ? $item->get_product_id() : 0;

            if ($productId > 0) {
                $sales = (int) get_post_meta($productId, 'total_sales', true);
                $this->forTranslations($productId, static fn (int $id): mixed => WC_Data_Store::load('product')->update_product_sales($id, $sales, 'set'));
            }
        }
    }

    /**
     * A translation may share the SKU with its original.
     */
    public function ignoreTranslations(mixed $found, mixed $productId, mixed $sku): mixed
    {
        if (!$found) {
            return $found;
        }

        $owner = wc_get_product_id_by_sku((string) $sku);

        return $owner > 0 && $this->elements->originalPost($owner) === $this->elements->originalPost((int) $productId) ? false : $found;
    }

    public function sumRatings(mixed $counts, WC_Product $product): mixed
    {
        if (!$this->request->isVisitorFacing()) {
            return $counts;
        }

        $sum = [];

        foreach ($this->groupOf($product->get_id()) as $id) {
            foreach ((array) get_post_meta($id, '_wc_rating_count', true) as $rating => $count) {
                if ((int) $rating > 0) {
                    $sum[$rating] = ($sum[$rating] ?? 0) + (int) $count;
                }
            }
        }

        return $sum;
    }

    public function sumReviews(mixed $count, WC_Product $product): mixed
    {
        if (!$this->request->isVisitorFacing()) {
            return $count;
        }

        return array_sum(array_map(static fn (int $id): int => (int) get_post_meta($id, '_wc_review_count', true), $this->groupOf($product->get_id())));
    }

    public function averageRating(mixed $average, WC_Product $product): mixed
    {
        if (!$this->request->isVisitorFacing() || count($this->groupOf($product->get_id())) < 2) {
            return $average;
        }

        $counts = (array) $this->sumRatings([], $product);
        $votes = array_sum($counts);
        $points = array_sum(array_map(static fn (int $rating, int $count): int => $rating * $count, array_keys($counts), $counts));

        return $votes > 0 ? number_format($points / $votes, 2, '.', '') : $average;
    }

    /**
     * @return list<int>
     */
    private function groupOf(int $productId): array
    {
        $ids = array_map(static fn (object $record): int => $record->elementId, array_values($this->translations->translations(ElementType::Post, $productId)));

        return $ids === [] ? [$productId] : $ids;
    }

    /**
     * Runs in every kind of request: carts are also checked by the REST API of the shop and in orders made by the staff.
     */
    private function withTranslations(mixed $ids, ElementType $type): mixed
    {
        if (!is_array($ids) || $ids === []) {
            return $ids;
        }

        $all = $ids;

        foreach ($ids as $id) {
            foreach ($this->translations->translations($type, (int) $id) as $record) {
                $all[] = $record->elementId;
            }
        }

        return array_values(array_unique(array_map('intval', $all)));
    }

    /**
     * @param callable(int): mixed $callback
     */
    private function forTranslations(int $productId, callable $callback): void
    {
        if ($this->syncing) {
            return;
        }

        $this->syncing = true;

        try {
            foreach ($this->translations->translations(ElementType::Post, $productId) as $record) {
                if ($record->elementId !== $productId) {
                    $callback($record->elementId);
                }
            }
        } finally {
            $this->syncing = false;
        }
    }
}
