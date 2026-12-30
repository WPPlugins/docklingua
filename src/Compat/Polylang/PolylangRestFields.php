<?php

declare(strict_types=1);

namespace DockLingua\Compat\Polylang;

use DockLingua\Database\ElementType;
use DockLingua\Support\Module;

defined('ABSPATH') || exit;

/**
 * Adds the language fields that Polylang shows in REST responses of translated content.
 */
final class PolylangRestFields implements Module
{
    public function __construct(private readonly PolylangApi $api)
    {
    }

    public function register(): void
    {
        add_action('rest_api_init', $this->registerFields(...));
    }

    public function registerFields(): void
    {
        foreach ($this->api->translatedPostTypes() as $postType) {
            $this->registerFor($postType, ElementType::Post);
        }

        foreach ($this->api->translatedTaxonomies() as $taxonomy) {
            $this->registerFor($taxonomy, ElementType::Term);
        }
    }

    private function registerFor(string $objectType, ElementType $type): void
    {
        register_rest_field($objectType, 'lang', [
            'get_callback' => fn (array $object): ?string => $this->api->elementLanguage($type, (int) ($object['id'] ?? 0))?->slug,
            'schema' => [
                'description' => __('Language of the content.', 'docklingua'),
                'type' => ['string', 'null'],
                'context' => ['view', 'edit'],
                'readonly' => true,
            ],
        ]);

        register_rest_field($objectType, 'translations', [
            'get_callback' => fn (array $object): array => $this->visibleTranslations($type, (int) ($object['id'] ?? 0)),
            'schema' => [
                'description' => __('Translations of the content, by language.', 'docklingua'),
                'type' => 'object',
                'context' => ['view', 'edit'],
                'readonly' => true,
            ],
        ]);
    }

    /**
     * @return array<string, int>
     */
    private function visibleTranslations(ElementType $type, int $id): array
    {
        $translations = $this->api->elementTranslations($type, $id);

        if ($type === ElementType::Term) {
            return $translations;
        }

        return array_filter($translations, static fn (int $postId): bool => is_post_publicly_viewable($postId) || current_user_can('read_post', $postId));
    }
}
