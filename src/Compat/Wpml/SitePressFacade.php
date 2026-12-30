<?php

declare(strict_types=1);

namespace DockLingua\Compat\Wpml;

defined('ABSPATH') || exit;

// phpcs:disable PSR1.Methods.CamelCapsMethodName -- Method names are dictated by the API this class imitates.

/**
 * Stands in for the global $sitepress object that plugins and themes call directly.
 */
final class SitePressFacade
{
    public function __construct(private readonly Api $api)
    {
    }

    /**
     * Keeps rarely used calls harmless instead of fatal.
     *
     * @param array<mixed> $arguments
     */
    public function __call(string $name, array $arguments): mixed
    {
        return apply_filters('docklingua_sitepress_call', null, $name, $arguments);
    }

    public function get_current_language(): string
    {
        return $this->api->currentLanguage();
    }

    public function get_default_language(): string
    {
        return $this->api->defaultLanguage();
    }

    public function switch_lang(?string $code = null, mixed $cookie = false): void
    {
        $this->api->switchLanguage($code);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function get_active_languages(mixed $refresh = false): array
    {
        return $this->api->languageList();
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function get_ls_languages(mixed $arguments = []): array
    {
        return $this->api->activeLanguages(is_array($arguments) ? $arguments : []);
    }

    /**
     * @return array<string, mixed>|false
     */
    public function get_language_details(string $code): array|false
    {
        return $this->api->languageList()[$code] ?? false;
    }

    public function get_display_language_name(string $code, ?string $displayCode = null): ?string
    {
        return $this->api->languageList()[$code]['display_name'] ?? null;
    }

    public function get_locale(string $code): ?string
    {
        return $this->api->languageList()[$code]['default_locale'] ?? null;
    }

    public function get_flag_url(string $code): string
    {
        return $this->api->flagUrl($code);
    }

    public function get_setting(string $key, mixed $default = false): mixed
    {
        return $this->api->setting($key, $default);
    }

    /**
     * Settings belong to DockLingua; other plugins cannot change them through this API.
     */
    public function set_setting(string $key, mixed $value, mixed $save = false): void
    {
    }

    public function get_language_for_element(mixed $id, string $type = 'post_post'): ?string
    {
        return $this->api->elementLanguage((int) $id, $type);
    }

    public function get_element_trid(mixed $id, string $type = 'post_post'): ?int
    {
        return $this->api->record((int) $id, $type)?->groupId;
    }

    /**
     * @return array<string, object>
     */
    public function get_element_translations(mixed $trid, mixed $type = '', mixed $skipEmpty = false, mixed $all = false): array
    {
        return (int) $trid > 0 ? $this->api->elementTranslations((int) $trid) : [];
    }

    public function get_original_element_id(mixed $id, string $type = 'post_post'): int
    {
        return $this->api->originalId((int) $id, $type);
    }

    public function get_object_id(mixed $id, string $type = 'post', bool $returnOriginal = false, ?string $language = null): mixed
    {
        return $this->api->objectId($id, $type, $returnOriginal, $language);
    }

    public function set_element_language_details(mixed $id, string $type, mixed $trid, string $language, ?string $source = null): void
    {
        $this->api->saveElement([
            'element_id' => $id,
            'element_type' => $type,
            'trid' => $trid,
            'language_code' => $language,
            'source_language_code' => $source,
        ]);
    }

    public function is_translated_post_type(string $postType): bool
    {
        return $this->api->isPostTypeTranslated($postType);
    }

    public function is_display_as_translated_post_type(string $postType): bool
    {
        return $this->api->isPostTypeFallback($postType);
    }

    public function is_translated_taxonomy(string $taxonomy): bool
    {
        return $this->api->isTaxonomyTranslated($taxonomy);
    }

    /**
     * @return array<string, object>
     */
    public function get_translatable_documents(mixed $includeUntranslated = false): array
    {
        return array_filter(get_post_types([], 'objects'), fn (object $type): bool => $this->api->isPostTypeTranslated($type->name));
    }

    /**
     * @return list<string>
     */
    public function get_translatable_taxonomies(mixed $includeUntranslated = false, mixed $postType = 'post'): array
    {
        return array_values(array_filter(get_object_taxonomies((string) $postType), $this->api->isTaxonomyTranslated(...)));
    }

    public function convert_url(string $url, ?string $language = null): string
    {
        return $this->api->convertUrl($url, $language);
    }

    public function language_url(?string $language = null): string
    {
        return $this->api->homeUrl($language);
    }

    public function is_rtl(?string $language = null): bool
    {
        return is_rtl();
    }

    public function get_wp_api(): object
    {
        return $this;
    }
}
