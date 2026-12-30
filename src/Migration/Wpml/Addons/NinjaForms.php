<?php

declare(strict_types=1);

namespace DockLingua\Migration\Wpml\Addons;

use DockLingua\Migration\Wpml\WpmlAddon;

defined('ABSPATH') || exit;

/**
 * Translations are stored as strings, so the string steps cover them.
 */
final class NinjaForms implements WpmlAddon
{
    public function slug(): string
    {
        return 'wpml-ninja-forms';
    }

    public function purpose(): string
    {
        return __('Translated labels, messages and emails of Ninja Forms.', 'docklingua');
    }

    public function steps(): array
    {
        return [];
    }
}
