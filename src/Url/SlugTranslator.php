<?php

declare(strict_types=1);

namespace DockLingua\Url;

use DockLingua\Language\LanguageRepository;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Settings\Settings;
use DockLingua\Settings\TranslationMode;
use DockLingua\Strings\StringTranslator;

defined('ABSPATH') || exit;

/**
 * Translates the URL bases of post types and taxonomies, e.g. /wydarzenia/ and /events/.
 */
final class SlugTranslator
{
    public const DOMAIN = 'WordPress';

    public function __construct(
        private readonly StringTranslator $strings,
        private readonly ContentPolicy $policy,
        private readonly LanguageRepository $languages,
        private readonly UrlConverter $urls,
        private readonly Settings $settings,
    ) {
    }

    public static function postTypeStringName(string $postType): string
    {
        return 'URL slug: ' . $postType;
    }

    public static function taxonomyStringName(string $taxonomy): string
    {
        return "URL {$taxonomy} tax slug";
    }

    public function postTypeSlug(string $postType, string $language): string
    {
        $original = $this->registeredSlug(get_post_type_object($postType));

        return $original === '' ? '' : $this->translate(self::postTypeStringName($postType), $original, $language);
    }

    public function taxonomySlug(string $taxonomy, string $language): string
    {
        $original = $this->registeredSlug(get_taxonomy($taxonomy) ?: null);

        return $original === '' ? '' : $this->translate(self::taxonomyStringName($taxonomy), $original, $language);
    }

    public function localizePostTypeUrl(string $url, string $postType, string $language): string
    {
        return $this->replaceBase($url, $this->variants($postType, $this->postTypeSlug(...)), $this->postTypeSlug($postType, $language));
    }

    public function localizeTaxonomyUrl(string $url, string $taxonomy, string $language): string
    {
        return $this->replaceBase($url, $this->variants($taxonomy, $this->taxonomySlug(...)), $this->taxonomySlug($taxonomy, $language));
    }

    /**
     * Bases that differ between the registered one and the given language.
     *
     * @return list<array{from: string, to: string, keep: bool}>
     */
    public function rewriteBases(string $language): array
    {
        $bases = [];

        foreach ($this->policy->postTypes() as $postType) {
            $bases[] = [
                'from' => $this->registeredSlug(get_post_type_object($postType)),
                'to' => $this->postTypeSlug($postType, $language),
                'keep' => $this->policy->postTypeMode($postType) === TranslationMode::Fallback,
            ];
        }

        foreach ($this->policy->taxonomies() as $taxonomy) {
            $bases[] = [
                'from' => $this->registeredSlug(get_taxonomy($taxonomy) ?: null),
                'to' => $this->taxonomySlug($taxonomy, $language),
                'keep' => $this->policy->taxonomyMode($taxonomy) === TranslationMode::Fallback,
            ];
        }

        /**
         * Lets integrations translate URL bases that do not come from post types or taxonomies.
         */
        $bases = apply_filters('docklingua_rewrite_bases', $bases, $language);

        return array_values(array_filter($bases, static fn (array $base): bool => $base['from'] !== '' && $base['to'] !== '' && $base['from'] !== $base['to']));
    }

    private function translate(string $name, string $original, string $language): string
    {
        if (!$this->settings->enabled('translate_slugs')) {
            return $original;
        }

        return trim($this->strings->approved(self::DOMAIN, $name, $language) ?? $original, '/') ?: $original;
    }

    private function registeredSlug(?object $type): string
    {
        $slug = is_array($type->rewrite ?? null) ? trim((string) ($type->rewrite['slug'] ?? ''), '/') : '';

        return str_contains($slug, '%') ? '' : $slug;
    }

    /**
     * @param callable(string, string): string $resolver
     * @return list<string>
     */
    private function variants(string $name, callable $resolver): array
    {
        $variants = array_map(static fn (string $language): string => $resolver($name, $language), $this->languages->codes());

        return array_values(array_unique(array_filter($variants)));
    }

    /**
     * @param list<string> $variants
     */
    private function replaceBase(string $url, array $variants, string $base): string
    {
        if ($base === '' || $variants === []) {
            return $url;
        }

        $quoted = implode('|', array_map(static fn (string $variant): string => preg_quote($variant, '#'), $variants));
        $directories = implode('|', array_map(static fn (string $code): string => preg_quote('/' . $code, '#'), $this->languages->codes()));
        $host = preg_quote((string) preg_replace('#^https?://#', '', $this->urls->root()), '#');

        return (string) preg_replace_callback(
            "#^((?:https?:)?//{$host}(?:{$directories})?/)(?:{$quoted})(?=/|\\?|$)#i",
            static fn (array $match): string => $match[1] . $base,
            $url,
            1
        );
    }
}
