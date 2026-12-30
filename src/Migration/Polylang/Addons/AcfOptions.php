<?php

declare(strict_types=1);

namespace DockLingua\Migration\Polylang\Addons;

use DockLingua\Migration\Polylang\Steps\AcfOptionsStep;
use DockLingua\Migration\SourceAddon;

defined('ABSPATH') || exit;

final class AcfOptions implements SourceAddon
{
    public const SLUG = 'acf-options-for-polylang';

    public function __construct(private readonly AcfOptionsStep $options)
    {
    }

    public function slug(): string
    {
        return self::SLUG;
    }

    public function purpose(): string
    {
        return __('Separate values of ACF option pages for each language.', 'docklingua');
    }

    public function steps(): array
    {
        return [$this->options];
    }
}
