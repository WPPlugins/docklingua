<?php

declare(strict_types=1);

namespace DockLingua\Integrations;

use DockLingua\Integrations\Acf\AcfFields;
use DockLingua\Integrations\Acf\AcfOptions;
use DockLingua\Integrations\WooCommerce\Cart;
use DockLingua\Integrations\WooCommerce\Emails;
use DockLingua\Integrations\WooCommerce\OrderLanguage;
use DockLingua\Integrations\WooCommerce\ProductSync;
use DockLingua\Integrations\WooCommerce\ProductTranslations;
use DockLingua\Integrations\WooCommerce\ShopPages;
use DockLingua\Integrations\WooCommerce\ShopTexts;
use DockLingua\Support\Container;
use DockLingua\Support\Module;

defined('ABSPATH') || exit;

/**
 * Starts support for other plugins, but only for those that are installed.
 */
final class Integrations implements Module
{
    private const WOOCOMMERCE = [ShopPages::class, Cart::class, OrderLanguage::class, Emails::class, ShopTexts::class, ProductSync::class, ProductTranslations::class];

    public function __construct(private readonly Container $container)
    {
    }

    public function register(): void
    {
        foreach ($this->available() as $class) {
            $this->container->get($class)->register();
        }
    }

    /**
     * @return list<class-string<Module>>
     */
    private function available(): array
    {
        $modules = array_merge(
            class_exists('WooCommerce') ? self::WOOCOMMERCE : [],
            defined('YITH_WCBK') && class_exists('WooCommerce') ? [YithBooking::class] : [],
            class_exists('ACF') ? [AcfFields::class, AcfOptions::class] : [],
            class_exists('Ninja_Forms') ? [NinjaForms::class] : [],
            defined('FLRT_FILTERS_SET_POST_TYPE') ? [FilterEverything::class] : []
        );

        /**
         * Adds support for more plugins.
         *
         * @param list<class-string<Module>> $modules
         */
        return apply_filters('docklingua_integrations', $modules);
    }
}
