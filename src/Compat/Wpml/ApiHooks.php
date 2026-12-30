<?php

declare(strict_types=1);

namespace DockLingua\Compat\Wpml;

use DockLingua\Language\LanguageContext;
use DockLingua\Language\LanguageRepository;
use DockLingua\Support\AllowedHtml;
use DockLingua\Support\Module;

defined('ABSPATH') || exit;

/**
 * Answers the public wpml_* filters and actions.
 */
final class ApiHooks implements Module
{
    public function __construct(
        private readonly Api $api,
        private readonly LegacySwitcher $switcher,
        private readonly LanguageContext $context,
        private readonly LanguageRepository $languages,
    ) {
    }

    public function register(): void
    {
        $this->registerLanguageFilters();
        $this->registerElementFilters();
        $this->registerStringHooks();

        add_shortcode('wpml_language_switcher', $this->switcher->render(...));
        add_shortcode('wpml_language_selector_widget', $this->switcher->render(...));
        add_shortcode('wpml_language_selector_footer', fn (): string => $this->switcher->render(['type' => 'footer']));

        foreach (['wpml_add_language_selector', 'icl_language_selector', 'wpml_language_switcher'] as $action) {
            add_action($action, fn (mixed $arguments = []) => $this->printSwitcher($arguments));
        }
    }

    private function registerLanguageFilters(): void
    {
        add_filter('wpml_current_language', fn (): string => $this->api->currentLanguage());
        add_filter('wpml_default_language', fn (): string => $this->api->defaultLanguage());
        add_filter('wpml_active_languages', fn (mixed $value = null, mixed $arguments = []): array => $this->api->activeLanguages(is_array($arguments) || is_string($arguments) ? $arguments : []), 10, 2);
        add_filter('wpml_home_url', fn (): string => $this->api->homeUrl());
        add_filter('wpml_permalink', fn (mixed $url, mixed $language = null): string => $this->api->convertUrl((string) $url, $language === null ? null : (string) $language), 10, 2);
        add_filter('wpml_setting', fn (mixed $default, mixed $key = ''): mixed => $this->api->setting((string) $key, $default), 10, 2);
        add_filter('wpml_is_rtl', static fn (): bool => is_rtl());
        add_filter('wpml_language_is_active', fn (mixed $value, mixed $code = ''): bool => $this->languages->has((string) $code), 10, 2);
        add_filter('wpml_translated_language_name', fn (mixed $value, mixed $code = '', mixed $in = null): mixed => $this->languages->get((string) $code)?->nameIn((string) ($in ?: $this->context->currentOrDefault())) ?? $value, 10, 3);
        add_filter('wpml_display_language_names', static fn (mixed $value, mixed $native = '', mixed $translated = ''): string => (string) ($native ?: $translated), 10, 3);
        add_action('wpml_switch_language', fn (mixed $code = null) => $this->api->switchLanguage($code === null ? null : (string) $code));
        add_action('wpml_add_language_form_field', $this->printLanguageField(...));
    }

    private function registerElementFilters(): void
    {
        add_filter('wpml_object_id', fn (mixed $id, mixed $type = 'post', mixed $returnOriginal = false, mixed $language = null): mixed => $this->api->objectId($id, (string) $type, (bool) $returnOriginal, $language === null ? null : (string) $language), 10, 4);
        add_filter('wpml_original_element_id', fn (mixed $value, mixed $id = 0, mixed $type = 'post_post'): int => $this->api->originalId((int) $id, (string) $type), 10, 3);
        add_filter('wpml_element_language_code', fn (mixed $value, mixed $arguments = []): ?string => $this->elementLanguage($value, $arguments), 10, 2);
        add_filter('wpml_element_language_details', fn (mixed $value, mixed $arguments = []): mixed => $this->elementDetails($arguments) ?? $value, 10, 2);
        add_filter('wpml_post_language_details', fn (mixed $value, mixed $postId = 0): mixed => $this->postDetails((int) ($postId ?: get_the_ID())) ?? $value, 10, 2);
        add_filter('wpml_element_trid', fn (mixed $value, mixed $id = 0, mixed $type = 'post_post'): mixed => $this->api->record((int) $id, (string) $type)?->groupId ?? $value, 10, 3);
        add_filter('wpml_get_element_translations', fn (mixed $value, mixed $trid = 0): array => (int) $trid > 0 ? $this->api->elementTranslations((int) $trid) : [], 10, 2);
        add_filter('wpml_element_has_translations', fn (mixed $value, mixed $id = 0, mixed $type = 'post_post'): bool => count($this->api->elementTranslations($this->api->record((int) $id, (string) $type)?->groupId ?? 0)) > 1, 10, 3);
        add_filter('wpml_is_translated_post_type', fn (mixed $value, mixed $postType = ''): bool => $this->api->isPostTypeTranslated((string) $postType), 10, 2);
        add_filter('wpml_is_display_as_translated_post_type', fn (mixed $value, mixed $postType = ''): bool => $this->api->isPostTypeFallback((string) $postType), 10, 2);
        add_filter('wpml_is_translated_taxonomy', fn (mixed $value, mixed $taxonomy = ''): bool => $this->api->isTaxonomyTranslated((string) $taxonomy), 10, 2);
        add_filter('wpml_element_type', static fn (mixed $type): string => (taxonomy_exists((string) $type) ? 'tax_' : 'post_') . $type);
        add_action('wpml_set_element_language_details', fn (mixed $arguments) => $this->api->saveElement((array) $arguments));
    }

