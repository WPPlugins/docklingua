<?php

declare(strict_types=1);

namespace DockLingua\Migration\Loco;

defined('ABSPATH') || exit;

/**
 * One entry of a translation file of Loco Translate.
 */
final class CustomTranslation
{
    /**
     * @param string|null $plural Plural text, empty when the file does not name it, null for a text without plural forms.
     * @param list<string> $forms Translation, or its plural forms.
     * @param bool $countsLikeEnglish Whether the language uses one form for 1 and another for every other number.
     */
    public function __construct(
        public readonly string $domain,
        public readonly string $locale,
        public readonly string $context,
        public readonly string $text,
        public readonly ?string $plural,
        public readonly array $forms,
        public readonly bool $countsLikeEnglish,
        public readonly bool $inScript = false,
    ) {
    }

    /**
     * DockLingua keeps one translation of the singular and one of the plural text, so other plural rules do not fit.
     */
    public function fits(): bool
    {
        return $this->plural === null || ($this->plural !== '' && $this->countsLikeEnglish && count($this->forms) === 2);
    }

    public function key(): string
    {
        return implode("\n", [$this->domain, $this->locale, $this->context, $this->text]);
    }
}
