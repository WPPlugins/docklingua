<?php

declare(strict_types=1);

namespace DockLingua\Strings;

defined('ABSPATH') || exit;

final class StringRecord
{
    public function __construct(
        public readonly int $id,
        public readonly string $domain,
        public readonly string $context,
        public readonly string $name,
        public readonly string $value,
        public readonly string $language,
    ) {
    }

    public static function fromRow(object $row): self
    {
        return new self((int) $row->id, (string) $row->domain, (string) $row->context, (string) $row->name, (string) $row->value, (string) $row->language);
    }
}
