<?php

declare(strict_types=1);

namespace DockLingua\Migration\Polylang\Steps;

use DockLingua\Integrations\WooCommerce\ShopTexts;
use DockLingua\Migration\Polylang\PolylangData;
use DockLingua\Migration\Polylang\StringImporter;
use DockLingua\Migration\SingleStep;
use DockLingua\Settings\Settings;
use DockLingua\Url\SlugTranslator;

defined('ABSPATH') || exit;

/**
 * Translated URL slugs of Polylang Pro: bases of post types and taxonomies, and shop endpoints.
 */
final class SlugsStep extends SingleStep
{
    public function __construct(
        private readonly PolylangData $data,
        private readonly StringImporter $importer,
        private readonly Settings $settings,
    ) {
    }

    public function id(): string
    {
        return 'slugs';
    }

    public function label(): string
    {
        return __('Translated URL slugs', 'docklingua');
    }

    public function description(): string
    {
        return __('Translated bases of post types and taxonomies in URLs, and translated shop endpoints such as "orders".', 'docklingua');
    }

    public function total(): int
    {
        return count($this->slugs());
    }

    protected function import(): void
    {
        $translated = false;

        foreach ($this->slugs() as [$domain, $name, $slug]) {
            $translated = $this->importer->import($domain, $name, $slug) || $translated;
        }

        if ($translated) {
            $this->settings->update(['translate_slugs' => true]);
        }
    }

    /**
     * @return list<array{0: string, 1: string, 2: string}> Domain, name and slug.
     */
    private function slugs(): array
    {
        $slugs = [];

        foreach ($this->data->translatedPostTypes() as $postType) {
            $slug = $this->rewriteSlug(get_post_type_object($postType));

            if ($slug !== '') {
                $slugs[] = [SlugTranslator::DOMAIN, SlugTranslator::postTypeStringName($postType), $slug];
            }
        }

        foreach ($this->data->translatedTaxonomies() as $taxonomy) {
            $slug = $this->rewriteSlug(get_taxonomy($taxonomy) ?: null);

            if ($slug !== '') {
                $slugs[] = [SlugTranslator::DOMAIN, SlugTranslator::taxonomyStringName($taxonomy), $slug];
            }
        }

        if (function_exists('WC') && isset(WC()->query)) {
            foreach (WC()->query->get_query_vars() as $endpoint => $slug) {
                if (is_string($slug) && $slug !== '') {
                    $slugs[] = [ShopTexts::ENDPOINTS, (string) $endpoint, $slug];
                }
            }
        }

        return $slugs;
    }

    private function rewriteSlug(?object $type): string
    {
        $slug = is_array($type->rewrite ?? null) ? trim((string) ($type->rewrite['slug'] ?? ''), '/') : '';

        return str_contains($slug, '%') ? '' : $slug;
    }
}
