<?php

declare(strict_types=1);

namespace DockLingua\Migration\Polylang\Steps;

use DockLingua\Integrations\WooCommerce\ShopTexts;
use DockLingua\Migration\Polylang\OptionTexts;
use DockLingua\Migration\Polylang\StringImporter;
use DockLingua\Migration\SingleStep;
use DockLingua\Strings\OptionStrings;
use WC_Shipping_Zone;
use WC_Shipping_Zones;

defined('ABSPATH') || exit;

/**
 * Translations of the texts Polylang for WooCommerce translates: payment and shipping methods, emails, attributes and shop settings.
 */
final class ShopStringsStep extends SingleStep
{
    /** Shop settings whose whole value is a translated text. */
    private const OPTIONS = [
        'woocommerce_email_footer_text',
        'woocommerce_demo_store_notice',
        'woocommerce_price_display_suffix',
        'woocommerce_currency_pos',
        'woocommerce_price_thousand_sep',
        'woocommerce_price_decimal_sep',
        'woocommerce_registration_privacy_policy_text',
        'woocommerce_checkout_privacy_policy_text',
        'woocommerce_checkout_terms_and_conditions_checkbox_text',
        'woocommerce_email_from_name',
        'woocommerce_email_from_address',
        'woocommerce_email_header_image',
    ];

    private const EMAIL_FIELDS = '/^(subject|heading|additional_content)/';

    public function __construct(
        private readonly OptionTexts $texts,
        private readonly StringImporter $importer,
    ) {
    }

    public function id(): string
    {
        return 'shop_strings';
    }

    public function label(): string
    {
        return __('Texts of the shop', 'docklingua');
    }

    public function description(): string
    {
        return __('Names and descriptions of payment and shipping methods, email subjects and headings, attribute names and texts of shop settings.', 'docklingua');
    }

    public function total(): int
    {
        return count($this->strings());
    }

    protected function import(): void
    {
        $registry = [];

        foreach ($this->strings() as [$domain, $name, $text, $option, $key]) {
            $this->importer->import($domain, $name, $text);

            if ($option !== null) {
                $registry[$option] = $key === null ? true : array_merge(is_array($registry[$option] ?? null) ? $registry[$option] : [], [$key => true]);
            }
        }

        $stored = get_option(OptionStrings::OPTION, []);
        update_option(OptionStrings::OPTION, array_merge(is_array($stored) ? $stored : [], $registry), true);
    }

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: ?string, 4: ?string}> Domain, name, text, and the option and key that keep it, if it is to be translated as a setting.
     */
    private function strings(): array
    {
        if (!function_exists('WC')) {
            return [];
        }

        return array_merge($this->options(), $this->gateways(), $this->shippingMethods(), $this->emails(), $this->attributes());
    }

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: ?string, 4: ?string}>
     */
    private function options(): array
    {
        $strings = [];

        foreach (self::OPTIONS as $option) {
            $value = $this->texts->raw($option);

            if (is_string($value) && $value !== '') {
                $strings[] = [OptionStrings::domain($option), $option, $value, $option, null];
            }
        }

        return $strings;
    }

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: ?string, 4: ?string}>
     */
    private function gateways(): array
    {
        $strings = [];

        foreach (array_keys(WC()->payment_gateways()->payment_gateways()) as $gateway) {
            $settings = $this->texts->raw("woocommerce_{$gateway}_settings");

            foreach (ShopTexts::GATEWAY_FIELDS as $field) {
                if (is_array($settings) && is_string($settings[$field] ?? null) && $settings[$field] !== '') {
                    $strings[] = [ShopTexts::GATEWAYS, ShopTexts::gatewayName((string) $gateway, $field), $settings[$field], null, null];
                }
            }
        }

        return $strings;
    }

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: ?string, 4: ?string}>
     */
    private function shippingMethods(): array
    {
        $strings = [];
        $zones = array_merge([new WC_Shipping_Zone(0)], array_map(static fn (array $zone): WC_Shipping_Zone => new WC_Shipping_Zone((int) $zone['id']), WC_Shipping_Zones::get_zones()));

        foreach ($zones as $zone) {
            foreach ($zone->get_shipping_methods() as $method) {
                $settings = $this->texts->raw($method->get_instance_option_key());
                $title = is_array($settings) ? ($settings['title'] ?? $settings['method_title'] ?? null) : null;

                if (is_string($title) && $title !== '') {
                    $strings[] = [ShopTexts::SHIPPING, ShopTexts::shippingName((string) $method->id, (int) $method->instance_id), $title, null, null];
                }
            }
        }

        return $strings;
    }

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: ?string, 4: ?string}>
     */
    private function emails(): array
    {
        $strings = [];

        foreach (WC()->mailer()->get_emails() as $email) {
            $option = $email->get_option_key();
            $settings = $this->texts->raw($option);

            foreach (is_array($settings) ? $settings : [] as $key => $text) {
                if (preg_match(self::EMAIL_FIELDS, (string) $key) === 1 && is_string($text) && $text !== '') {
                    $strings[] = [OptionStrings::domain($option), OptionStrings::name($option, [(string) $key]), $text, $option, (string) $key];
                }
            }
        }

        return $strings;
    }

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: ?string, 4: ?string}>
     */
    private function attributes(): array
    {
        global $wpdb;

        $labels = $wpdb->get_col($wpdb->prepare('SELECT attribute_label FROM %i WHERE attribute_label <> %s', $wpdb->prefix . 'woocommerce_attribute_taxonomies', '')); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Labels as saved, without the filters that translate them.

        return array_map(static fn (string $label): array => [ShopTexts::ATTRIBUTES, ShopTexts::attributeName($label), $label, null, null], array_map('strval', $labels));
    }
}
