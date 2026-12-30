<?php

declare(strict_types=1);

namespace DockLingua\Support;

defined('ABSPATH') || exit;

/**
 * A self-contained feature that attaches itself to WordPress hooks.
 */
interface Module
{
    public function register(): void;
}