    private function registerStringHooks(): void
    {
        add_filter('wpml_translate_single_string', fn (mixed $original, mixed $domain = '', mixed $name = '', mixed $language = null): mixed => is_string($original) ? $this->api->translateString($original, (string) $domain, (string) $name, $language === null ? null : (string) $language) : $original, 10, 4);
        add_action('wpml_register_single_string', fn (mixed $domain, mixed $name, mixed $value = '', mixed $allowEmpty = false, mixed $language = null): int => $this->api->registerString((string) $domain, (string) $name, is_scalar($value) ? (string) $value : '', $language === null ? null : (string) $language), 10, 5);
        add_action('wpml_add_string_translation', fn (mixed $stringId, mixed $language = '', mixed $value = '') => $this->api->saveStringTranslation((int) $stringId, (string) $language, (string) $value), 10, 3);
        add_filter('wpml_translate_string', fn (mixed $value, mixed $name = '', mixed $package = []): mixed => is_string($value) && is_array($package) ? $this->api->translateString($value, $this->packageDomain($package), (string) $name) : $value, 10, 3);
        add_action('wpml_register_string', fn (mixed $value, mixed $name = '', mixed $package = []): int => is_array($package) && is_scalar($value) ? $this->api->registerString($this->packageDomain($package), (string) $name, (string) $value) : 0, 10, 3);
    }

    /**
     * @param array<string, mixed> $package
     */
    private function packageDomain(array $package): string
    {
        return sanitize_title_with_dashes((string) ($package['kind_slug'] ?? $package['kind'] ?? '')) . '-' . ($package['name'] ?? '');
    }

    private function printSwitcher(mixed $arguments): void
    {
        echo wp_kses($this->switcher->render(is_array($arguments) ? $arguments : []), AllowedHtml::SWITCHER);
    }

    private function printLanguageField(): void
    {
        printf('<input type="hidden" name="lang" value="%s" />', esc_attr($this->api->currentLanguage()));
    }

    private function elementLanguage(mixed $value, mixed $arguments): ?string
    {
        $arguments = (array) $arguments;

        return $this->api->elementLanguage((int) ($arguments['element_id'] ?? 0), (string) ($arguments['element_type'] ?? 'post')) ?? (is_string($value) ? $value : null);
    }

    private function elementDetails(mixed $arguments): ?object
    {
        $arguments = (array) $arguments;
        $record = $this->api->record((int) ($arguments['element_id'] ?? 0), (string) ($arguments['element_type'] ?? 'post'));

        return $record === null ? null : (object) [
            'element_id' => (string) $record->elementId,
            'trid' => (string) $record->groupId,
            'language_code' => $record->language,
            'source_language_code' => $record->sourceLanguage,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function postDetails(int $postId): ?array
    {
        $language = $this->languages->get($this->api->elementLanguage($postId, 'post') ?? '');

        return $language === null ? null : [
            'language_code' => $language->code,
            'locale' => $language->locale,
            'text_direction' => $language->rtl,
            'display_name' => $language->nameIn($this->context->currentOrDefault()),
            'native_name' => $language->nativeName,
            'different_language' => $language->code !== $this->context->current(),
        ];
    }
}
