<?php

declare(strict_types=1);

namespace DockLingua\Compat\Wpml;

defined('ABSPATH') || exit;

// phpcs:disable PSR1.Methods.CamelCapsMethodName -- Method names are dictated by the API this class imitates.

/**
 * Stands in for the global $wpml_post_translations object.
 */
final class PostTranslationsFacade
{
    public function __construct(private readonly Api $api)
    {
    }

    /**
     * @param array<mixed> $arguments
     */
    public function __call(string $name, array $arguments): mixed
    {
        return null;
    }

    public function get_original_element(mixed $id, mixed $rootOnly = false): ?int
    {
        $original = $this->api->originalId((int) $id, 'post_post');

        return $original === (int) $id ? null : $original;
    }

    public function get_element_lang_code(mixed $id): ?string
    {
        return $this->api->elementLanguage((int) $id, 'post_post');
    }

    public function get_element_trid(mixed $id): ?int
    {
        return $this->api->record((int) $id, 'post_post')?->groupId;
    }

    public function get_source_lang_code(mixed $id): ?string
    {
        return $this->api->record((int) $id, 'post_post')?->sourceLanguage;
    }

    public function element_id_in(mixed $id, string $language, bool $returnOriginal = false): mixed
    {
        return $this->api->objectId($id, 'any', $returnOriginal, $language);
    }

    /**
     * @return array<string, int>
     */
    public function get_element_translations(mixed $id, mixed $trid = false, mixed $actualTranslationsOnly = false): array
    {
        $groupId = (int) ($trid ?: $this->get_element_trid($id));

        return $groupId > 0 ? array_map(static fn (object $translation): int => (int) $translation->element_id, $this->api->elementTranslations($groupId)) : [];
    }

    public function reload(): void
    {
    }
}
