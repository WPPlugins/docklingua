<?php

declare(strict_types=1);

namespace DockLingua\Migration\Polylang;

use DockLingua\Migration\AddonSource;
use DockLingua\Migration\Loco\LocoTranslate;
use DockLingua\Migration\Polylang\Addons\AcfOptions;
use DockLingua\Migration\Polylang\Addons\Core;
use DockLingua\Migration\Polylang\Addons\Pro;
use DockLingua\Migration\Polylang\Addons\WooCommerce;
use DockLingua\Migration\Polylang\Steps\RemainingStringsStep;
use DockLingua\Migration\SourceAddon;

defined('ABSPATH') || exit;

/**
 * Polylang, Polylang Pro and their add-ons.
 */
final class PolylangSource extends AddonSource
{
    private const DIRECTORIES = 1;

    public function __construct(
        private readonly PolylangData $data,
        private readonly Core $core,
        private readonly Pro $pro,
        private readonly WooCommerce $shop,
        private readonly AcfOptions $acfOptions,
        private readonly RemainingStringsStep $remainingStrings,
        private readonly LocoTranslate $loco,
    ) {
    }

    public function id(): string
    {
        return 'polylang';
    }

    public function label(): string
    {
        return 'Polylang';
    }

    public function hasData(): bool
    {
        return $this->data->isComplete();
    }

    public function obstacle(): ?string
    {
        if ((int) $this->data->setting('force_lang', self::DIRECTORIES) !== self::DIRECTORIES) {
            return __('Polylang takes the language from subdomains, separate domains or the content alone. DockLingua puts the language in a directory, e.g. /en/, so the addresses of pages would change. Switch Polylang to directories first, or keep Polylang.', 'docklingua');
        }

        if (!$this->data->setting('rewrite', true)) {
            return __('Polylang adds "/language/" before the language code in addresses. DockLingua does not, so the addresses of pages would change. Turn this off in Polylang first, or keep Polylang.', 'docklingua');
        }

        return null;
    }

    public function steps(): array
    {
        $steps = parent::steps();

        return $steps === [] ? [] : [...$steps, $this->remainingStrings];
    }

    public function allSteps(): array
    {
        return [...parent::allSteps(), $this->remainingStrings];
    }

    public function leftovers(): array
    {
        return [
            __('License keys and keys of the automatic translation service.', 'docklingua'),
            __('Translated biographies of authors.', 'docklingua'),
            __('Fallback languages and links between synchronized posts of Polylang Pro.', 'docklingua'),
            __('Translated slugs of archives, author and search pages, and of pagination.', 'docklingua'),
        ];
    }

    protected function knownAddons(): array
    {
        /**
         * Teaches DockLingua about more Polylang add-ons.
         *
         * @param list<SourceAddon> $addons
         */
        return (array) apply_filters('docklingua_polylang_addons', [$this->core, $this->pro, $this->shop, $this->acfOptions, $this->loco->addon($this->data)]);
    }

    protected function isCore(string $slug): bool
    {
        return in_array($slug, [Core::SLUG, Pro::SLUG], true);
    }

    /**
     * Polylang Pro includes Polylang, while its own features work only when Polylang Pro is active.
     */
    protected function isRequired(SourceAddon $addon): bool
    {
        return $addon->slug() === Core::SLUG;
    }

    protected function belongsToFamily(array $header): bool
    {
        $required = array_map('trim', explode(',', (string) ($header['RequiresPlugins'] ?? '')));

        return in_array(Core::SLUG, $required, true) || in_array(Pro::SLUG, $required, true) || stripos((string) $header['Name'], 'Polylang') !== false;
    }
}
