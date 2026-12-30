<?php

declare(strict_types=1);

namespace DockLingua\Migration;

defined('ABSPATH') || exit;

/**
 * A plugin of a translation plugin family: what it does on the site and which data it owns.
 */
interface SourceAddon
{
    /**
     * Directory of the plugin, e.g. "wpml-string-translation".
     */
    public function slug(): string;

    public function purpose(): string;

    /**
     * @return list<MigrationStep>
     */
    public function steps(): array;
}
