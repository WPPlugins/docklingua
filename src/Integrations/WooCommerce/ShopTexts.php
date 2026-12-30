<?php

declare(strict_types=1);

namespace DockLingua\Integrations\WooCommerce;

use DockLingua\Content\ElementTranslator;
use DockLingua\Language\LanguageContext;
use DockLingua\Language\LanguageRepository;
use DockLingua\Strings\OptionStrings;
use DockLingua\Strings\StringRepository;
use DockLingua\Strings\StringTranslator;
use DockLingua\Support\Module;
use DockLingua\Support\Request;
use WC_Abstract_Order;
use WC_Payment_Gateway;
use WC_Payment_Gateways;
use WC_Product;
use WC_Shipping_Rate;
use WC_Shipping_Zones;

defined('ABSPATH') || exit;

/**
 * Translates payment methods, shipping methods, attribute labels and account endpoints.
 */
final class ShopTexts implements Module
{
    public const GATEWAYS = 'admin_texts_woocommerce_gateways';
    public const SHIPPING = 'admin_texts_woocommerce_shipping';
    public const ENDPOINTS = 'WP Endpoints';
    public const ATTRIBUTES = 'WordPress';
    public const GATEWAY_FIELDS = ['title', 'description', 'instructions'];

    public function __construct(
        private readonly StringTranslator $translator,
        private readonly StringRepository $strings,
        private readonly OptionStrings $options,
        private readonly LanguageRepository $languages,
        private readonly LanguageContext $context,
        private readonly ElementTranslator $elements,
        private readonly Request $request,
    ) {
    }

    public function register(): void
    {
        add_filter('woocommerce_gateway_title', fn (mixed $title, mixed $id = ''): mixed => $this->gatewayText((string) $id, 'title', $title), 10, 2);
        add_filter('woocommerce_gateway_description', fn (mixed $text, mixed $id = ''): mixed => $this->gatewayText((string) $id, 'description', $text), 10, 2);
        add_filter('woocommerce_order_get_payment_method_title', $this->translateOrderPayment(...), 10, 2);
        add_action('wc_payment_gateways_initialized', $this->translateGateways(...));
        add_action('woocommerce_email_before_order_table', $this->translateInstructions(...), 1);
        add_action('woocommerce_thankyou', $this->translateInstructions(...), 1);
        add_filter('woocommerce_package_rates', $this->translateRates(...));
        add_filter('woocommerce_attribute_label', $this->translateAttributeLabel(...), 10, 3);

        add_filter('woocommerce_get_query_vars', $this->translateEndpoints(...));
        add_action('init', $this->addTranslatedEndpoints(...), 20);

        add_action('updated_option', $this->registerGatewayTexts(...), 10, 3);
        add_action('woocommerce_shipping_zone_method_added', $this->registerShippingMethods(...));
        add_action('woocommerce_settings_saved', $this->registerShippingMethods(...));
    }

    /**
     * @param array<string, WC_Shipping_Rate> $rates
     * @return array<string, WC_Shipping_Rate>
     */
    public function translateRates(array $rates): array
    {
        foreach ($rates as $rate) {
            $label = $this->translator->byName(self::SHIPPING, self::shippingName($rate->get_method_id(), $rate->get_instance_id()));

            if ($label !== null) {
                $rate->set_label($label);
            }
        }

        return $rates;
    }

    /**
     * An order keeps the name of its payment method in the language it was placed in.
     */
    public function translateOrderPayment(mixed $title, mixed $order): mixed
    {
        if (!is_string($title) || $title === '' || !$order instanceof WC_Abstract_Order) {
            return $title;
        }

        $gateway = (string) $order->get_payment_method();
        $settings = $this->options->original("woocommerce_{$gateway}_settings");
        $original = is_array($settings) && is_string($settings['title'] ?? null) && $settings['title'] !== '' ? $settings['title'] : $title;

        return $this->gatewayText($gateway, 'title', $original);
    }

