<?php

declare(strict_types=1);

namespace DockLingua\Migration\Wpml\Steps;

use DockLingua\Migration\SingleStep;
use DockLingua\Settings\Settings;

defined('ABSPATH') || exit;

final class ShopSettingsStep extends SingleStep
{
    private const SOURCE_OPTION = '_wcml_settings';

    public function __construct(private readonly Settings $settings)
    {
    }

    public function id(): string
    {
        return 'shop_settings';
    }

    public function label(): string
    {
        return __('Shop settings', 'docklingua');
    }

    public function description(): string
    {
        return __('Default product category in each language.', 'docklingua');
    }

    public function total(): int
    {
        return count($this->defaultCategories());
    }

    protected function import(): void
    {
        $this->settings->update([
            'default_terms' => array_merge((array) $this->settings->get('default_terms'), ['default_product_cat' => $this->defaultCategories()]),
        ]);
    }

    /**
     * @return array<string, int>
     */
    private function defaultCategories(): array
    {
        $settings = (array) get_option(self::SOURCE_OPTION, []);

        return array_map('intval', (array) ($settings['default_categories'] ?? []));
    }
}
