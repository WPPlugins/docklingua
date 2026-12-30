<?php

declare(strict_types=1);

namespace DockLingua\Migration\Wpml\Steps;

use DockLingua\Language\LanguageRepository;
use DockLingua\Migration\SingleStep;
use DockLingua\Migration\Wpml\WpmlData;
use DockLingua\Settings\Settings;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Tables of another plugin, read once.

final class LanguagesStep extends SingleStep
{
    public function __construct(
        private readonly WpmlData $data,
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
        return __('Active languages with their order, names and locales, the default language and the URL format.', 'docklingua');
    }

    public function total(): int
    {
        return count($this->data->languageCodes());
    }

    protected function import(): void
    {
        $languages = [];

        foreach ($this->data->languageCodes() as $code) {
            $languages[$code] = $this->language($code);
        }

        $urls = (array) $this->data->setting('urls', []);
        $seo = (array) $this->data->setting('seo', []);

        $this->settings->update([
            'languages' => $languages,
            'default_language' => (string) $this->data->setting('default_language'),
            'default_in_directory' => !empty($urls['directory_for_default_language']),
            'hreflang' => !empty($seo['head_langs']),
            'hreflang_alone' => true,
            'hreflang_x_default' => 'every_page',
            'hide_empty_archives' => false,
            'hide_missing_languages' => (int) $this->data->setting('icl_lso_link_empty', 0) === 0,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function language(string $code): array
    {
        global $wpdb;

        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE code = %s', $this->data->table('languages'), $code));
        $names = $wpdb->get_results($wpdb->prepare('SELECT display_language_code, name FROM %i WHERE language_code = %s', $this->data->table('languages_translations'), $code));
        $names = array_intersect_key(array_column($names ?: [], 'name', 'display_language_code'), array_flip($this->data->languageCodes()));
        $known = $this->languages->catalogue()[$code] ?? [];

        return [
            'locale' => $this->data->locale($code) ?: (string) ($known['locale'] ?? $code),
            'native_name' => (string) ($names[$code] ?? $known['native_name'] ?? $row->english_name),
            'english_name' => (string) $row->english_name,
            'hreflang' => (string) ($row->tag ?: $code),
            'country' => (string) ($known['country'] ?? ''),
            'rtl' => (bool) ($known['rtl'] ?? false),
            'names' => $names,
            'hidden' => in_array($code, (array) $this->data->setting('hidden_languages', []), true),
        ];
    }
}
