<?php

declare(strict_types=1);

namespace DockLingua\Migration\Loco;

use DockLingua\Migration\SourceAddon;

defined('ABSPATH') || exit;

final class LocoAddon implements SourceAddon
{
    public const SLUG = 'loco-translate';

    public function __construct(private readonly CustomTranslationsStep $translations)
    {
    }

    public function slug(): string
    {
        return self::SLUG;
    }

    public function purpose(): string
    {
        return __('Translations of plugins and themes edited on the site.', 'docklingua');
    }

    public function steps(): array
    {
        return [$this->translations];
    }
}
