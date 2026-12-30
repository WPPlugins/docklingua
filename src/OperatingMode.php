<?php

declare(strict_types=1);

namespace DockLingua;

use DockLingua\Migration\SourceRegistry;
use DockLingua\Settings\Settings;

defined('ABSPATH') || exit;

/**
 * Decides whether DockLingua may touch the site in this request.
 */
final class OperatingMode
{
    /** Another translation plugin is active, so DockLingua only offers the migration. */
    public const STANDBY = 'standby';

    /** No languages have been chosen yet. */
    public const SETUP = 'setup';

    public const ACTIVE = 'active';

    private ?string $mode = null;

    public function __construct(
        private readonly SourceRegistry $sources,
        private readonly Settings $settings,
    ) {
    }

    public function current(): string
    {
        return $this->mode ??= match (true) {
            $this->sources->active() !== null => self::STANDBY,
            !$this->settings->isConfigured() => self::SETUP,
            default => self::ACTIVE,
        };
    }

    public function isActive(): bool
    {
        return $this->current() === self::ACTIVE;
    }
}
