<?php

declare(strict_types=1);

namespace DockLingua\Migration\Loco;

use DockLingua\Migration\SourceLanguages;
use DockLingua\Strings\StringRepository;

defined('ABSPATH') || exit;

/**
 * Loco Translate works next to a translation plugin, so it is migrated together with it, in the languages it has.
 */
final class LocoTranslate
{
    public function __construct(
        private readonly CustomFiles $files,
        private readonly StringRepository $strings,
    ) {
    }

    public function addon(SourceLanguages $languages): LocoAddon
    {
        return new LocoAddon(new CustomTranslationsStep($this->files, $this->strings, $languages));
    }
}
