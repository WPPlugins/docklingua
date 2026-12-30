<?php

declare(strict_types=1);

namespace DockLingua\Strings;

use DockLingua\Language\LanguageRepository;
use DockLingua\Support\Module;

defined('ABSPATH') || exit;

/**
 * Puts translations edited in the panel before the ones from language files.
 */
final class GettextOverrides implements Module
{
    private ?string $language = null;

    public function __construct(
        private readonly StringTranslator $strings,
        private readonly LanguageRepository $languages,
    ) {
    }

    public function register(): void
    {
        $forget = function (): void {
            $this->language = null;
        };

        add_action('change_locale', $forget);
        add_action('set_current_user', $forget);
        add_action('docklingua_language_switched', $forget);
        add_filter('gettext', $this->translate(...), 1, 3);
        add_filter('gettext_with_context', $this->translateWithContext(...), 1, 4);
        add_filter('ngettext', $this->translatePlural(...), 1, 5);
        add_filter('ngettext_with_context', $this->translatePluralWithContext(...), 1, 6);
    }

    public function translate(mixed $translation, mixed $text, mixed $domain): mixed
    {
        return $this->find((string) $text, (string) $domain) ?? $translation;
    }

    public function translateWithContext(mixed $translation, mixed $text, mixed $context, mixed $domain): mixed
    {
        return $this->find((string) $text, (string) $domain, (string) $context) ?? $translation;
    }

    public function translatePlural(mixed $translation, mixed $single, mixed $plural, mixed $number, mixed $domain): mixed
    {
        return $this->findPlural((string) $single, (string) $plural, (int) $number, (string) $domain) ?? $translation;
    }

    public function translatePluralWithContext(mixed $translation, mixed $single, mixed $plural, mixed $number, mixed $context, mixed $domain): mixed
    {
        return $this->findPlural((string) $single, (string) $plural, (int) $number, (string) $domain, (string) $context) ?? $translation;
    }

    /**
     * Singular and plural forms are stored as separate texts. A missing plural falls back to the singular, the same way
     * WordPress treats language files without plural forms.
     */
    private function findPlural(string $single, string $plural, int $number, string $domain, string $context = ''): ?string
    {
        return ($number === 1 ? null : $this->find($plural, $domain, $context)) ?? $this->find($single, $domain, $context);
    }

    private function find(string $text, string $domain, string $context = ''): ?string
    {
        $language = $this->language();

        if ($text === '' || $language === '') {
            return null;
        }

        return $this->strings->byText($domain, $text, $language, $context);
    }

    private function language(): string
    {
        return $this->language ??= $this->languages->byLocale(determine_locale())?->code ?? '';
    }
}
