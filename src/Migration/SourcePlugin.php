<?php

declare(strict_types=1);

namespace DockLingua\Migration;

defined('ABSPATH') || exit;

/**
 * An installed plugin that DockLingua replaces.
 */
final class SourcePlugin
{
    public function __construct(
        public readonly string $file,
        public readonly string $name,
        public readonly string $version,
        public readonly bool $active,
        public readonly string $purpose,
        public readonly bool $supported = true,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
