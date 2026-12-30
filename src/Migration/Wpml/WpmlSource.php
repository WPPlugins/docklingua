<?php

declare(strict_types=1);

namespace DockLingua\Migration\Wpml;

use DockLingua\Migration\AddonSource;
use DockLingua\Migration\Loco\LocoTranslate;
use DockLingua\Migration\SourceAddon;
use DockLingua\Migration\Wpml\Addons\Core;
use DockLingua\Migration\Wpml\Addons\CustomFields;
use DockLingua\Migration\Wpml\Addons\NinjaForms;
use DockLingua\Migration\Wpml\Addons\Seo;
use DockLingua\Migration\Wpml\Addons\StringTranslation;
use DockLingua\Migration\Wpml\Addons\WooCommerce;

defined('ABSPATH') || exit;

final class WpmlSource extends AddonSource
{
    private const VENDOR = 'OnTheGoSystems';
    private const DIRECTORIES = 1;

    public function __construct(
        private readonly WpmlData $data,
        private readonly Core $core,
        private readonly StringTranslation $strings,
        private readonly WooCommerce $shop,
        private readonly CustomFields $customFields,
        private readonly Seo $seo,
        private readonly NinjaForms $forms,
        private readonly LocoTranslate $loco,
    ) {
    }

    public function id(): string
    {
        return 'wpml';
    }

    public function label(): string
    {
        return 'WPML';
    }

    public function hasData(): bool
    {
        return $this->data->isComplete();
    }

    public function obstacle(): ?string
    {
        if ((int) $this->data->setting('language_negotiation_type', self::DIRECTORIES) !== self::DIRECTORIES) {
            return __('WPML takes the language from separate domains or from a URL parameter. DockLingua puts the language in a directory, e.g. /en/, so the addresses of pages would change. Switch WPML to directories first, or keep WPML.', 'docklingua');
        }

        return null;
    }

    public function leftovers(): array
    {
        return [
            __('History of translation jobs, translator accounts and statistics.', 'docklingua'),
            __('Keys and connections of the automatic translation service.', 'docklingua'),
            __('Caches, logs and generated language files.', 'docklingua'),
            __('Records of deleted posts and terms.', 'docklingua'),
        ];
    }

    protected function knownAddons(): array
    {
        /**
         * Teaches DockLingua about more WPML add-ons.
         *
         * @param list<SourceAddon> $addons
         */
        return (array) apply_filters('docklingua_wpml_addons', [$this->core, $this->strings, $this->shop, $this->customFields, $this->seo, $this->forms, $this->loco->addon($this->data)]);
    }

    protected function isCore(string $slug): bool
    {
        return $slug === Core::SLUG;
    }

    protected function belongsToFamily(array $header): bool
    {
        return str_contains((string) $header['Author'], self::VENDOR) && preg_match('/WPML|Multilingual/i', $header['Name'] . $header['Description']) === 1;
    }
}
