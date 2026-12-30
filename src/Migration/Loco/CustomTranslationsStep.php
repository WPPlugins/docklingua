<?php

declare(strict_types=1);

namespace DockLingua\Migration\Loco;

use DockLingua\Migration\MigrationStep;
use DockLingua\Migration\SourceLanguages;
use DockLingua\Migration\StepResult;
use DockLingua\Strings\ScriptTranslations;
use DockLingua\Strings\StringRepository;

defined('ABSPATH') || exit;

/**
 * Copies translations of Loco Translate into the texts of DockLingua. Texts already translated by the main plugin keep
 * their translation, because its translations came before the language files.
 */
final class CustomTranslationsStep implements MigrationStep
{
    /** Texts of the code are not written in any of the site languages. */
    private const CODE_LANGUAGE = '';

    /** @var array<string, string>|null */
    private ?array $locales = null;

    public function __construct(
        private readonly CustomFiles $files,
        private readonly StringRepository $strings,
        private readonly SourceLanguages $languages,
    ) {
    }

    public function id(): string
    {
        return 'loco_translations';
    }

    public function label(): string
    {
        return __('Texts translated in Loco Translate', 'docklingua');
    }

    public function description(): string
    {
        return __('Translations from wp-content/languages/loco, which WordPress reads only while Loco Translate is active, without those equal to the files of plugins and themes. Not copied: languages the site does not have, plural forms of languages that count differently from English, and plural forms of texts used by scripts. Files Loco Translate saved in other folders stay there and keep working.', 'docklingua');
    }

    public function total(): int
    {
        return count($this->files->entries());
    }

    public function importable(): int
    {
        return count(array_filter($this->files->entries(), $this->isImportable(...)));
    }

    public function run(int $cursor, int $limit): StepResult
    {
        $batch = array_slice($this->files->entries(), $cursor, $limit);
        $imported = 0;

        $importable = array_filter($batch, $this->isImportable(...));

        foreach ($importable as $entry) {
            $this->import($entry, $this->locales()[$entry->locale]);
            ++$imported;
        }

        ScriptTranslations::include(array_values(array_unique(array_map(
            static fn (CustomTranslation $entry): string => $entry->domain,
            array_filter($importable, static fn (CustomTranslation $entry): bool => $entry->inScript)
        ))));

        $next = $cursor + count($batch);

        return new StepResult(count($batch), $imported, $next < $this->total() ? $next : null);
    }

    private function isImportable(CustomTranslation $entry): bool
    {
        return isset($this->locales()[$entry->locale]) && $entry->fits();
    }

    /**
     * @return array<string, string>
     */
    private function locales(): array
    {
        return $this->locales ??= $this->languages->locales();
    }

    private function import(CustomTranslation $entry, string $language): void
    {
        $this->translate($entry, $entry->text, $entry->forms[0], $language);

        if ($entry->plural !== null) {
            $this->translate($entry, $entry->plural, $entry->forms[1], $language);
        }
    }

    private function translate(CustomTranslation $entry, string $text, string $translation, string $language): void
    {
        $id = $this->strings->register($entry->domain, md5($text), $text, self::CODE_LANGUAGE, $entry->context);

        if ($this->strings->translation($id, $language) === null) {
            $this->strings->saveTranslation($id, $language, $translation);
        }
    }
}
