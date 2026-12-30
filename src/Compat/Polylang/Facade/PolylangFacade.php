<?php

declare(strict_types=1);

namespace DockLingua\Compat\Polylang\Facade;

use DockLingua\Compat\Polylang\LanguageView;
use DockLingua\Compat\Polylang\PolylangApi;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.NamingConventions.ValidVariableName, Squiz.NamingConventions.ValidVariableName -- Property names of the Polylang API.

/**
 * The object PLL() returns, limited to the members plugins and themes use.
 *
 * @property-read LanguageView|null $curlang
 */
final class PolylangFacade
{
    public readonly Model $model;
    public readonly LinksModel $links_model;
    public readonly Links $links;
    public readonly Options $options;

    public function __construct(private readonly PolylangApi $api)
    {
        $this->model = new Model($api);
        $this->links_model = new LinksModel($api);
        $this->links = new Links($api);
        $this->options = new Options($api);
    }

    public function __get(string $name): mixed
    {
        return $name === 'curlang' ? $this->api->current() : null;
    }

    public function __isset(string $name): bool
    {
        return $name === 'curlang' && $this->api->current() !== null;
    }
}