    /**
     * Gateways print their own "instructions" property, so it has to be translated on the object.
     */
    public function translateInstructions(): void
    {
        foreach (WC()->payment_gateways()->payment_gateways() as $gateway) {
            if ($gateway instanceof WC_Payment_Gateway && isset($gateway->instructions)) {
                $gateway->instructions = $this->gatewayText($gateway->id, 'instructions', $gateway->instructions);
            }
        }
    }

    /**
     * @param array<string, string> $endpoints
     * @return array<string, string>
     */
    public function translateEndpoints(array $endpoints): array
    {
        if (!$this->request->isVisitorFacing()) {
            return $endpoints;
        }

        foreach ($endpoints as $key => $endpoint) {
            $endpoints[$key] = $this->translator->approved(self::ENDPOINTS, (string) $key) ?? $endpoint;
        }

        return $endpoints;
    }

    /**
     * Some gateways print their texts without the filters of WooCommerce.
     */
    public function translateGateways(mixed $gateways): void
    {
        if (!$gateways instanceof WC_Payment_Gateways || $this->request->isAdminScreen()) {
            return;
        }

        foreach ($gateways->payment_gateways as $gateway) {
            foreach (self::GATEWAY_FIELDS as $field) {
                if ($gateway instanceof WC_Payment_Gateway && isset($gateway->{$field})) {
                    $gateway->{$field} = $this->gatewayText((string) $gateway->id, $field, $gateway->{$field});
                }
            }
        }
    }

    /**
     * A list of products in every language shows each label in the language of its product.
     */
    public function translateAttributeLabel(mixed $label, mixed $name = '', mixed $product = null): mixed
    {
        if (!is_string($label)) {
            return $label;
        }

        $language = $product instanceof WC_Product && $this->context->isAll() ? $this->elements->postLanguage($product->get_id()) : null;

        return $this->translator->byName(self::ATTRIBUTES, self::attributeName($label), $language) ?? $label;
    }

    /**
     * Rewrite rules are shared by all languages, so every translated endpoint has to be known.
     */
    public function addTranslatedEndpoints(): void
    {
        foreach ($this->languages->codes() as $language) {
            foreach (array_keys(WC()->query->get_query_vars()) as $key) {
                $endpoint = $this->translator->approved(self::ENDPOINTS, (string) $key, $language);

                if ($endpoint !== null) {
                    add_rewrite_endpoint($endpoint, WC()->query->get_endpoints_mask());
                }
            }
        }
    }

    public function registerGatewayTexts(string $option, mixed $old, mixed $value): void
    {
        if (!is_array($value) || preg_match('/^woocommerce_(.+)_settings$/', $option, $match) !== 1 || !did_action('woocommerce_init')) {
            return;
        }

        if (!isset(WC()->payment_gateways()->payment_gateways()[$match[1]])) {
            return;
        }

        foreach (self::GATEWAY_FIELDS as $field) {
            if (is_string($value[$field] ?? null) && $value[$field] !== '') {
                $this->strings->register(self::GATEWAYS, self::gatewayName($match[1], $field), $value[$field]);
            }
        }
    }

    public function registerShippingMethods(): void
    {
        foreach (WC_Shipping_Zones::get_zones() as $zone) {
            foreach ($zone['shipping_methods'] as $method) {
                $this->strings->register(self::SHIPPING, self::shippingName($method->id, $method->instance_id), $method->title);
            }
        }
    }

    /**
     * Texts of gateways may also be translated as texts of WooCommerce, which is where their default values come from.
     */
    private function gatewayText(string $gateway, string $field, mixed $text): mixed
    {
        if (!is_string($text) || $text === '' || ($this->request->isBackground() && !is_locale_switched())) {
            return $text;
        }

        return $this->translator->byName(self::GATEWAYS, self::gatewayName($gateway, $field))
            ?? $this->translator->byText('woocommerce', $text)
            ?? get_translations_for_domain('woocommerce')->translate($text);
    }

    public static function gatewayName(string $gateway, string $field): string
    {
        return "{$gateway}_gateway_{$field}";
    }

    public static function attributeName(string $label): string
    {
        return "taxonomy singular name: {$label}";
    }

    public static function shippingName(string $method, int|string $instance): string
    {
        return $method . $instance . '_shipping_method_title';
    }
}
