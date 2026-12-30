<?php

declare(strict_types=1);

namespace DockLingua\Admin\Screens;

use DockLingua\Admin\SettingsPage;
use DockLingua\Database\Schema;
use DockLingua\Language\Language;
use DockLingua\Language\LanguageRepository;
use DockLingua\OperatingMode;
use DockLingua\Settings\Settings;
use DockLingua\Settings\TranslationMode;

defined('ABSPATH') || exit;

/**
 * Languages of the site and the way they appear in addresses.
 */
final class LanguagesScreen implements SavableScreen
{
    public function __construct(
        private readonly LanguageRepository $languages,
        private readonly Settings $settings,
        private readonly OperatingMode $mode,
        private readonly Schema $schema,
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

    public function isAvailable(): bool
    {
        return $this->mode->current() !== OperatingMode::STANDBY;
    }

    public function render(): void
    {
        printf('<form method="post" action="%s">', esc_url(admin_url('admin-post.php')));
        SettingsPage::formFields($this->id());
        $this->settings->isConfigured() ? $this->renderLanguages() : $this->renderSetup();
        submit_button(__('Save languages', 'docklingua'), 'docklingua-button');
        echo '</form>';
    }

    public function fields(): array
    {
        return ['default_language', 'new_language', 'remove', 'hidden', ...array_keys($this->options())];
    }

    public function save(array $input): string
    {
        $catalogue = $this->languages->catalogue();
        $languages = array_map(static fn (Language $language): array => $language->toArray(), $this->languages->all());
        $default = sanitize_key($input['default_language'] ?? '');
        $isFirstSetup = !$this->settings->isConfigured();

        foreach (array_filter([$isFirstSetup ? $default : '', sanitize_key($input['new_language'] ?? '')]) as $code) {
            if (isset($catalogue[$code])) {
                $languages[$code] ??= $catalogue[$code];
                $this->downloadTranslations((string) $catalogue[$code]['locale']);
            }
        }

        $removed = array_diff(array_map('sanitize_key', (array) ($input['remove'] ?? [])), [$default]);
        $languages = array_diff_key($languages, array_flip($removed));
        $hidden = array_diff(array_map('sanitize_key', (array) ($input['hidden'] ?? [])), [$default]);

        if (!isset($languages[$default])) {
            $default = (string) (array_key_first($languages) ?? '');
        }

        $changes = ['languages' => $languages, 'default_language' => $default];

        if ($isFirstSetup) {
            $this->schema->install();
            $changes += $this->defaultContentModes();
        } else {
            foreach (array_keys($languages) as $code) {
                $changes['languages'][$code]['hidden'] = in_array((string) $code, $hidden, true);
            }

            foreach (array_keys($this->options()) as $option) {
                $changes[$option] = !empty($input[$option]);
            }
        }

        $this->settings->update($changes);
        delete_option('rewrite_rules');

        return __('The languages were saved.', 'docklingua');
    }

    private function renderSetup(): void
    {
        echo '<section class="docklingua-card">';
        printf('<h2>%s</h2><p>%s</p>', esc_html__('Choose your languages', 'docklingua'), esc_html__('Existing content will be treated as written in the main language. You can add more languages later.', 'docklingua'));
        $this->renderCatalogue('default_language', __('Main language', 'docklingua'), get_locale());
        $this->renderCatalogue('new_language', __('First language to translate into', 'docklingua'));
        echo '</section>';
    }

    private function renderLanguages(): void
    {
        printf(
            '<section class="docklingua-card"><h2>%s</h2><table class="docklingua-table"><thead><tr><th scope="col">%s</th><th scope="col">%s</th><th scope="col">%s</th><th scope="col">%s</th><th scope="col">%s</th></tr></thead><tbody>',
            esc_html__('Languages of this site', 'docklingua'),
            esc_html__('Language', 'docklingua'),
            esc_html__('Address', 'docklingua'),
            esc_html__('Main language', 'docklingua'),
            esc_html__('Hidden', 'docklingua'),
            esc_html__('Remove', 'docklingua')
        );

        foreach ($this->languages->all() as $language) {
            $isDefault = $language->code === $this->languages->default();
            $directory = $isDefault && !$this->settings->enabled('default_in_directory') ? '/' : "/{$language->code}/";

            printf(
                '<tr><th scope="row">%1$s<span>%2$s</span></th><td><code>%3$s</code></td><td><label><input type="radio" name="default_language" value="%4$s"%5$s> <span class="screen-reader-text">%6$s</span></label></td><td><label><input type="checkbox" name="hidden[]" value="%4$s"%7$s%9$s> <span class="screen-reader-text">%10$s</span></label></td><td><label><input type="checkbox" name="remove[]" value="%4$s"%7$s> <span class="screen-reader-text">%8$s</span></label></td></tr>',
                esc_html($language->nativeName),
                esc_html($language->locale),
                esc_html($directory),
                esc_attr($language->code),
                checked($isDefault, true, false),
                /* translators: %s: name of a language. */
                esc_html(sprintf(__('Make %s the main language', 'docklingua'), $language->nativeName)),
                disabled($isDefault, true, false),
                /* translators: %s: name of a language. */
                esc_html(sprintf(__('Remove %s', 'docklingua'), $language->nativeName)),
                checked($language->hidden, true, false),
                /* translators: %s: name of a language. */
                esc_html(sprintf(__('Hide %s from visitors', 'docklingua'), $language->nativeName))
            );
        }

        printf('</tbody></table><p class="docklingua-hint">%s</p>', esc_html__('Only people who work on the content see a hidden language. Content in a removed language stays in the database, but visitors no longer see it.', 'docklingua'));
        $this->renderCatalogue('new_language', __('Add a language', 'docklingua'));
        printf('</section><section class="docklingua-card"><h2>%s</h2>', esc_html__('Addresses and behaviour', 'docklingua'));

        foreach ($this->options() as $option => [$label, $description]) {
            printf(
                '<div class="docklingua-option"><input type="checkbox" id="docklingua-%1$s" name="%1$s" value="1"%2$s aria-describedby="docklingua-%1$s-hint"><div><label for="docklingua-%1$s">%3$s</label><p class="docklingua-hint" id="docklingua-%1$s-hint">%4$s</p></div></div>',
                esc_attr($option),
                checked($this->settings->enabled($option), true, false),
                esc_html($label),
                esc_html($description)
            );
        }

        echo '</section>';
    }

    private function renderCatalogue(string $name, string $label, string $selectedLocale = ''): void
    {
        printf('<p class="docklingua-field"><label for="docklingua-%1$s">%2$s</label><select id="docklingua-%1$s" name="%1$s"><option value="">%3$s</option>', esc_attr($name), esc_html($label), esc_html__('Choose…', 'docklingua'));

        foreach ($this->languages->catalogue() as $code => $language) {
            if (!$this->languages->has((string) $code)) {
                printf('<option value="%s"%s>%s (%s)</option>', esc_attr((string) $code), selected($selectedLocale, $language['locale'], false), esc_html($language['native_name']), esc_html($language['english_name']));
            }
        }

        echo '</select></p>';
    }

    /**
     * @return array<string, array{string, string}>
     */
    private function options(): array
    {
        $options = [
            'default_in_directory' => [__('Show the main language in addresses', 'docklingua'), __('Changing this changes the address of every page in the main language.', 'docklingua')],
            'translate_slugs' => [__('Use translated parts of addresses', 'docklingua'), __('For example /events/ instead of /wydarzenia/. You set them for each content type.', 'docklingua')],
            'hreflang' => [__('Tell search engines about translations', 'docklingua'), __('Adds hreflang links to every page that has a translation.', 'docklingua')],
            'hide_empty_archives' => [__('Skip empty archives in other languages', 'docklingua'), __('Category, tag and archive pages link only to the languages in which they list something.', 'docklingua')],
            'hide_missing_languages' => [__('Hide languages without a translation in the switcher', 'docklingua'), __('When off, such languages lead to the home page.', 'docklingua')],
            'follow_content_language' => [__('Keep content in its own language', 'docklingua'), __('Links to a page, and visits to its address in another language, lead to the page in its own language. When off, they lead to its translation in the language being viewed.', 'docklingua')],
            'browser_language_cookie' => [__('Remember the language of the visitor', 'docklingua'), __('A cookie tells background requests of the page which language to use. Pages themselves do not depend on it.', 'docklingua')],
            'legacy_api' => [__('Support code written for WPML', 'docklingua'), __('Themes and plugins that call WPML functions keep working. Switch it off only when nothing uses them.', 'docklingua')],
            'polylang_api' => [__('Support code written for Polylang', 'docklingua'), __('Themes and plugins that call Polylang functions keep working. WPML functions then behave as Polylang offered them.', 'docklingua')],
            'acf_options_by_locale' => [__('Separate ACF option pages for each language', 'docklingua'), __('Each language keeps its own values of option pages, and an empty value shows the value shared by all languages.', 'docklingua')],
            'delete_data' => [__('Delete the data together with the plugin', 'docklingua'), __('When off, languages, links between translations and translated texts survive deleting DockLingua. Posts and pages are never deleted.', 'docklingua')],
        ];

        return class_exists('ACF') ? $options : array_diff_key($options, ['acf_options_by_locale' => true]);
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function defaultContentModes(): array
    {
        $postTypes = array_diff(get_post_types(['public' => true]), ['attachment']);
        $taxonomies = array_diff(get_taxonomies(['public' => true]), ['post_format']);

        return [
            'post_types' => array_fill_keys(array_values($postTypes), TranslationMode::Translate->value),
            'taxonomies' => array_fill_keys(array_values($taxonomies), TranslationMode::Translate->value),
        ];
    }

    /**
     * admin-post.php does not load translation-install.php, so it is loaded here, as wp-admin/options.php does.
     */
    private function downloadTranslations(string $locale): void
    {
        if ($locale === 'en_US' || !current_user_can('install_languages')) {
            return;
        }

        if (!function_exists('wp_download_language_pack')) {
            require_once ABSPATH . 'wp-admin/includes/translation-install.php';
        }

        if (wp_can_install_language_pack()) {
            wp_download_language_pack($locale);
        }
    }
}
