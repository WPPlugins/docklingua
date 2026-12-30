<?php

declare(strict_types=1);

namespace DockLingua\Migration\Polylang\Steps;

use DockLingua\Migration\SingleStep;
use DockLingua\Settings\Settings;

defined('ABSPATH') || exit;

/**
 * ACF Options for Polylang keeps the values of option pages per locale. DockLingua reads them the same way, so nothing has to be moved.
 */
final class AcfOptionsStep extends SingleStep
{
    public function __construct(private readonly Settings $settings)
    {
    }

    public function id(): string
    {
        return 'acf_options';
    }

    public function label(): string
    {
        return __('Option pages of ACF', 'docklingua');
    }

    public function description(): string
    {
        return __('Values of option pages stay saved per language; DockLingua shows the value of the current language and falls back to the common one.', 'docklingua');
    }

    public function total(): int
    {
        return 1;
    }

    protected function import(): void
    {
        $this->settings->update(['acf_options_by_locale' => true]);
    }
}
