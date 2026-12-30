<?php

declare(strict_types=1);

namespace DockLingua\Migration\Polylang\Steps;

use DockLingua\Integrations\WooCommerce\OrderLanguage;
use DockLingua\Migration\Polylang\PolylangData;
use DockLingua\Migration\SingleStep;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One set-based copy during the migration; the SQL fragment below is built from escaped values.

/**
 * Polylang for WooCommerce assigns orders to a language term. DockLingua keeps the language with the order,
 * in both order storages, so emails about older orders are still sent in the language of the customer.
 */
final class OrderLanguagesStep extends SingleStep
{
    private const ORDER_TYPES = ['shop_order', 'shop_order_placehold'];

    public function __construct(private readonly PolylangData $data)
    {
    }

    public function id(): string
    {
        return 'order_languages';
    }

    public function label(): string
    {
        return __('Languages of orders', 'docklingua');
    }

    public function description(): string
    {
        return __('Used for emails sent to customers. Saved with each order.', 'docklingua');
    }

    public function total(): int
    {
        global $wpdb;

        return (int) $wpdb->get_var("SELECT COUNT(DISTINCT orders.id) FROM ({$this->ordersQuery()}) AS orders");
    }

    protected function import(): void
    {
        global $wpdb;

        $orders = $this->ordersQuery();
        $hposTable = $wpdb->prefix . 'wc_orders';

        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($hposTable))) === $hposTable) {
            $wpdb->query($wpdb->prepare(
                "INSERT INTO %i (order_id, meta_key, meta_value)
                SELECT orders.id, %s, MIN(orders.language) FROM ({$orders}) AS orders INNER JOIN %i AS stored ON stored.id = orders.id
                WHERE NOT EXISTS (SELECT 1 FROM %i AS meta WHERE meta.order_id = orders.id AND meta.meta_key = %s) GROUP BY orders.id",
                $hposTable . '_meta',
                OrderLanguage::META_KEY,
                $hposTable,
                $hposTable . '_meta',
                OrderLanguage::META_KEY
            ));
        }

        $wpdb->query($wpdb->prepare(
            "INSERT INTO %i (post_id, meta_key, meta_value)
            SELECT orders.id, %s, MIN(orders.language) FROM ({$orders}) AS orders
            WHERE orders.type = %s AND NOT EXISTS (SELECT 1 FROM %i AS meta WHERE meta.post_id = orders.id AND meta.meta_key = %s) GROUP BY orders.id",
            $wpdb->postmeta,
            OrderLanguage::META_KEY,
            'shop_order',
            $wpdb->postmeta,
            OrderLanguage::META_KEY
        ));
    }

    private function ordersQuery(): string
    {
        global $wpdb;

        $languages = implode(',', array_map(static fn (string $code): string => $wpdb->prepare('%s', $code), $this->data->languageCodes()));

        return $wpdb->prepare(
            "SELECT posts.ID AS id, posts.post_type AS type, language_term.slug AS language FROM %i AS posts
            INNER JOIN %i AS relation ON relation.object_id = posts.ID
            INNER JOIN %i AS language_taxonomy ON language_taxonomy.term_taxonomy_id = relation.term_taxonomy_id AND language_taxonomy.taxonomy = %s
            INNER JOIN %i AS language_term ON language_term.term_id = language_taxonomy.term_id
            WHERE posts.post_type IN (%s, %s) AND CAST(language_term.slug AS BINARY) IN ({$languages})",
            $wpdb->posts,
            $wpdb->term_relationships,
            $wpdb->term_taxonomy,
            PolylangData::LANGUAGE_TAXONOMY,
            $wpdb->terms,
            ...self::ORDER_TYPES
        );
    }
}
