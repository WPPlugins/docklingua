<?php

declare(strict_types=1);

namespace DockLingua\Compat\Polylang\Facade;

use DockLingua\Compat\Polylang\LanguageView;
use DockLingua\Compat\Polylang\PolylangApi;
use DockLingua\Database\ElementType;

defined('ABSPATH') || exit;

// phpcs:disable PSR1.Methods.CamelCapsMethodName -- Method names of the Polylang API.

/**
 * PLL()->model.
 */
final class Model
{
    public readonly TranslatedObjects $post;
    public readonly TranslatedObjects $term;

    public function __construct(private readonly PolylangApi $api)
    {
        $this->post = new TranslatedObjects($api, ElementType::Post);
        $this->term = new TranslatedObjects($api, ElementType::Term);
    }

    public function get_language(mixed $value): LanguageView|false
    {
        return $this->api->find($value) ?? false;
    }

    /**
     * @param array<string, mixed> $arguments
     * @return list<mixed>
     */
    public function get_languages_list(array $arguments = []): array
    {
        return $this->api->languagesList(wp_parse_args($arguments, ['fields' => '']));
    }

    public function get_default_language(): LanguageView|false
    {
        return $this->api->default() ?? false;
    }

    public function has_languages(): bool
    {
        return $this->api->languages() !== [];
    }

    /**
     * @return array<string, string>
     */
    public function get_translated_post_types(bool $filter = true): array
    {
        return $this->api->translatedPostTypes();
    }

    /**
     * @param array<string>|string $postTypes
     */
    public function is_translated_post_type(array|string $postTypes): bool
    {
        return $this->api->isTranslated(ElementType::Post, $postTypes);
    }

    /**
     * @return array<string, string>
     */
    public function get_translated_taxonomies(bool $filter = true): array
    {
        return $this->api->translatedTaxonomies();
    }

    /**
     * @param array<string>|string $taxonomies
     */
    public function is_translated_taxonomy(array|string $taxonomies): bool
    {
        return $this->api->isTranslated(ElementType::Term, $taxonomies);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    public function count_posts(mixed $language, array $arguments = []): int
    {
        return $this->api->countPosts($language, $arguments);
    }
}
