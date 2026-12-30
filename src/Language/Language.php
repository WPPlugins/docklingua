<?php

declare(strict_types=1);

namespace DockLingua\Language;

defined('ABSPATH') || exit;

final class Language
{
    /**
     * @param array<string, string> $names Name of this language in other languages, keyed by language code.
     */
    public function __construct(
        public readonly string $code,
        public readonly string $locale,
        public readonly string $nativeName,
        public readonly string $englishName,
        public readonly string $hreflang,
        public readonly string $country = '',
        public readonly bool $rtl = false,
        public readonly array $names = [],
        public readonly bool $hidden = false,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(string $code, array $data): self
    {
        $native = (string) ($data['native_name'] ?? $code);

        return new self(
            $code,
            (string) ($data['locale'] ?? $code),
            $native,
            (string) ($data['english_name'] ?? $native),
            (string) ($data['hreflang'] ?? $code),
            (string) ($data['country'] ?? ''),
            (bool) ($data['rtl'] ?? false),
            (array) ($data['names'] ?? []),
            (bool) ($data['hidden'] ?? false),
        );
    }

    public function nameIn(string $code): string
    {
        return $this->names[$code] ?? ($code === $this->code ? $this->nativeName : $this->englishName);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'locale' => $this->locale,
            'native_name' => $this->nativeName,
            'english_name' => $this->englishName,
            'hreflang' => $this->hreflang,
            'country' => $this->country,
            'rtl' => $this->rtl,
            'names' => $this->names,
            'hidden' => $this->hidden,
        ];
    }

    /**
     * Flag emoji built from the country code.
     */
    public function flag(): string
    {
        if (preg_match('/^[A-Z]{2}$/', $this->country) !== 1) {
            return '';
        }

        return implode('', array_map(
            static fn (string $letter): string => html_entity_decode('&#' . (0x1F1E6 + ord($letter) - ord('A')) . ';', ENT_QUOTES, 'UTF-8'),
            str_split($this->country)
        ));
    }

    /**
     * Address of a flag image, for themes that show one. DockLingua ships no images, as flags stand for countries, not languages.
     */
    public function flagUrl(): string
    {
        /**
         * Sets the flag image of a language.
         *
         * @param string   $url
         * @param Language $language
         */
        return (string) apply_filters('docklingua_flag_url', '', $this);
    }
}
