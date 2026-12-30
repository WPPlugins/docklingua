<?php

declare(strict_types=1);

namespace DockLingua\Database;

defined('ABSPATH') || exit;

final class TranslationRecord
{
    public function __construct(
        public readonly int $id,
        public readonly ElementType $type,
        public readonly string $subtype,
        public readonly int $elementId,
        public readonly int $groupId,
        public readonly string $language,
        public readonly ?string $sourceLanguage,
        public readonly bool $needsUpdate,
    ) {
    }

    public static function fromRow(object $row): self
    {
        return new self(
            (int) $row->translation_id,
            ElementType::from((string) $row->element_type),
            (string) $row->subtype,
            (int) $row->element_id,
            (int) $row->group_id,
            (string) $row->language,
            $row->source_language === null || $row->source_language === '' ? null : (string) $row->source_language,
            (bool) $row->needs_update,
        );
    }

    public function isOriginal(): bool
    {
        return $this->sourceLanguage === null;
    }
}
