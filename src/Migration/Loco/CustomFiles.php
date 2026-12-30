<?php

declare(strict_types=1);

namespace DockLingua\Migration\Loco;

use MO;
use WP_Translation_File;

defined('ABSPATH') || exit;

/**
 * Translations Loco Translate keeps in its own directory, wp-content/languages/loco by default. WordPress reads them
 * only while Loco Translate is active, before the files it would read anyway. Entries equal to those files change
 * nothing, so they are left out.
 */
final class CustomFiles
{
    private const KINDS = ['', 'plugins/', 'themes/'];

    private const LOCALE = '(?<locale>[a-z]{2,3}(?:_[A-Za-z0-9]+)*)';

    private const ENGLISH_PLURALS = '/^nplurals=2;plural=\(?n!=1\)?;?$/';

    /** @var list<CustomTranslation>|null */
    private ?array $entries = null;

    /**
     * @return list<CustomTranslation>
     */
    public function entries(): array
    {
        if ($this->entries === null) {
            $entries = [];
            $directory = $this->directory();

            foreach ($directory === '' ? [] : self::KINDS as $kind) {
                foreach (glob($directory . $kind . '*.mo') ?: [] as $file) {
                    $entries += $this->fromMo($file, $kind);
                }

                foreach (glob($directory . $kind . '*.json') ?: [] as $file) {
                    $entries += $this->fromJson($file, $kind);
                }
            }

            $this->entries = array_values($entries);
        }

        return $this->entries;
    }

    /**
     * With a trailing slash, or empty when Loco Translate is told not to use its own directory.
     */
    private function directory(): string
    {
        $directory = defined('LOCO_LANG_DIR') ? (string) LOCO_LANG_DIR : WP_LANG_DIR . '/loco';

        return $directory !== '' && is_dir($directory) ? trailingslashit($directory) : '';
    }

    /**
     * @return array<string, CustomTranslation>
     */
    private function fromMo(string $file, string $kind): array
    {
        $name = $this->parseName(basename($file), $kind, '\.mo');
        $mo = new MO();

        if ($name === null || !$mo->import_from_file($file)) {
            return [];
        }

        [$domain, $locale] = $name;
        $loaded = $this->loadedWithoutLoco($kind, $domain, $locale, basename($file));
        $countsLikeEnglish = $this->countsLikeEnglish((string) ($mo->headers['Plural-Forms'] ?? ''));
        $entries = [];

        foreach ($mo->entries as $entry) {
            $forms = array_values(array_map('strval', (array) $entry->translations));
            $context = (string) $entry->context;
            $key = ($context === '' ? '' : $context . "\4") . $entry->singular;

            if ($entry->singular === '' || implode('', $forms) === '' || ($loaded[$key] ?? null) === implode("\0", $forms)) {
                continue;
            }

            $translation = new CustomTranslation($domain, $locale, $context, (string) $entry->singular, $entry->is_plural ? (string) $entry->plural : null, $forms, $countsLikeEnglish);
            $entries[$translation->key()] = $translation;
        }

        return $entries;
    }

    /**
     * Translations of scripts. Their files name only the singular text of a plural entry.
     *
     * @return array<string, CustomTranslation>
     */
    private function fromJson(string $file, string $kind): array
    {
        $name = $this->parseName(basename($file), $kind, '-[a-f0-9]{32}\.json');
        $messages = $this->messages($file);

        if ($name === null || $messages === []) {
            return [];
        }

        [$domain, $locale] = $name;
        $loaded = $this->messages(WP_LANG_DIR . '/' . $kind . basename($file));
        $header = (array) ($messages[''] ?? []);
        $countsLikeEnglish = $this->countsLikeEnglish((string) ($header['plural-forms'] ?? $header['plural_forms'] ?? ''));
        $entries = [];

        foreach ($messages as $key => $forms) {
            $forms = array_values(array_map('strval', (array) $forms));

            if ($key === '' || implode('', $forms) === '' || ($loaded[$key] ?? null) === $forms) {
                continue;
            }

            [$context, $text] = str_contains((string) $key, "\4") ? explode("\4", (string) $key, 2) : ['', (string) $key];
            $translation = new CustomTranslation($domain, $locale, $context, $text, count($forms) > 1 ? '' : null, $forms, $countsLikeEnglish, true);
            $entries[$translation->key()] = $translation;
        }

        return $entries;
    }

    /**
     * Files of WordPress itself sit in the main directory and belong to the "default" domain.
     *
     * @return array{string, string}|null Domain and locale.
     */
    private function parseName(string $file, string $kind, string $suffix): ?array
    {
        $pattern = $kind === '' ? '/^(?:[a-z-]+-)?' . self::LOCALE . $suffix . '$/' : '/^(?<domain>.+)-' . self::LOCALE . $suffix . '$/';

        if (preg_match($pattern, $file, $match) !== 1) {
            return null;
        }

        return [$kind === '' ? 'default' : $match['domain'], $match['locale']];
    }

    /**
     * Translations WordPress reads when Loco Translate is off: from the languages directory, or else from the plugin
     * or the theme.
     *
     * @return array<string, string> Translations keyed by text, plural forms joined with a null character.
     */
    private function loadedWithoutLoco(string $kind, string $domain, string $locale, string $file): array
    {
        $candidates = [WP_LANG_DIR . '/' . $kind . $file];

        if ($kind !== '') {
            $candidates[] = $this->authorFile($kind, $domain, $locale);
        }

        foreach (array_filter($candidates) as $candidate) {
            $php = substr($candidate, 0, -3) . '.l10n.php';
            $translations = WP_Translation_File::create(is_readable($php) ? $php : $candidate);
            $entries = $translations === false ? [] : $translations->entries();

            if ($translations !== false && !is_string($translations->error())) {
                return $entries;
            }
        }

        return [];
    }

    /**
     * Plugins name their files after the domain and the locale, themes after the locale only.
     */
    private function authorFile(string $kind, string $domain, string $locale): ?string
    {
        if ($kind === 'themes/') {
            foreach (wp_get_themes() as $theme) {
                if (($theme->get('TextDomain') ?: $theme->get_stylesheet()) === $domain) {
                    return $this->inDirectory($theme->get_stylesheet_directory(), (string) $theme->get('DomainPath'), $locale . '.mo');
                }
            }

            return null;
        }

        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        foreach (get_plugins() as $file => $header) {
            if (($header['TextDomain'] ?: dirname($file)) === $domain) {
                return $this->inDirectory(WP_PLUGIN_DIR . '/' . dirname($file), (string) $header['DomainPath'], $domain . '-' . $locale . '.mo');
            }
        }

        return null;
    }

    private function inDirectory(string $root, string $domainPath, string $file): string
    {
        return rtrim($root . '/' . trim($domainPath, '/'), '/') . '/' . $file;
    }

    /**
     * @return array<string, mixed>
     */
    private function messages(string $file): array
    {
        $data = is_readable($file) ? wp_json_file_decode($file, ['associative' => true]) : null;
        $messages = is_array($data) ? ($data['locale_data']['messages'] ?? $data['locale_data'][(string) ($data['domain'] ?? '')] ?? null) : null;

        return is_array($messages) ? $messages : [];
    }

    private function countsLikeEnglish(string $rule): bool
    {
        return preg_match(self::ENGLISH_PLURALS, (string) preg_replace('/\s+/', '', $rule)) === 1;
    }
}
