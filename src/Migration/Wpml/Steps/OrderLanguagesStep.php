<?php

declare(strict_types=1);

namespace DockLingua\Migration\Wpml\Steps;

use DockLingua\Integrations\WooCommerce\OrderLanguage;
use DockLingua\Migration\SingleStep;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Counted once for the migration report.

/**
 * Orders already keep their language in their own meta data, under a key DockLingua uses as well.
 */
final class OrderLanguagesStep extends SingleStep
{
    public function id(): string
    {
        return 'order_languages';
    }

    public function label(): string
    {
        return __('Languages of orders and bookings', 'docklingua');
    }

    public function description(): string
    {
        return __('Used for emails sent to customers. Stored with the orders, so nothing has to be moved.', 'docklingua');
    }

    public function total(): int
    {
        global $wpdb;

        $count = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE meta_key = %s', $wpdb->postmeta, OrderLanguage::META_KEY));
        $orders = $wpdb->prefix . 'wc_orders_meta';

        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($orders))) === $orders) {
            $count += (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM %i AS meta WHERE meta.meta_key = %s AND NOT EXISTS (SELECT 1 FROM %i AS post_meta WHERE post_meta.post_id = meta.order_id AND post_meta.meta_key = %s)',
                $orders,
                OrderLanguage::META_KEY,
                $wpdb->postmeta,
                OrderLanguage::META_KEY
            ));
        }

        return $count;
    }

    protected function import(): void
    {
    }
}
