<?php

declare(strict_types=1);

namespace DockLingua\Admin\Screens;

use DockLingua\Admin\Pagination;
use DockLingua\Admin\SettingsPage;
use DockLingua\OperatingMode;
use DockLingua\Settings\FieldPolicy;
use DockLingua\Settings\FieldRule;

defined('ABSPATH') || exit;

/**
 * Decides what happens with each custom field in translations.
 */
final class FieldsScreen implements SavableScreen
{
    private const PER_PAGE = 50;

    public function __construct(
        private readonly FieldPolicy $policy,
        private readonly OperatingMode $mode,
    ) {
    }

    public function id(): string
    {
        return 'fields';
    }

    public function label(): string
    {
        return __('Custom fields', 'docklingua');
    }

    public function isAvailable(): bool
    {
        return $this->mode->isActive();
    }

    public function render(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filters the list.
        $phrase = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        ['keys' => $keys, 'total' => $total] = $this->find($phrase);

        echo '<section class="docklingua-card">';
        printf('<h2>%s</h2><p>%s</p>', esc_html__('Custom fields of posts, pages and products', 'docklingua'), esc_html__('Prices, dates and images are usually copied, texts are translated. Rules of themes and plugins that ship them are already applied.', 'docklingua'));
        printf(
            '<form method="get" class="docklingua-filters"><input type="hidden" name="page" value="%s"><input type="hidden" name="tab" value="%s"><p class="docklingua-field"><label for="docklingua-search">%s</label><input type="search" id="docklingua-search" name="s" value="%s"></p><button class="docklingua-button is-secondary">%s</button></form>',
            esc_attr(SettingsPage::SLUG),
            esc_attr($this->id()),
            esc_html__('Field name', 'docklingua'),
            esc_attr($phrase),
            esc_html__('Search', 'docklingua')
        );

        if ($keys === []) {
            printf('<p>%s</p></section>', esc_html__('No fields found.', 'docklingua'));

            return;
        }

        printf('<form method="post" action="%s">', esc_url(admin_url('admin-post.php')));
        SettingsPage::formFields($this->id());
        printf('<table class="docklingua-table docklingua-stack"><thead><tr><th scope="col">%s</th><th scope="col">%s</th></tr></thead><tbody>', esc_html__('Field', 'docklingua'), esc_html__('In translations', 'docklingua'));
        array_walk($keys, $this->renderField(...));
        echo '</tbody></table>';
        Pagination::render($total, self::PER_PAGE, __('Pages of custom fields', 'docklingua'));
        submit_button(__('Save rules on this page', 'docklingua'), 'docklingua-button');
        echo '</form></section>';
    }

    public function fields(): array
    {
        return ['fields'];
    }

    public function save(array $input): string
    {
        $changes = [];

        foreach ((array) ($input['fields'] ?? []) as $row) {
            $key = is_array($row) ? sanitize_text_field($row['key'] ?? '') : '';
            $rule = FieldRule::tryFrom((string) ($row['rule'] ?? ''));

            if ($key !== '' && $rule !== null && $this->policy->postField($key) !== $rule) {
                $changes[$key] = $rule;
            }
        }

        $this->policy->change(FieldPolicy::POST_FIELDS_OPTION, $changes);

        /* translators: %d: number of changed rules. */
        return sprintf(_n('%d rule was changed.', '%d rules were changed.', count($changes), 'docklingua'), count($changes));
    }

    private function renderField(string $key, int $index): void
    {
        $current = $this->policy->postField($key);
        $labels = [
            FieldRule::Copy->value => __('Same as in the original', 'docklingua'),
            FieldRule::CopyOnce->value => __('Copy once, then edit separately', 'docklingua'),
            FieldRule::Translate->value => __('Translate', 'docklingua'),
            FieldRule::Ignore->value => __('Do not copy', 'docklingua'),
        ];

        printf(
            '<tr><th scope="row"><label for="docklingua-field-%1$d"><code>%2$s</code></label></th><td><input type="hidden" name="fields[%1$d][key]" value="%3$s"><select id="docklingua-field-%1$d" name="fields[%1$d][rule]">',
            absint($index),
            esc_html($key),
            esc_attr($key)
        );

        foreach ($labels as $value => $label) {
            printf('<option value="%s"%s>%s</option>', esc_attr($value), selected($current->value, $value, false), esc_html($label));
        }

        echo '</select></td></tr>';
    }

    /**
     * @return array{keys: list<string>, total: int}
     */
    private function find(string $phrase): array
    {
        global $wpdb;

        $like = '%' . $wpdb->esc_like($phrase) . '%';
        $hidden = $wpdb->esc_like('_edit_') . '%';
        $oembed = $wpdb->esc_like('_oembed_') . '%';

        // phpcs:disable WordPress.DB.DirectDatabaseQuery -- WordPress has no function that lists field names.
        return [
            'keys' => $wpdb->get_col($wpdb->prepare(
                'SELECT DISTINCT meta_key FROM %i WHERE meta_key LIKE %s AND meta_key NOT LIKE %s AND meta_key NOT LIKE %s ORDER BY meta_key LIMIT %d OFFSET %d',
                $wpdb->postmeta,
                $like,
                $hidden,
                $oembed,
                self::PER_PAGE,
                (Pagination::current() - 1) * self::PER_PAGE
            )),
            'total' => (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(DISTINCT meta_key) FROM %i WHERE meta_key LIKE %s AND meta_key NOT LIKE %s AND meta_key NOT LIKE %s',
                $wpdb->postmeta,
                $like,
                $hidden,
                $oembed
            )),
        ];
        // phpcs:enable WordPress.DB.DirectDatabaseQuery
    }
}
