<?php

declare(strict_types=1);

namespace DockLingua\Compat\Polylang\Facade;

use DockLingua\Compat\Polylang\PolylangApi;

defined('ABSPATH') || exit;

// phpcs:disable PSR1.Methods.CamelCapsMethodName -- Method names of the Polylang API.

/**
 * PLL()->links.
 */
final class Links
{
    public function __construct(private readonly PolylangApi $api)
    {
    }

    public function get_translation_url(mixed $language): string
    {
        return $this->api->translationUrl($language);
    }

    public function get_home_url(mixed $language = '', bool $isSearch = false): string
    {
        return $this->api->homeUrl($language);
    }
}
