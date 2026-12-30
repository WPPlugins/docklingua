<?php

declare(strict_types=1);

namespace DockLingua\Migration\Polylang\Steps;

use DockLingua\Language\LanguageRepository;
use DockLingua\Migration\Polylang\PolylangData;
use DockLingua\Migration\SingleStep;
use DockLingua\Settings\Settings;

defined('ABSPATH') || exit;

final class LanguagesStep extends SingleStep
{
    public function __construct(
        private readonly PolylangData $data,
        private readonly Settings $settings,
        private readonly LanguageRepository $languages,
    ) {
    }

    public function id(): string
    {
        return 'languages';
    }

    public function label(): string
    {
        return __('Languages', 'docklingua');
    }

    public function description(): string
    {
        return __('Languages with their order, names and locales, the default language and the URL format.', 'docklingua');
    }

    public function total(): int
    {
        return count($this->data->languages());
    }

    protected function import(): void
    {
        $languages = [];
        $names = array_column($this->data->languages(), 'name', 'slug');

        foreach ($this->data->languages() as $language) {
            $known = $this->known($language['slug'], $language['locale']);
            $languages[$language['slug']] = [
                'locale' => $language['locale'],
                'native_name' => $language['name'],
                'english_name' => (string) ($known['english_name'] ?? $language['name']),
                'hreflang' => $this->hreflang($language['locale']),
                'country' => preg_match('/^[a-z]{2}$/', $language['flag']) === 1 ? strtoupper($language['flag']) : (string) ($known['country'] ?? ''),
                'rtl' => $language['rtl'],
                'names' => array_fill_keys(array_keys($names), $language['name']),
                'hidden' => !$language['active'],
            ];
        }

        $this->settings->update([
            'languages' => $languages,
            'default_language' => $this->data->defaultLanguage(),
            'default_in_directory' => !$this->data->setting('hide_default', true),
            'hreflang' => true,
            'hreflang_alone' => false,
            'hreflang_x_default' => $this->data->setting('hide_default', true) ? 'none' : 'front_page',
            'hide_empty_archives' => true,
            'hide_missing_languages' => false,
            'legacy_api' => true,
            'polylang_api' => true,
            'follow_content_language' => true,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function known(string $code, string $locale): array
    {
        $catalogue = $this->languages->catalogue();

        foreach ($catalogue as $language) {
            if ($language['locale'] === $locale) {
                return $language;
            }
        }

        return $catalogue[$code] ?? [];
    }

    /**
     * Polylang uses the language part of the locale, unless another language shares it.
     */
    private function hreflang(string $locale): string
    {
        $tag = implode('-', array_slice(explode('_', $locale), 0, 2));
        $prefix = strtok($tag, '-');
        $sharing = array_filter($this->data->languages(), static fn (array $language): bool => strtok($language['locale'], '_') === $prefix);

        return count($sharing) > 1 ? $tag : (string) $prefix;
    }
}
