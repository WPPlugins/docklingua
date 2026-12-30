<?php

declare(strict_types=1);

namespace DockLingua\Migration;

defined('ABSPATH') || exit;

/**
 * Languages of a translation plugin, as WordPress names them.
 */
interface SourceLanguages
{
    /**
     * @return array<string, string> Language codes keyed by locale, e.g. "en_GB" => "en".
     */
    public function locales(): array;
}
