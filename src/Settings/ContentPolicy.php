<?php

declare(strict_types=1);

namespace DockLingua\Settings;

defined('ABSPATH') || exit;

/**
 * Decides which post types and taxonomies are multilingual.
 */
final class ContentPolicy
{
    private const ALWAYS_TRANSLATED_POST_TYPES = ['nav_menu_item'];
    private const ALWAYS_TRANSLATED_TAXONOMIES = ['nav_menu'];
    private const NEVER_TRANSLATED = ['revision', 'acf-field', 'shop_order', 'shop_order_refund', 'shop_order_placehold', 'oembed_cache', 'user_request', 'customize_changeset'];

    /** @var array<string, array<string, TranslationMode>> */
    private array $modes = [];

    public function __construct(private readonly Settings $settings)
    {
        add_action('docklingua_settings_updated', function (): void {
            $this->modes = [];
        });
    }

    public function postTypeMode(string $postType): TranslationMode
    {
        return $this->modes['post_types'][$postType] ??= $this->resolve('post_types', $postType, self::ALWAYS_TRANSLATED_POST_TYPES);
    }

    public function taxonomyMode(string $taxonomy): TranslationMode
    {
        return $this->modes['taxonomies'][$taxonomy] ??= $this->resolve('taxonomies', $taxonomy, self::ALWAYS_TRANSLATED_TAXONOMIES);
    }

    public function isPostTypeTranslatable(string $postType): bool
    {
        return $this->postTypeMode($postType)->isTranslatable();
    }

    public function isTaxonomyTranslatable(string $taxonomy): bool
    {
        return $this->taxonomyMode($taxonomy)->isTranslatable();
    }

    /**
     * @return list<string>
     */
    public function postTypes(?TranslationMode $mode = null): array
    {
        $types = array_merge(array_keys((array) $this->settings->get('post_types')), self::ALWAYS_TRANSLATED_POST_TYPES);

        return $this->filterByMode($types, $mode, $this->postTypeMode(...));
    }

    /**
     * @return list<string>
     */
    public function taxonomies(?TranslationMode $mode = null): array
    {
        $taxonomies = array_merge(array_keys((array) $this->settings->get('taxonomies')), self::ALWAYS_TRANSLATED_TAXONOMIES);

        return $this->filterByMode($taxonomies, $mode, $this->taxonomyMode(...));
    }

    /**
     * @param list<string> $names
     * @param callable(string): TranslationMode $resolver
     * @return list<string>
     */
    private function filterByMode(array $names, ?TranslationMode $mode, callable $resolver): array
    {
        return array_values(array_filter(
            array_unique(array_map('strval', $names)),
            static fn (string $name): bool => $mode === null ? $resolver($name)->isTranslatable() : $resolver($name) === $mode
        ));
    }

    /**
     * @param list<string> $always
     */
    private function resolve(string $group, string $name, array $always): TranslationMode
    {
        if (in_array($name, $always, true)) {
            return TranslationMode::Translate;
        }

        if (in_array($name, self::NEVER_TRANSLATED, true)) {
            return TranslationMode::None;
        }

        return TranslationMode::tryFrom((string) ($this->settings->get($group)[$name] ?? '')) ?? TranslationMode::None;
    }
}
