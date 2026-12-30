<?php

declare(strict_types=1);

namespace DockLingua\Compat\Wpml;

use DockLingua\Content\ElementTranslator;
use DockLingua\Database\ElementType;
use DockLingua\Database\TranslationRecord;
use DockLingua\Database\TranslationRepository;
use DockLingua\Frontend\LanguageSwitcher;
use DockLingua\Language\LanguageContext;
use DockLingua\Language\LanguageRepository;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Settings\Settings;
use DockLingua\Settings\TranslationMode;
use DockLingua\Strings\StringRepository;
use DockLingua\Strings\StringTranslator;
use DockLingua\Support\Request;
use DockLingua\Url\UrlConverter;

defined('ABSPATH') || exit;

/**
 * Answers the questions other plugins and themes ask through the WPML API.
 */
final class Api
{
    private const MODES = ['none' => '0', 'translate' => '1', 'fallback' => '2'];

    public function __construct(
        private readonly LanguageContext $context,
        private readonly LanguageRepository $languages,
        private readonly LanguageSwitcher $switcher,
        private readonly ElementTranslator $elements,
        private readonly TranslationRepository $translations,
        private readonly StringRepository $strings,
        private readonly StringTranslator $translator,
        private readonly ContentPolicy $policy,
        private readonly Settings $settings,
        private readonly UrlConverter $urls,
        private readonly Request $request,
    ) {
    }

    public function currentLanguage(): string
    {
        return $this->context->current();
    }

    public function defaultLanguage(): string
    {
        return $this->context->default();
    }

    public function switchLanguage(?string $code): void
    {
        $this->context->switchTo($code === '' ? null : $code);

        $locale = $this->languages->get($this->context->currentOrDefault())?->locale;

        if ($locale === null || $locale === determine_locale() || $this->request->isAdminScreen()) {
            return;
        }

        switch_to_locale($locale);
    }

    /**
     * @param mixed $id
     */
    public function objectId(mixed $id, string $type = 'post', bool $returnOriginal = false, ?string $language = null): mixed
    {
        $elementId = is_numeric($id) ? (int) $id : 0;

        if ($elementId <= 0) {
            return $id;
        }

        $elementType = $this->elementType($type);
        $subtype = match (true) {
            $type === 'any', $type === 'post' && get_post_type($elementId) !== false => (string) get_post_type($elementId),
            default => $this->subtype($type),
        };
        $isTranslatable = $elementType === ElementType::Term ? $this->policy->isTaxonomyTranslatable($subtype) : $this->policy->isPostTypeTranslatable($subtype);

        if (!$isTranslatable) {
            return $elementId;
        }

        $language = $language === null || $language === '' ? $this->context->currentOrDefault() : $language;

        return $this->translations->translatedId($elementType, $elementId, $language) ?? ($returnOriginal ? $elementId : null);
    }

    /**
     * @param array<string, mixed>|string $arguments
     * @return array<string, array<string, mixed>>
     */
    public function activeLanguages(array|string $arguments = []): array
    {
        $arguments = wp_parse_args($arguments, ['skip_missing' => !$this->settings->enabled('hide_missing_languages') ? 0 : 1]);
        $current = $this->context->currentOrDefault();
        $items = [];

        foreach ($this->switcher->items((bool) $arguments['skip_missing']) as $code => $item) {
            $items[$code] = [
                'code' => $code,
                'id' => (string) (1 + (int) array_search($code, $this->languages->codes(), true)),
                'native_name' => $item['language']->nativeName,
                'major' => '1',
                'active' => $item['current'] ? '1' : 0,
                'default_locale' => $item['language']->locale,
                'encode_url' => '0',
                'tag' => $item['language']->hreflang,
                'missing' => (int) $item['missing'],
                'translated_name' => $item['language']->nameIn($current),
                'url' => $item['url'],
                'country_flag_url' => $item['language']->flagUrl(),
                'language_code' => $code,
            ];
        }

        return $items;
    }

    /**
     * Same list without links, as returned by $sitepress->get_active_languages().
     *
     * @return array<string, array<string, mixed>>
     */
    public function languageList(): array
    {
        $current = $this->context->currentOrDefault();
        $list = [];

        foreach ($this->languages->all() as $code => $language) {
            $list[$code] = [
                'code' => $language->code,
                'english_name' => $language->englishName,
                'native_name' => $language->nativeName,
                'display_name' => $language->nameIn($current),
                'default_locale' => $language->locale,
                'tag' => $language->hreflang,
                'active' => '1',
                'major' => '1',
                'encode_url' => '0',
            ];
        }

        return $list;
    }

    public function homeUrl(?string $language = null): string
    {
        return $this->urls->home($language ?? $this->context->currentOrDefault());
    }

