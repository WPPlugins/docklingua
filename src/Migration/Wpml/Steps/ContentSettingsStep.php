<?php

declare(strict_types=1);

namespace DockLingua\Migration\Wpml\Steps;

use DockLingua\Migration\SingleStep;
use DockLingua\Migration\Wpml\WpmlData;
use DockLingua\Settings\Settings;
use DockLingua\Settings\TranslationMode;

defined('ABSPATH') || exit;

final class ContentSettingsStep extends SingleStep
{
    private const MODES = [
        0 => TranslationMode::None,
        1 => TranslationMode::Translate,
        2 => TranslationMode::Fallback,
    ];

    private const SYNC_OPTIONS = [
        'sync_page_ordering' => 'page_order',
        'sync_page_parent' => 'page_parent',
        'sync_page_template' => 'page_template',
        'sync_ping_status' => 'ping_status',
        'sync_comment_status' => 'comment_status',
        'sync_sticky_flag' => 'sticky',
        'sync_password' => 'password',
        'sync_private_flag' => 'private_status',
        'sync_post_format' => 'post_format',
        'sync_post_date' => 'post_date',
        'sync_post_taxonomies' => 'taxonomies',
        'sync_delete' => 'deletion',
    ];

    public function __construct(
        private readonly WpmlData $data,
        private readonly Settings $settings,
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
        return count($this->option('custom_posts_sync_option')) + count($this->option('taxonomies_sync_option'));
    }

    protected function import(): void
    {
        $sync = [];

        foreach (self::SYNC_OPTIONS as $source => $target) {
            $sync[$target] = !empty($this->data->setting($source));
        }

        $slugs = $this->option('posts_slug_translation');

        $this->settings->update([
            'post_types' => $this->modes($this->option('custom_posts_sync_option')),
            'taxonomies' => $this->modes(array_diff_key($this->option('taxonomies_sync_option'), ['translation_priority' => true])),
            'sync' => $sync,
            'translate_slugs' => !empty($slugs['on']),
            'default_terms' => array_filter(['default_category' => array_map('intval', $this->option('default_categories'))]) + (array) $this->settings->get('default_terms'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function option(string $key): array
    {
        return (array) $this->data->setting($key, []);
    }

    /**
     * @param array<string, mixed> $modes
     * @return array<string, string>
     */
    private function modes(array $modes): array
    {
        return array_map(static fn (mixed $mode): string => (self::MODES[(int) $mode] ?? TranslationMode::None)->value, $modes);
    }
}
