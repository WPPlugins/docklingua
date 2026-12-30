<?php

declare(strict_types=1);

namespace DockLingua\Compat\Polylang\Facade;

use DockLingua\Compat\Polylang\LanguageView;
use DockLingua\Compat\Polylang\PolylangApi;

defined('ABSPATH') || exit;

// phpcs:disable PSR1.Methods.CamelCapsMethodName -- Method names of the Polylang API.

/**
 * PLL()->links_model.
 */
final class LinksModel
{
    public function __construct(private readonly PolylangApi $api)
    {
    }

    public function switch_language_in_link(string $url, mixed $language): string
    {
        return $this->api->switchLanguageInLink($url, $language);
    }

    public function add_language_to_link(string $url, mixed $language): string
    {
        return $this->api->switchLanguageInLink($url, $language);
    }

    public function remove_language_from_link(string $url): string
    {
        return $this->api->switchLanguageInLink($url, $this->api->default());
    }

    public function home_url(mixed $language): string
    {
        return $this->api->homeUrl($language);
    }

    public function get_language_from_url(string $url = ''): string
    {
        $language = $this->api->languageOfUrl($url);

        return $language instanceof LanguageView ? $language->slug : '';
    }
}
