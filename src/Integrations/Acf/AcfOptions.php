<?php

declare(strict_types=1);

namespace DockLingua\Integrations\Acf;

use DockLingua\Language\LanguageContext;
use DockLingua\Language\LanguageRepository;
use DockLingua\Settings\Settings;
use DockLingua\Support\Module;

defined('ABSPATH') || exit;

/**
 * Values of ACF option pages kept per locale, e.g. "options_en_GB_phone", as sites translated with Polylang store them.
 * An empty value in a language falls back to the value shared by all languages.
 */
final class AcfOptions implements Module
{
    private const SHARED_OPTIONS = 'options';

    private bool $shared = false;

    public function __construct(
        private readonly LanguageContext $context,
        private readonly LanguageRepository $languages,
        private readonly Settings $settings,
    ) {
    }

    public function register(): void
    {
        if (!$this->settings->enabled('acf_options_by_locale')) {
            return;
        }

        add_filter('acf/settings/current_language', $this->currentLocale(...));
        add_filter('acf/validate_post_id', $this->localizePageId(...), 10, 2);
        add_filter('acf/load_value', $this->fallBackToShared(...), 10, 3);
        add_filter('acf/load_reference', $this->sharedReference(...), 10, 3);
    }

    public function currentLocale(mixed $locale): mixed
    {
        if ($this->shared || $this->context->isAll()) {
            return $locale;
        }

        return $this->languages->get($this->context->currentOrDefault())?->locale ?? $locale;
    }

    /**
     * ACF adds the locale to "options" by itself; option pages with an id of their own need it added.
     */
    public function localizePageId(mixed $postId, mixed $originalId): mixed
    {
        if (!is_string($postId) || !is_string($originalId) || $originalId === self::SHARED_OPTIONS || !$this->isOptionPage($originalId) || $this->localeOf($postId) !== null) {
            return $postId;
        }

        $locale = acf_get_setting('current_language');

        return is_string($locale) && $locale !== '' && $locale !== acf_get_setting('default_language') ? "{$postId}_{$locale}" : $postId;
    }

    public function fallBackToShared(mixed $value, mixed $postId, mixed $field): mixed
    {
        if ($this->shared || !is_string($postId) || !is_array($field) || !$this->isEmpty($value, $field) || !(acf_is_ajax() || !is_admin())) {
            return $value;
        }

        $shared = $this->withoutLocale($postId);

        if ($shared === $postId || !$this->isOptionPage($shared)) {
            return $value;
        }

        $this->shared = true;

        try {
            return acf_get_value($shared, $field);
        } finally {
            $this->shared = false;
        }
    }

    public function sharedReference(mixed $reference, mixed $fieldName, mixed $postId): mixed
    {
        if (!empty($reference) || !is_string($postId) || !is_string($fieldName)) {
            return $reference;
        }

        $shared = $this->withoutLocale($postId);

        return $shared === $postId ? $reference : acf_get_reference($fieldName, $shared);
    }

    private function isOptionPage(string $postId): bool
    {
        if ($postId === self::SHARED_OPTIONS || $postId === 'option') {
            return true;
        }

        $pages = function_exists('acf_get_options_pages') ? (array) acf_get_options_pages() : [];

        return in_array($postId, array_column($pages, 'post_id'), true);
    }

    private function withoutLocale(string $postId): string
    {
        $locale = $this->localeOf($postId);

        return $locale === null ? $postId : substr($postId, 0, -strlen($locale) - 1);
    }

    private function localeOf(string $postId): ?string
    {
        foreach ($this->languages->all() as $language) {
            if (str_ends_with($postId, '_' . $language->locale)) {
                return $language->locale;
            }
        }

        return null;
    }

    /**
     * A repeater without rows of its own has no value to show, whatever ACF returns for it.
     *
     * @param array<string, mixed> $field
     */
    private function isEmpty(mixed $value, array $field): bool
    {
        if ($value === null) {
            return true;
        }

        if (is_array($value)) {
            return array_filter($value, static fn (mixed $item): bool => $item !== '') === [];
        }

        return ($field['type'] ?? '') === 'repeater' || $value === '';
    }
}
