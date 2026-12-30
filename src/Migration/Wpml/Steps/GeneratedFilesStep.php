<?php

declare(strict_types=1);

namespace DockLingua\Migration\Wpml\Steps;

use DockLingua\Migration\SingleStep;
use DockLingua\Migration\Wpml\WpmlData;
use DockLingua\Strings\StringRepository;
use MO;

defined('ABSPATH') || exit;

/**
 * WPML serves texts from language files it generates. When a string is removed from its database, the file still
 * translates it, so such texts exist nowhere else.
 */
final class GeneratedFilesStep extends SingleStep
{
    private const DIRECTORY = '/wpml/';

    /** Texts of these domains are looked up by name, so entries missing from the database are outdated for sure. */
    private const NAMED_DOMAINS = '/^(admin_texts_|acf-field-group-|gutenberg-|ninja-forms-\d|block-|wordpress$)/i';

    private const FILE_NAME = '/^(?<domain>.+)-(?<locale>[a-z]{2,3}(?:_[A-Za-z_]+)?)\.mo$/';

    /** @var list<array{domain: string, context: string, text: string, translation: string, language: string}>|null */
    private ?array $orphans = null;

    public function __construct(
        private readonly WpmlData $data,
        private readonly StringRepository $strings,
    ) {
    }

    public function id(): string
    {
        return 'generated_files';
    }

    public function label(): string
    {
        return __('Texts found only in language files', 'docklingua');
    }

    public function description(): string
    {
        return __('Translations WPML no longer keeps in the database, but still shows on the site.', 'docklingua');
    }

    public function total(): int
    {
        return count($this->orphans());
    }

    protected function import(): void
    {
        foreach ($this->orphans() as $orphan) {
            $id = $this->strings->register($orphan['domain'], md5($orphan['text']), $orphan['text'], $this->sourceLanguage($orphan['language']), $orphan['context']);
            $this->strings->saveTranslation($id, $orphan['language'], $orphan['translation']);
        }
    }

    /**
     * @return list<array{domain: string, context: string, text: string, translation: string, language: string}>
     */
    private function orphans(): array
    {
        if ($this->orphans === null) {
            $this->orphans = [];

            foreach (glob(WP_LANG_DIR . self::DIRECTORY . '*.mo') ?: [] as $file) {
                $this->orphans = array_merge($this->orphans, $this->orphansIn($file));
            }
        }

        return $this->orphans;
    }

    /**
     * @return list<array{domain: string, context: string, text: string, translation: string, language: string}>
     */
    private function orphansIn(string $file): array
    {
        $language = preg_match(self::FILE_NAME, basename($file), $match) === 1 ? $this->languageOf($match['locale']) : null;

        if ($language === null || preg_match(self::NAMED_DOMAINS, $match['domain']) === 1) {
            return [];
        }

        $mo = new MO();

        if (!$mo->import_from_file($file)) {
            return [];
        }

        $known = $this->knownTexts($match['domain']);
        $orphans = [];

        foreach ($mo->entries as $entry) {
            $text = (string) $entry->singular;
            $translation = (string) ($entry->translations[0] ?? '');
            $context = (string) $entry->context;

            if ($text !== '' && $translation !== '' && $translation !== $text && !isset($known[$context . "\n" . $text])) {
                $orphans[] = ['domain' => $match['domain'], 'context' => $context, 'text' => $text, 'translation' => $translation, 'language' => $language];
            }
        }

        return $orphans;
    }

    /**
     * @return array<string, true>
     */
    private function knownTexts(string $domain): array
    {
        global $wpdb;

        $known = [];
        $rows = $wpdb->get_results($wpdb->prepare('SELECT gettext_context, name, value FROM %i WHERE context = %s', $this->data->table('strings'), $domain)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

        foreach ($rows ?: [] as $row) {
            $known[$row->gettext_context . "\n" . $row->name] = true;
            $known[$row->gettext_context . "\n" . $row->value] = true;
        }

        return $known;
    }

    private function languageOf(string $locale): ?string
    {
        global $wpdb;

        $code = $wpdb->get_var($wpdb->prepare('SELECT code FROM %i WHERE locale = %s', $this->data->table('locale_map'), $locale)) // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            ?? $wpdb->get_var($wpdb->prepare('SELECT code FROM %i WHERE default_locale = %s AND active = 1', $this->data->table('languages'), $locale)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

        return in_array($code, $this->data->languageCodes(), true) ? (string) $code : null;
    }

    private function sourceLanguage(string $target): string
    {
        $candidates = array_merge(['en', (string) $this->data->setting('default_language')], $this->data->languageCodes());

        return array_values(array_diff($candidates, [$target]))[0];
    }
}
