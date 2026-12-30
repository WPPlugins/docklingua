<?php

declare(strict_types=1);

namespace DockLingua\Admin\Screens;

defined('ABSPATH') || exit;

/**
 * A tab of the DockLingua page.
 */
interface Screen
{
    public function id(): string;

    public function label(): string;

    public function isAvailable(): bool;

    public function render(): void;
}
