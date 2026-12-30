<?php

declare(strict_types=1);

namespace DockLingua\Compat\Polylang\Facade;

use DockLingua\Compat\Polylang\LanguageView;
use DockLingua\Compat\Polylang\PolylangApi;
use DockLingua\Database\ElementType;

defined('ABSPATH') || exit;

// phpcs:disable PSR1.Methods.CamelCapsMethodName -- Method names of the Polylang API.

/**
 * PLL()->model->post and PLL()->model->term.
 */
final class TranslatedObjects
{
    public function __construct(
        private readonly PolylangApi $api,
        private readonly ElementType $type,
    ) {
    }

    public function get_language(int $id): LanguageView|false
    {
        return $this->api->elementLanguage($this->type, $id) ?? false;
    }

    public function get_translation(int $id, mixed $language): int
    {
        return $this->api->translation($this->type, $id, $language);
    }

    public function get(int $id, mixed $language): int
    {
        return $this->get_translation($id, $language);
    }

    /**
     * @return array<string, int>
     */
    public function get_translations(int $id): array
    {
        return $this->api->elementTranslations($this->type, $id);
    }

    public function set_language(int $id, mixed $language): bool
    {
        return $this->api->setLanguage($this->type, $id, $language);
    }

    /**
     * @param array<string, int> $translations
     * @return array<string, int>
     */
    public function save_translations(int $id, array $translations = []): array
    {
        $language = $this->api->elementLanguage($this->type, $id);

        return $this->api->saveTranslations($this->type, $language === null ? $translations : [$language->slug => $id] + $translations);
    }
}
