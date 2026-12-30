<?php

declare(strict_types=1);

namespace DockLingua\Migration\Wpml\Addons;

use DockLingua\Migration\Wpml\WpmlAddon;

defined('ABSPATH') || exit;

/**
 * Its data consists of custom fields and strings copied by the other steps.
 */
final class Seo implements WpmlAddon
{
    public function slug(): string
    {
        return 'wp-seo-multilingual';
    }

    public function purpose(): string
    {
        return __('Language versions of SEO titles and sitemaps. It only works together with Yoast SEO or Rank Math.', 'docklingua');
    }

    public function steps(): array
    {
        return [];
    }
}
