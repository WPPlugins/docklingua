<?php

declare(strict_types=1);

namespace DockLingua\Migration\Polylang\Steps;

use DockLingua\Migration\Polylang\OptionTexts;
use DockLingua\Migration\Polylang\PolylangData;
use DockLingua\Migration\Polylang\StringImporter;
use DockLingua\Migration\SingleStep;
use DockLingua\Strings\OptionStrings;

defined('ABSPATH') || exit;

/**
 * Translations of settings: the site title, date formats, SEO titles and the settings plugins describe in wpml-config.xml.
 */
final class OptionStringsStep extends SingleStep
{
    private const CORE_OPTIONS = ['blogname' => true, 'blogdescription' => true, 'date_format' => true, 'time_format' => true];

    /** Settings of payment gateways, shipping methods and emails get the names the WooCommerce features look for. */
    private const SHOP_SETTINGS = '/^woocommerce_.+_settings$/';

    public function __construct(
        private readonly PolylangData $data,
        private readonly OptionTexts $texts,
        private readonly StringImporter $importer,
    ) {
    }

    public function id(): string
    {
        return 'option_strings';
    }

    public function label(): string
    {
        return __('Translated settings', 'docklingua');
    }

    public function description(): string
    {
        return __('Site title, tagline, date formats and texts kept in the settings of plugins, such as SEO titles.', 'docklingua');
    }

    public function total(): int
    {
        return count($this->options());
    }

    protected function import(): void
    {
        $registry = [];

        foreach ($this->options() as $option => $keys) {
            $site = OptionStrings::siteString($option);
            $texts = $this->texts->texts($this->texts->raw($option), $keys);

            foreach ($texts as [$path, $text]) {
                [$domain, $name] = $site ?? [OptionStrings::domain($option), OptionStrings::name($option, $path)];
                $this->importer->import($domain, $name, $text);
            }

            if ($site === null && $texts !== []) {
                $registry[$option] = $this->texts->tree($texts);
            }
        }

        $stored = get_option(OptionStrings::OPTION, []);
        update_option(OptionStrings::OPTION, array_merge(is_array($stored) ? $stored : [], $registry), true);
    }

    /**
     * @return array<string, mixed>
     */
    private function options(): array
    {
        $options = $this->data->isRunning() ? $this->data->translatedOptions() + self::CORE_OPTIONS : self::CORE_OPTIONS;

        return array_filter($options, static fn (string $option): bool => preg_match(self::SHOP_SETTINGS, $option) !== 1, ARRAY_FILTER_USE_KEY);
    }
}
