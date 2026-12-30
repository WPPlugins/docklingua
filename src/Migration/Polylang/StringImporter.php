<?php

declare(strict_types=1);

namespace DockLingua\Migration\Polylang;

use DockLingua\Strings\StringRepository;

defined('ABSPATH') || exit;

/**
 * Polylang translates a text wherever it appears, DockLingua translates a named string.
 * This class gives a text found at a known place the translations Polylang keeps for it.
 */
final class StringImporter
{
    public function __construct(
        private readonly PolylangData $data,
        private readonly StringRepository $strings,
    ) {
    }

    /**
     * @return bool Whether Polylang had any translation of the text.
     */
    public function import(string $domain, string $name, string $original, string $context = ''): bool
    {
        $translations = $this->translationsOf($original);

        if ($translations === []) {
            return false;
        }

        $language = $this->languageOf($original, $translations);
        $id = $this->strings->register($domain, $name, $original, $language, $context);

        foreach ($translations as $code => $translation) {
            if ($code !== $language) {
                $this->strings->saveTranslation($id, $code, $translation);
            }
        }

        return true;
    }

    /**
     * @return array<string, string> Translations keyed by language.
     */
    public function translationsOf(string $original): array
    {
        $translations = [];

        foreach ($this->data->dictionaries() as $code => $dictionary) {
            if (isset($dictionary[$original])) {
                $translations[$code] = $dictionary[$original];
            }
        }

        return $translations;
    }

    /**
     * Polylang does not record the language of a text. It is the default language, unless the text is translated
     * into the default language, as happens to labels of plugins written in English.
     *
     * @param array<string, string> $translations
     */
    private function languageOf(string $original, array $translations): string
    {
        $default = $this->data->defaultLanguage();

        if (($translations[$default] ?? $original) === $original) {
            return $default;
        }

        foreach ($this->data->languageCodes() as $code) {
            if (($translations[$code] ?? $original) === $original) {
                return $code;
            }
        }

        return $default;
    }
}
