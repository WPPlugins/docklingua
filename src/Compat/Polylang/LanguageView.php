<?php

declare(strict_types=1);

namespace DockLingua\Compat\Polylang;

use DockLingua\Language\Language;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.NamingConventions.ValidVariableName, Squiz.NamingConventions.ValidVariableName -- Property names of the Polylang API.

/**
 * A language in the shape of PLL_Language, for code written for Polylang.
 */
final class LanguageView
{
    public readonly int $term_id;
    public readonly string $name;
    public readonly string $slug;
    public readonly int $term_group;
    public readonly string $locale;
    public readonly string $w3c;
    public readonly string $facebook;
    public readonly int $is_rtl;
    public readonly string $flag_code;
    public readonly string $flag_url;
    public readonly string $flag;
    public readonly string $home_url;
    public readonly string $search_url;
    public readonly bool $active;

    public function __construct(Language $language, int $position, string $homeUrl)
    {
        $this->term_id = $position;
        $this->term_group = $position - 1;
        $this->name = $language->nativeName;
        $this->slug = $language->code;
        $this->locale = $language->locale;
        $this->w3c = implode('-', array_slice(explode('_', $language->locale), 0, 2));
        $this->facebook = $language->locale;
        $this->is_rtl = $language->rtl ? 1 : 0;
        $this->flag_code = strtolower($language->country);
        $this->flag_url = $language->flagUrl();
        $this->flag = $language->flag();
        $this->home_url = $homeUrl;
        $this->search_url = $homeUrl;
        $this->active = !$language->hidden;
    }

    public function get_prop(string $property): mixed // phpcs:ignore PSR1.Methods.CamelCapsMethodName -- Polylang API.
    {
        $property = str_replace(':', '', $property);

        return property_exists($this, $property) ? $this->$property : false;
    }

    public function get_locale(string $filter = 'raw'): string // phpcs:ignore PSR1.Methods.CamelCapsMethodName -- Polylang API.
    {
        return $filter === 'display' ? $this->w3c : $this->locale;
    }

    public function get_home_url(): string // phpcs:ignore PSR1.Methods.CamelCapsMethodName -- Polylang API.
    {
        return $this->home_url;
    }

    public function get_search_url(): string // phpcs:ignore PSR1.Methods.CamelCapsMethodName -- Polylang API.
    {
        return $this->search_url;
    }

    public function get_display_flag(): string // phpcs:ignore PSR1.Methods.CamelCapsMethodName -- Polylang API.
    {
        return $this->flag;
    }

    /**
     * @return array<string, mixed>
     */
    public function to_array(): array // phpcs:ignore PSR1.Methods.CamelCapsMethodName -- Polylang API.
    {
        return get_object_vars($this);
    }
}
