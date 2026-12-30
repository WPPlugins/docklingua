<?php

declare(strict_types=1);

namespace DockLingua\Admin\Screens;

use DockLingua\Admin\Pagination;
use DockLingua\Admin\SettingsPage;
use DockLingua\Language\Language;
use DockLingua\Language\LanguageRepository;
use DockLingua\OperatingMode;
use DockLingua\Strings\StringRepository;
use DockLingua\Strings\StringScanner;
use DockLingua\Strings\StringStatus;

defined('ABSPATH') || exit;

/**
 * Translates texts of the theme, plugins, forms and settings.
 */
final class StringsScreen implements Screen
{
    private const PER_PAGE = 25;

    public function __construct(
        private readonly StringRepository $strings,
        private readonly StringScanner $scanner,
        private readonly LanguageRepository $languages,
        private readonly OperatingMode $mode,
    ) {
    }

    public function id(): string
    {
        return 'strings';
    }

    public function label(): string
    {
        return __('Texts', 'docklingua');
    }

    public function isAvailable(): bool
    {
        return $this->mode->isActive();
    }

    public function render(): void
    {
        $language = $this->languages->get($this->query('language')) ?? $this->firstTarget();

        if ($language === null) {
            return;
        }

        $result = $this->strings->search($language->code, $this->query('s'), $this->query('domain'), $this->query('status'), Pagination::current(), self::PER_PAGE);

        echo '<section class="docklingua-card">';
        printf('<h2>%s</h2><p>%s</p>', esc_html__('Texts outside posts and pages', 'docklingua'), esc_html__('Buttons, form labels, emails, settings and everything else that comes from the theme and plugins.', 'docklingua'));
        $this->renderFilters($language);
        /* translators: %s: number of texts. */
        printf('<p class="docklingua-hint">%s</p>', esc_html(sprintf(_n('%s text', '%s texts', $result['total'], 'docklingua'), number_format_i18n($result['total']))));
        $this->renderTable($result['items'], $language);
        Pagination::render($result['total'], self::PER_PAGE, __('Pages of texts', 'docklingua'));
        echo '</section>';
        $this->renderScanner();
    }

    private function renderFilters(Language $current): void
    {
        $languages = array_map(static fn (Language $language): string => $language->nativeName, $this->languages->all());
        $domains = $this->strings->domains();
        $statuses = [
            '' => __('All', 'docklingua'),
            'missing' => __('Without a translation', 'docklingua'),
            StringStatus::Outdated->value => __('Original has changed', 'docklingua'),
            StringStatus::Pending->value => __('Not finished', 'docklingua'),
            StringStatus::Complete->value => __('Translated here', 'docklingua'),
            StringStatus::File->value => __('Translated in a language file', 'docklingua'),
        ];

        printf('<form method="get" class="docklingua-filters"><input type="hidden" name="page" value="%s"><input type="hidden" name="tab" value="%s">', esc_attr(SettingsPage::SLUG), esc_attr($this->id()));
        printf('<p class="docklingua-field"><label for="docklingua-s">%s</label><input type="search" id="docklingua-s" name="s" value="%s"></p>', esc_html__('Text', 'docklingua'), esc_attr($this->query('s')));
        $this->renderSelect('language', __('Translate into', 'docklingua'), $languages, $current->code);
        $this->renderSelect('status', __('Status', 'docklingua'), $statuses, $this->query('status'));
        $this->renderSelect('domain', __('Source', 'docklingua'), ['' => __('All', 'docklingua')] + array_combine(array_keys($domains), array_map(static fn (string $domain, int $count): string => "{$domain} ({$count})", array_map('strval', array_keys($domains)), $domains)), $this->query('domain'));
        printf('<button class="docklingua-button is-secondary">%s</button></form>', esc_html__('Filter', 'docklingua'));
    }

    /**
     * @param array<string, string> $options
     */
    private function renderSelect(string $name, string $label, array $options, string $current): void
    {
        printf('<p class="docklingua-field"><label for="docklingua-%1$s">%2$s</label><select id="docklingua-%1$s" name="%1$s">', esc_attr($name), esc_html($label));

        foreach ($options as $value => $text) {
            printf('<option value="%s"%s>%s</option>', esc_attr((string) $value), selected($current, (string) $value, false), esc_html($text));
        }

        echo '</select></p>';
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    private function renderTable(array $items, Language $language): void
    {
        if ($items === []) {
            printf('<p>%s</p>', esc_html__('No texts match these filters.', 'docklingua'));

            return;
        }

        printf(
            '<table class="docklingua-table docklingua-stack docklingua-strings" data-language="%s"><thead><tr><th scope="col">%s</th><th scope="col">%s</th></tr></thead><tbody>',
            esc_attr($language->code),
            esc_html__('Original', 'docklingua'),
            /* translators: %s: name of a language. */
            esc_html(sprintf(__('Translation: %s', 'docklingua'), $language->nativeName))
        );

        foreach ($items as $item) {
            printf(
                '<tr data-string="%1$d"><th scope="row" id="docklingua-string-%1$d"><div>%2$s</div><span>%3$s</span></th><td><textarea rows="2" lang="%4$s" aria-labelledby="docklingua-string-%1$d">%5$s</textarea><div class="docklingua-actions"><button type="button" class="docklingua-button is-secondary" data-docklingua="save-string">%6$s</button><span class="docklingua-hint" role="status">%7$s</span></div></td></tr>',
                absint($item['id']),
                esc_html((string) $item['value']),
                esc_html(trim($item['domain'] . ($item['context'] === '' ? '' : ' · ' . $item['context']))),
                esc_attr($language->hreflang),
                esc_textarea((string) $item['translation']),
                esc_html__('Save', 'docklingua'),
                $item['status'] === StringStatus::Outdated->value ? esc_html__('The original has changed', 'docklingua') : ''
            );
        }

        echo '</tbody></table>';
    }

    private function renderScanner(): void
    {
        printf(
            '<section class="docklingua-card"><h2>%s</h2><p>%s</p><div class="docklingua-filters"><p class="docklingua-field"><label for="docklingua-target">%s</label><select id="docklingua-target">',
            esc_html__('Find new texts', 'docklingua'),
            esc_html__('After a change in the theme or a plugin, look for texts in its code to translate them here.', 'docklingua'),
            esc_html__('Where to look', 'docklingua')
        );

        foreach ($this->scanner->targets() as $id => $target) {
            printf('<option value="%s">%s</option>', esc_attr($id), esc_html($target['label']));
        }

        printf('</select></p><button type="button" class="docklingua-button is-secondary" data-docklingua="scan">%s</button></div><p class="docklingua-hint" role="status" data-docklingua="scan-result"></p></section>', esc_html__('Find texts', 'docklingua'));
    }

    private function firstTarget(): ?Language
    {
        foreach ($this->languages->all() as $language) {
            if ($language->code !== $this->languages->default()) {
                return $language;
            }
        }

        return $this->languages->get($this->languages->default());
    }

    private function query(string $name): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filters the list.
        return isset($_GET[$name]) && is_string($_GET[$name]) ? sanitize_text_field(wp_unslash($_GET[$name])) : '';
    }
}
