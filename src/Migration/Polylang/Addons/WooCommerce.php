<?php

declare(strict_types=1);

namespace DockLingua\Migration\Polylang\Addons;

use DockLingua\Migration\Polylang\PolylangData;
use DockLingua\Migration\Polylang\Steps\OrderLanguagesStep;
use DockLingua\Migration\Polylang\Steps\ShopStringsStep;
use DockLingua\Migration\SourceAddon;

defined('ABSPATH') || exit;

final class WooCommerce implements SourceAddon
{
    public const SLUG = 'polylang-wc';

    public function __construct(
        private readonly PolylangData $data,
        private readonly ShopStringsStep $strings,
        private readonly OrderLanguagesStep $orders,
    ) {
    }

    public function slug(): string
    {
        return self::SLUG;
    }

    public function purpose(): string
    {
        return __('Translated products, shop pages, cart and checkout, shared stock, emails in the language of the order and texts of payment and shipping methods.', 'docklingua');
    }

    public function steps(): array
    {
        return $this->data->isComplete() && function_exists('WC') ? [$this->strings, $this->orders] : [];
    }
}
