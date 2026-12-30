<?php

declare(strict_types=1);

namespace DockLingua\Migration\Polylang\Steps;

use DockLingua\Migration\Polylang\PolylangData;
use DockLingua\Migration\SingleStep;
use DockLingua\Settings\FieldPolicy;
use DockLingua\Settings\FieldRule;
use DockLingua\Settings\Settings;
use DockLingua\Settings\TranslationMode;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Read once during the migration.

final class ContentSettingsStep extends SingleStep
{
    private const SYNC_OPTIONS = [
        'menu_order' => 'page_order',
        'post_parent' => 'page_parent',
        '_wp_page_template' => 'page_template',
        'ping_status' => 'ping_status',
        'comment_status' => 'comment_status',
        'sticky_posts' => 'sticky',
        'post_format' => 'post_format',
        'post_date' => 'post_date',
        'taxonomies' => 'taxonomies',
    ];

    private const NOT_CONTENT = [
        PolylangData::LANGUAGE_TAXONOMY,
        PolylangData::TERM_LANGUAGE_TAXONOMY,
        PolylangData::POST_GROUPS,
        PolylangData::TERM_GROUPS,
    ];

    public function __construct(
        private readonly PolylangData $data,
        private readonly Settings $settings,
        private readonly FieldPolicy $fields,
    ) {
    }

    public function id(): string
    {
        return 'content_settings';
    }

    public function label(): string
    {
        return __('Translation settings', 'docklingua');
    }

    public function description(): string
    {
        return __('Which post types and taxonomies are translated, and what is kept in sync between translations.', 'docklingua');
    }

    public function total(): int
    {
        return count($this->postTypes()) + count($this->taxonomies());
    }

    protected function import(): void
    {
        $synced = array_map('strval', (array) $this->data->setting('sync', []));
        $sync = array_fill_keys(['password', 'private_status', 'deletion'], false);

        foreach (self::SYNC_OPTIONS as $source => $target) {
            $sync[$target] = in_array($source, $synced, true);
        }

        $this->settings->update([
            'post_types' => array_fill_keys($this->postTypes(), TranslationMode::Translate->value),
            'taxonomies' => array_fill_keys($this->taxonomies(), TranslationMode::Translate->value),
            'sync' => $sync,
            'translate_slugs' => false,
        ]);

        $this->fields->change(FieldPolicy::POST_FIELDS_OPTION, $this->fieldRules($synced));
    }

    /**
     * @return list<string>
     */
    private function postTypes(): array
    {
        return array_values(array_diff($this->data->translatedPostTypes(), ['shop_order', 'shop_order_placehold', 'shop_order_refund']));
    }

    /**
     * @return list<string>
     */
    private function taxonomies(): array
    {
        return array_values(array_diff($this->data->translatedTaxonomies(), self::NOT_CONTENT));
    }

    /**
     * Polylang copies all public custom fields, or none of them.
     *
     * @param list<string> $synced
     * @return array<string, FieldRule>
     */
    private function fieldRules(array $synced): array
    {
        global $wpdb;

        $rules = in_array('_thumbnail_id', $synced, true) ? ['_thumbnail_id' => FieldRule::Copy] : [];

        if (!in_array('post_meta', $synced, true) || $this->postTypes() === []) {
            return $rules;
        }

        $types = $this->postTypes();
        $keys = $wpdb->get_col($wpdb->prepare( // phpcs:ignore WordPress.DB -- One placeholder per post type.
            'SELECT DISTINCT meta.meta_key FROM %i AS meta INNER JOIN %i AS posts ON posts.ID = meta.post_id WHERE posts.post_type IN (' . implode(',', array_fill(0, count($types), '%s')) . ') AND meta.meta_key NOT LIKE %s',
            ...[$wpdb->postmeta, $wpdb->posts, ...$types, $wpdb->esc_like('_') . '%']
        ));

        foreach ($keys as $key) {
            $rules[(string) $key] = FieldRule::Copy;
        }

        return $rules;
    }
}
