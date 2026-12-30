<?php

declare(strict_types=1);

namespace DockLingua\Migration\Wpml\Addons;

use DockLingua\Migration\Wpml\Steps\OrderLanguagesStep;
use DockLingua\Migration\Wpml\Steps\ShopSettingsStep;
use DockLingua\Migration\Wpml\WpmlAddon;

defined('ABSPATH') || exit;

final class WooCommerce implements WpmlAddon
{
    public function __construct(
        private readonly ShopSettingsStep $settings,
        private readonly OrderLanguagesStep $orders,
    ) {
    }

    public function slug(): string
    {
        return 'woocommerce-multilingual';
    }

    public function purpose(): string
    {
        return __('Translated shop pages, cart, stock shared by product translations, and emails in the language of the order.', 'docklingua');
    }

    public function steps(): array
    {
        return get_option('_wcml_settings') === false ? [] : [$this->settings, $this->orders];
    }
}
