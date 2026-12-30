<?php

declare(strict_types=1);

namespace DockLingua\Migration\Polylang\Steps;

use DockLingua\Migration\Polylang\OptionTexts;
use DockLingua\Migration\Polylang\PolylangData;
use DockLingua\Migration\Polylang\StringImporter;
use DockLingua\Migration\SingleStep;
use DockLingua\Strings\WidgetStrings;

defined('ABSPATH') || exit;

/**
 * Translations of texts registered by plugins through the WPML functions of Polylang, and of widgets.
 */
final class StringsStep extends SingleStep
{
    private const WIDGET_FIELDS = ['title' => 'title', 'text' => 'text', 'content' => 'text'];

    public function __construct(
        private readonly PolylangData $data,
        private readonly OptionTexts $texts,
        private readonly StringImporter $importer,
    ) {
    }

    public function id(): string
    {
        return 'strings';
    }

    public function label(): string
    {
        return __('Texts of plugins and widgets', 'docklingua');
    }

    public function description(): string
    {
        return __('Texts plugins registered for translation, and titles and texts of widgets.', 'docklingua');
    }

    public function total(): int
    {
        return count($this->data->wpmlStrings()) + count($this->widgetTexts());
    }

    protected function import(): void
    {
        foreach ($this->data->wpmlStrings() as $string) {
            $this->importer->import($string['context'], $string['name'], $string['string']);
        }

        foreach ($this->widgetTexts() as [$field, $text]) {
            $this->importer->import(WidgetStrings::DOMAIN, WidgetStrings::PREFIXES[$field] . md5($text), $text);
        }
    }

    /**
     * Widgets shown in one language only are not translated by Polylang.
     *
     * @return list<array{0: string, 1: string}> Field and text.
     */
    private function widgetTexts(): array
    {
        global $wpdb;

        $texts = [];
        $options = $wpdb->get_col($wpdb->prepare('SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like('widget_') . '%')); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read once during the migration.

        foreach ($options as $option) {
            foreach ((array) $this->texts->raw((string) $option) as $instance) {
                if (!is_array($instance) || !empty($instance['pll_lang'])) {
                    continue;
                }

                foreach (self::WIDGET_FIELDS as $field => $kind) {
                    if (isset($instance[$field]) && is_string($instance[$field]) && $instance[$field] !== '') {
                        $texts[] = [$kind, $instance[$field]];
                    }
                }
            }
        }

        return $texts;
    }
}
