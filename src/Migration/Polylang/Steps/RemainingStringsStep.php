<?php

declare(strict_types=1);

namespace DockLingua\Migration\Polylang\Steps;

use DockLingua\Compat\Polylang\PolylangApi;
use DockLingua\Database\Tables;
use DockLingua\Migration\Polylang\PolylangData;
use DockLingua\Migration\Polylang\StringImporter;
use DockLingua\Migration\SingleStep;

defined('ABSPATH') || exit;

/**
 * Every other translated text, e.g. those of the theme. They are looked up by text, as Polylang does,
 * and take the name and group of the theme or plugin once it registers them again.
 */
final class RemainingStringsStep extends SingleStep
{
    public function __construct(
        private readonly PolylangData $data,
        private readonly StringImporter $importer,
    ) {
    }

    public function id(): string
    {
        return 'remaining_strings';
    }

    public function label(): string
    {
        return __('Other texts', 'docklingua');
    }

    public function description(): string
    {
        return __('Translations of texts of the theme and plugins that were not copied in the steps above.', 'docklingua');
    }

    public function total(): int
    {
        return count($this->originals());
    }

    protected function import(): void
    {
        $known = array_fill_keys($this->importedTexts(), true);

        foreach ($this->originals() as $original) {
            if (!isset($known[$original])) {
                $this->importer->import(PolylangApi::STRING_DOMAIN, $original, $original);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function originals(): array
    {
        return array_values(array_unique(array_merge([], ...array_values(array_map(static fn (array $dictionary): array => array_map('strval', array_keys($dictionary)), $this->data->dictionaries())))));
    }

    /**
     * @return list<string>
     */
    private function importedTexts(): array
    {
        global $wpdb;

        return array_map('strval', $wpdb->get_col($wpdb->prepare('SELECT value FROM %i', Tables::strings()))); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Strings copied in this migration.
    }
}
