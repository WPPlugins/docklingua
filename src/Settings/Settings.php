<?php

declare(strict_types=1);

namespace DockLingua\Settings;

defined('ABSPATH') || exit;

final class Settings
{
    public const OPTION = 'docklingua_settings';

    private const DEFAULTS = [
        'languages' => [],
        'default_language' => '',
        'post_types' => [],
        'taxonomies' => [],
        'default_in_directory' => true,
        'translate_slugs' => true,
        'hreflang' => true,
        'hreflang_alone' => true,
        'hreflang_x_default' => 'every_page',
        'hide_empty_archives' => false,
        'browser_language_cookie' => true,
        'hide_missing_languages' => true,
        'legacy_api' => true,
        'polylang_api' => false,
        'acf_options_by_locale' => false,
        'follow_content_language' => false,
        'delete_data' => false,
        'sync' => [
            'page_order' => true,
            'page_parent' => true,
            'page_template' => true,
            'ping_status' => true,
            'comment_status' => true,
            'sticky' => true,
            'password' => true,
            'private_status' => true,
            'post_format' => true,
            'post_date' => true,
            'taxonomies' => true,
            'deletion' => false,
        ],
        'default_terms' => [],
        'string_domains' => [],
    ];

    /** @var array<string, mixed>|null */
    private ?array $values = null;

    public function get(string $key): mixed
    {
        return $this->all()[$key] ?? null;
    }

    public function enabled(string $key): bool
    {
        return (bool) $this->get($key);
    }

    public function syncs(string $property): bool
    {
        return (bool) ($this->get('sync')[$property] ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        if ($this->values === null) {
            $stored = get_option(self::OPTION, []);
            $stored = is_array($stored) ? $stored : [];
            $this->values = array_merge(self::DEFAULTS, $stored);
            $this->values['sync'] = array_merge(self::DEFAULTS['sync'], (array) ($stored['sync'] ?? []));
        }

        return $this->values;
    }

    /**
     * @param array<string, mixed> $changes
     */
    public function update(array $changes): void
    {
        $values = array_merge($this->all(), array_intersect_key($changes, self::DEFAULTS));
        update_option(self::OPTION, $values, true);
        $this->values = null;

        do_action('docklingua_settings_updated', $values);
    }

    public function isConfigured(): bool
    {
        return $this->get('languages') !== [] && $this->get('default_language') !== '';
    }
}