    public function convertUrl(string $url, ?string $language = null): string
    {
        return $this->urls->convert($url, $language === null || $language === '' ? $this->context->currentOrDefault() : $language);
    }

    public function flagUrl(string $code): string
    {
        return $this->languages->get($code)?->flagUrl() ?? '';
    }

    public function elementLanguage(int $id, string $type): ?string
    {
        return $this->translations->language($this->elementType($type), $id);
    }

    public function record(int $id, string $type): ?TranslationRecord
    {
        return $this->translations->find($this->elementType($type), $id);
    }

    /**
     * @return array<string, object> Translations in the shape WPML returns them, keyed by language.
     */
    public function elementTranslations(int $groupId): array
    {
        return array_map(static fn (TranslationRecord $record): object => (object) [
            'translation_id' => (string) $record->id,
            'language_code' => $record->language,
            'element_id' => (string) $record->elementId,
            'source_language_code' => $record->sourceLanguage,
            'element_type' => ($record->type === ElementType::Term ? 'tax_' : 'post_') . $record->subtype,
            'original' => $record->isOriginal() ? '1' : '0',
            'post_title' => $record->type === ElementType::Post ? get_the_title($record->elementId) : null,
            'post_status' => $record->type === ElementType::Post ? get_post_status($record->elementId) : null,
        ], $this->translations->group($groupId));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    public function saveElement(array $arguments): void
    {
        $id = (int) ($arguments['element_id'] ?? 0);
        $language = (string) ($arguments['language_code'] ?? '');

        if ($id <= 0 || !$this->languages->has($language)) {
            return;
        }

        $type = (string) ($arguments['element_type'] ?? 'post_post');
        $source = (string) ($arguments['source_language_code'] ?? '');
        $this->translations->save(
            $this->elementType($type),
            $this->subtype($type),
            $id,
            $language,
            empty($arguments['trid']) ? null : (int) $arguments['trid'],
            $source === '' ? null : $source
        );
    }

    public function originalId(int $id, string $type): int
    {
        return $this->elementType($type) === ElementType::Term ? $this->elements->originalTerm($id) : $this->elements->originalPost($id);
    }

    public function isPostTypeTranslated(string $postType): bool
    {
        return $this->policy->isPostTypeTranslatable($postType);
    }

    public function isPostTypeFallback(string $postType): bool
    {
        return $this->policy->postTypeMode($postType) === TranslationMode::Fallback;
    }

    public function isTaxonomyTranslated(string $taxonomy): bool
    {
        return $this->policy->isTaxonomyTranslatable($taxonomy);
    }

    public function translateString(string $original, string $domain, string $name, ?string $language = null): string
    {
        $language = $language === '' ? null : $language;

        return $this->translator->byName($domain, $name, $language) ?? $original;
    }

    /**
     * Texts are only collected in the admin panel, so page views never write to the database.
     */
    public function registerString(string $domain, string $name, string $value, ?string $language = null): int
    {
        if (!is_admin() || $value === '' || $name === '') {
            return 0;
        }

        return $this->strings->register($domain, $name, $value, $language !== null && $this->languages->has($language) ? $language : null);
    }

    public function stringId(string $domain, string $name): ?int
    {
        return $this->strings->find($domain, $name)?->id;
    }

    public function saveStringTranslation(int $stringId, string $language, string $value): void
    {
        if ($this->languages->has($language)) {
            $this->strings->saveTranslation($stringId, $language, $value);
        }
    }

    public function setting(string $key, mixed $default = false): mixed
    {
        return match ($key) {
            'default_language' => $this->context->default(),
            'active_languages' => $this->languages->codes(),
            'custom_posts_sync_option' => $this->modeNumbers('post_types'),
            'taxonomies_sync_option' => $this->modeNumbers('taxonomies'),
            'language_negotiation_type' => '1',
            'auto_adjust_ids' => '1',
            'urls' => ['directory_for_default_language' => (int) $this->settings->enabled('default_in_directory')],
            'setup_complete' => 1,
            default => $default,
        };
    }

    public function elementType(string $type): ElementType
    {
        return match (true) {
            str_starts_with($type, 'tax_'), taxonomy_exists($type) && !post_type_exists($type) => ElementType::Term,
            $type === 'comment' => ElementType::Comment,
            default => ElementType::Post,
        };
    }

    private function subtype(string $type): string
    {
        return taxonomy_exists($type) || post_type_exists($type) ? $type : (string) preg_replace('/^(?:tax|post)_/', '', $type);
    }

    /**
     * @return array<string, string>
     */
    private function modeNumbers(string $group): array
    {
        return array_map(static fn (mixed $mode): string => self::MODES[(string) $mode] ?? '0', (array) $this->settings->get($group));
    }
}
