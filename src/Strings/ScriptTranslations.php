<?php

declare(strict_types=1);

namespace DockLingua\Strings;

use DockLingua\Language\LanguageRepository;
use DockLingua\Support\Module;

defined('ABSPATH') || exit;

/**
 * Puts translations edited in the panel into the translations of scripts, as GettextOverrides does for PHP. Only domains
 * whose script translations were migrated get them, so scripts of other plugins stay as they were.
 */
final class ScriptTranslations implements Module
{
    public const DOMAINS_OPTION = 'docklingua_script_domains';

    public function __construct(
        private readonly StringRepository $strings,
        private readonly LanguageRepository $languages,
    ) {
    }

    /**
     * @param list<string> $domains
     */
    public static function include(array $domains): void
    {
        if ($domains === []) {
            return;
        }

        $known = (array) get_option(self::DOMAINS_OPTION, []);

        update_option(self::DOMAINS_OPTION, array_values(array_unique([...$known, ...$domains])), false);
    }

    public function register(): void
    {
        if (get_option(self::DOMAINS_OPTION, []) === []) {
            return;
        }

        add_filter('load_script_translations', $this->overlay(...), 10, 4);
        add_filter('pre_load_script_translations', $this->fillIn(...), 10, 4);
    }

    /**
     * Plural entries of the file stay as they are: the panel keeps one translation of each text.
     */
    public function overlay(mixed $json, mixed $file, mixed $handle, mixed $domain): mixed
    {
        $overrides = $this->overrides((string) $domain);
        $data = $overrides === [] || !is_string($json) ? null : json_decode($json, true);

        if (!is_array($data) || !is_array($data['locale_data']['messages'] ?? null)) {
            return $json;
        }

        foreach ($overrides as $key => $translation) {
            if (count((array) ($data['locale_data']['messages'][$key] ?? [])) < 2) {
                $data['locale_data']['messages'][$key] = $translation;
            }
        }

        return wp_json_encode($data) ?: $json;
    }

    /**
     * A script without a translation file gets the translations of its domain, as Loco Translate did with its own files.
     * WordPress passes no file only on the last attempt.
     */
    public function fillIn(mixed $translations, mixed $file, mixed $handle, mixed $domain): mixed
    {
        $overrides = $translations === null && $file === false ? $this->overrides((string) $domain) : [];

        if ($overrides === []) {
            return $translations;
        }

        $header = ['domain' => 'messages', 'lang' => determine_locale()];

        return wp_json_encode(['domain' => 'messages', 'locale_data' => ['messages' => ['' => $header] + $overrides]]) ?: $translations;
    }

    /**
     * @return array<string, list<string>> Translations keyed the way script translation files key them.
     */
    private function overrides(string $domain): array
    {
        $language = in_array($domain, (array) get_option(self::DOMAINS_OPTION, []), true) ? $this->languages->byLocale(determine_locale())?->code : null;
        $messages = [];

        foreach ($language === null ? [] : $this->strings->overrides($language) as $row) {
            if ($row['domain'] === $domain) {
                $messages[($row['context'] === '' ? '' : $row['context'] . "\4") . $row['value']] = [$row['translation']];
            }
        }

        return $messages;
    }
}
