<?php

declare(strict_types=1);

namespace DockLingua\Frontend;

use DockLingua\Content\ElementTranslator;
use DockLingua\Database\ElementType;
use DockLingua\Database\TranslationRepository;
use DockLingua\Language\LanguageContext;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Support\Module;
use DockLingua\Support\Request;
use WP_Term;

defined('ABSPATH') || exit;

/**
 * Shows the menu of the current language, or translates the items of a menu that has no translation.
 */
final class NavigationMenus implements Module
{
    public function __construct(
        private readonly ElementTranslator $elements,
        private readonly TranslationRepository $translations,
        private readonly ContentPolicy $policy,
        private readonly LanguageContext $context,
        private readonly Request $request,
    ) {
    }

    public function register(): void
    {
        add_filter('wp_nav_menu_args', $this->chooseMenu(...));
        add_filter('theme_mod_nav_menu_locations', $this->translateLocations(...), 20);
        add_filter('wp_get_nav_menu_items', $this->translateItems(...), 10, 2);
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function chooseMenu(array $arguments): array
    {
        $menu = $arguments['menu'] ?? '';

        if (($menu === '' || $menu === null) && !empty($arguments['theme_location'])) {
            $menu = get_nav_menu_locations()[$arguments['theme_location']] ?? '';
        }

        $menu = $menu === '' || $menu === null ? false : wp_get_nav_menu_object($menu);

        if ($menu instanceof WP_Term) {
            $arguments['menu'] = $this->elements->termOrSelf($menu->term_id);
        }

        return $arguments;
    }

    /**
     * Themes that read the menu of a location themselves, e.g. to show its name, get the menu of the current language.
     */
    public function translateLocations(mixed $locations): mixed
    {
        if (!is_array($locations) || !$this->request->isVisitorFacing()) {
            return $locations;
        }

        return array_map(fn (mixed $menu): mixed => is_numeric($menu) && (int) $menu > 0 ? $this->elements->termOrSelf((int) $menu) : $menu, $locations);
    }

    public function translateItems(mixed $items, mixed $menu): mixed
    {
        if (!is_array($items) || $items === [] || !$menu instanceof WP_Term || !$this->request->isVisitorFacing()) {
            return $items;
        }

        $menuLanguage = $this->elements->termLanguage($menu->term_id);

        if ($menuLanguage === null || $menuLanguage === $this->context->current()) {
            return $items;
        }

        $this->translations->prime(ElementType::Post, array_map(
            static fn (object $item): int => $item->type === 'post_type' ? (int) $item->object_id : 0,
            $items
        ));

        return array_values(array_filter(array_map($this->translateItem(...), $items)));
    }

    private function translateItem(object $item): ?object
    {
        $objectId = (int) $item->object_id;

        if ($item->type === 'post_type' && $this->policy->isPostTypeTranslatable((string) $item->object)) {
            $translated = $this->elements->publicPost($objectId);

            if ($translated === null) {
                return $this->elements->postFallsBack($objectId) ? $item : null;
            }

            return $this->replaceObject($item, $translated, get_the_title($translated), (string) get_permalink($translated));
        }

        if ($item->type === 'taxonomy' && $this->policy->isTaxonomyTranslatable((string) $item->object)) {
            $term = get_term($this->elements->termOrSelf($objectId), (string) $item->object);

            return $term instanceof WP_Term ? $this->replaceObject($item, $term->term_id, $term->name, (string) get_term_link($term)) : $item;
        }

        return $item;
    }

    private function replaceObject(object $item, int $objectId, string $title, string $url): object
    {
        if ($objectId !== (int) $item->object_id) {
            $item->object_id = $objectId;
            $item->title = $title;
            $item->url = $url;
        }

        return $item;
    }
}
