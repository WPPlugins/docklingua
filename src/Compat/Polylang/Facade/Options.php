<?php

declare(strict_types=1);

namespace DockLingua\Compat\Polylang\Facade;

use ArrayAccess;
use DockLingua\Compat\Polylang\PolylangApi;

defined('ABSPATH') || exit;

/**
 * PLL()->options: Polylang settings DockLingua can answer for. Changes are ignored.
 *
 * @implements ArrayAccess<string, mixed>
 */
final class Options implements ArrayAccess
{
    public function __construct(private readonly PolylangApi $api)
    {
    }

    public function offsetExists(mixed $offset): bool
    {
        return array_key_exists((string) $offset, $this->api->options());
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->api->options()[(string) $offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
    }

    public function offsetUnset(mixed $offset): void
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function get_all(): array // phpcs:ignore PSR1.Methods.CamelCapsMethodName -- Polylang API.
    {
        return $this->api->options();
    }
}
