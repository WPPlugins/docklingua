<?php

declare(strict_types=1);

namespace DockLingua\Migration\Wpml\Addons;

use DockLingua\Migration\Wpml\WpmlAddon;

defined('ABSPATH') || exit;

/**
 * Rules and labels are stored in the WPML settings and string tables, so the steps of those plugins cover them.
 */
final class CustomFields implements WpmlAddon
{
    public function slug(): string
    {
        return 'acfml';
    }

    public function purpose(): string
    {
        return __('Translation rules for Advanced Custom Fields: copied, translated and shared fields, images and galleries, field labels.', 'docklingua');
    }

    public function steps(): array
    {
        return [];
    }
}
