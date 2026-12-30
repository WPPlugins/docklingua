<?php

declare(strict_types=1);

namespace DockLingua\Integrations\WooCommerce;

use DockLingua\Content\ElementTranslator;
use DockLingua\Language\LanguageContext;
use DockLingua\Language\LanguageRepository;
use DockLingua\Support\Module;
use DockLingua\Support\Request;
use WC_Abstract_Order;
use WC_Order;
use WC_Order_Item_Product;

defined('ABSPATH') || exit;

/**
 * Remembers the language an order was placed in and shows its items in the language of the reader.
 */
final class OrderLanguage implements Module
{
    /**
     * Shared with WPML and YITH Booking, so orders keep their language whichever plugin is active.
     */
    public const META_KEY = 'wpml_language';

    private const NONCE = 'docklingua_order_language_nonce';

    public function __construct(
        private readonly LanguageContext $context,
        private readonly LanguageRepository $languages,
        private readonly ElementTranslator $elements,
        private readonly Request $request,
    ) {
    }

    public function register(): void
    {
        add_action('woocommerce_before_order_object_save', $this->remember(...));
        add_filter('woocommerce_order_item_get_name', $this->translateItemName(...), 10, 2);
        add_action('add_meta_boxes', $this->addMetaBox(...), 10, 2);
        add_action('woocommerce_process_shop_order_meta', $this->saveFromAdmin(...));
    }

    /**
     * Language of an order or of an object that belongs to one, e.g. a booking.
     */
    public function of(mixed $subject): ?string
    {
        if (is_numeric($subject)) {
            $subject = wc_get_order((int) $subject) ?: (int) $subject;
        }

        $language = match (true) {
            $subject instanceof WC_Abstract_Order => $this->ofOrder($subject),
            is_int($subject) => (string) get_post_meta($subject, self::META_KEY, true),
            is_object($subject) && method_exists($subject, 'get_order') => $this->of($subject->get_order()) ?? $this->ofPost($subject),
            default => $this->ofPost($subject),
        };

        return $language !== null && $this->languages->has($language) ? $language : null;
    }

    public function remember(mixed $order): void
    {
        if (!$order instanceof WC_Order || $order->get_meta(self::META_KEY) !== '' || $this->request->isBackground() || $order->get_id() > 0) {
            return;
        }

        $order->update_meta_data(self::META_KEY, $this->context->currentOrDefault());
    }

    public function translateItemName(mixed $name, mixed $item): mixed
    {
        if (!$item instanceof WC_Order_Item_Product || $this->context->isAll() || ($this->request->isBackground() && !is_locale_switched())) {
            return $name;
        }

        $id = $item->get_variation_id('edit') ?: $item->get_product_id('edit');
        $translated = $id > 0 ? $this->elements->publicPost($id) : null;

        return $translated !== null && $translated !== $id ? get_the_title($translated) : $name;
    }

    public function addMetaBox(mixed $screen, mixed $order): void
    {
        if ($order instanceof WC_Order || get_post_type($order) === 'shop_order') {
            add_meta_box('docklingua-order-language', __('Language', 'docklingua'), $this->renderMetaBox(...), null, 'side', 'high');
        }
    }

    public function renderMetaBox(mixed $order): void
    {
        $order = $order instanceof WC_Order ? $order : wc_get_order($order);
        $current = $order ? $this->of($order) ?? $this->context->default() : $this->context->default();

        wp_nonce_field(self::NONCE, self::NONCE, false);
        echo '<label class="screen-reader-text" for="docklingua-order-language">' . esc_html__('Language of emails for this order', 'docklingua') . '</label>';
        echo '<select id="docklingua-order-language" name="docklingua_order_language" class="widefat">';

        foreach ($this->languages->all() as $language) {
            printf('<option value="%s"%s>%s</option>', esc_attr($language->code), selected($language->code, $current, false), esc_html($language->nativeName));
        }

        echo '</select><p class="description">' . esc_html__('Emails for the customer are sent in this language.', 'docklingua') . '</p>';
    }

    public function saveFromAdmin(int $orderId): void
    {
        if (!isset($_POST[self::NONCE]) || !wp_verify_nonce(sanitize_key(wp_unslash($_POST[self::NONCE])), self::NONCE)) {
            return;
        }

        if (!current_user_can('edit_shop_orders')) {
            return;
        }

        $language = isset($_POST['docklingua_order_language']) ? sanitize_key(wp_unslash($_POST['docklingua_order_language'])) : '';
        $order = $this->languages->has($language) ? wc_get_order($orderId) : false;

        if ($order instanceof WC_Order && $order->get_meta(self::META_KEY) !== $language) {
            $order->update_meta_data(self::META_KEY, $language);
            $order->save_meta_data();
        }
    }

    private function ofOrder(WC_Abstract_Order $order): ?string
    {
        $language = (string) $order->get_meta(self::META_KEY);

        return $language === '' && $order->get_parent_id() > 0 ? $this->of($order->get_parent_id()) : $language;
    }

    private function ofPost(mixed $subject): ?string
    {
        return is_object($subject) && method_exists($subject, 'get_id') ? (string) get_post_meta((int) $subject->get_id(), self::META_KEY, true) : null;
    }
}
