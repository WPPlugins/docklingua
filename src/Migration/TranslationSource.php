<?php

declare(strict_types=1);

namespace DockLingua\Migration;

defined('ABSPATH') || exit;

/**
 * A translation plugin, with its add-ons, whose data can be moved to DockLingua.
 */
interface TranslationSource
{
    public function id(): string;

    public function label(): string;

    /**
     * Whether the source currently translates the site. DockLingua stays idle as long as it does.
     */
    public function isActive(): bool;

    /**
     * Whether there is anything to migrate, even if the plugins are already switched off.
     */
    public function hasData(): bool;

    /**
     * The reason why the data of this source cannot be migrated, e.g. a setting DockLingua does not support, or null.
     */
    public function obstacle(): ?string;

    /**
     * Installed plugins of this source, dependent ones first.
     *
     * @return list<SourcePlugin>
     */
    public function plugins(): array;

    /**
     * Steps of the plugins that are active now: the data of a plugin that is switched off has no effect on the site.
     *
     * @return list<MigrationStep>
     */
    public function steps(): array;

    /**
     * Steps of every plugin of the source, also of those switched off, to describe a finished migration.
     *
     * @return list<MigrationStep>
     */
    public function allSteps(): array;

    /**
     * Things that are deliberately not migrated, described for the administrator.
     *
     * @return list<string>
     */
    public function leftovers(): array;
}
