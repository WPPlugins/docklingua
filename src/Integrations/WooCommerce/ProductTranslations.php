<?php

declare(strict_types=1);

namespace DockLingua\Integrations\WooCommerce;

use DockLingua\Content\ElementTranslator;
use DockLingua\Content\TranslationFactory;
use DockLingua\Query\PostQueryFilter;
use DockLingua\Support\Module;
use WP_Post;

defined('ABSPATH') || exit;

/**
 * Copies the parts of a product that live outside its own fields: variations, linked products and the price index.
 */
final class ProductTranslations implements Module
{
    private const PRODUCT_LISTS = ['_upsell_ids', '_crosssell_ids', '_children'];

    public function __construct(
        private readonly ElementTranslator $elements,
        private readonly TranslationFactory $factory,
    ) {
    }

    public function register(): void
    {
        add_filter('docklingua_copied_field', $this->translateIds(...), 10, 5);
        add_action('docklingua_translation_created', fn (int $id, int $sourceId, string $language) => $this->complete($sourceId, $id, $language), 10, 3);
        add_action('docklingua_post_synchronized', $this->complete(...), 10, 3);
    }

    public function translateIds(mixed $value, string $key, string $elementType, int $sourceId, string $language): mixed
    {
        if ($key === '_product_image_gallery') {
            $ids = array_map(fn (int $id): int => $this->elements->postOrSelf($id, $language), wp_parse_id_list($value));

            return implode(',', $ids);
        }

        if (in_array($key, self::PRODUCT_LISTS, true) && is_array($value)) {
            return array_map(fn (mixed $id): int => $this->elements->postOrSelf((int) $id, $language), $value);
        }

        return $value;
    }

    public function complete(int $sourceId, int $targetId, string $language): void
    {
        $type = get_post_type($sourceId);

        if ($type === 'product') {
            $this->copyVariations($sourceId, $targetId, $language);
        }

        if ($type === 'product' || $type === 'product_variation') {
            $this->copyPriceIndex($sourceId, $targetId);
            wc_delete_product_transients($targetId);
        }
    }

    private function copyVariations(int $sourceId, int $targetId, string $language): void
    {
        $variations = get_posts([
            'post_type' => 'product_variation',
            'post_parent' => $sourceId,
            'post_status' => ['publish', 'private'],
            'numberposts' => -1,
            'orderby' => 'menu_order',
            'order' => 'ASC',
            PostQueryFilter::SKIP => true,
        ]);

        foreach ($variations as $variation) {
            if ($variation instanceof WP_Post && $this->elements->post($variation->ID, $language) === null) {
                $this->factory->post($variation, $language, $variation->post_status);
            }
        }
    }

    /**
     * WooCommerce sorts and filters products by this table and only refreshes it when a product is saved in its own form.
     */
    private function copyPriceIndex(int $sourceId, int $targetId): void
    {
        global $wpdb;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery -- There is no public function for it.
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE product_id = %d', $wpdb->wc_product_meta_lookup, $sourceId), ARRAY_A);

        if (is_array($row)) {
            $wpdb->replace($wpdb->wc_product_meta_lookup, ['product_id' => $targetId] + $row);
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery
    }
}
