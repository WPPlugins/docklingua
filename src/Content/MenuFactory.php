<?php

declare(strict_types=1);

namespace DockLingua\Content;

use DockLingua\Database\ElementType;
use DockLingua\Database\TranslationRepository;
use DockLingua\Language\LanguageContext;
use WP_Error;
use WP_Post;
use WP_Term;

defined('ABSPATH') || exit;

/**
 * Creates a menu in another language, with links to translated pages and categories.
 */
final class MenuFactory
{
    public function __construct(
        private readonly TranslationRepository $translations,
        private readonly ElementTranslator $elements,
        private readonly LanguageContext $context,
    ) {
    }

    public function create(WP_Term $source, string $language): int|WP_Error
    {
        $name = sprintf('%s (%s)', $source->name, strtoupper($language));
        $menuId = $this->context->within($language, static fn (): int|WP_Error => wp_create_nav_menu(wp_slash($name)));

        if ($menuId instanceof WP_Error) {
            return $menuId;
        }

        $this->link($source->term_id, $menuId, $language);
        $items = wp_get_nav_menu_items($source->term_id, ['post_status' => 'publish,draft']) ?: [];
        $newIds = [];

        foreach ($items as $item) {
            $newIds[$item->ID] = $this->copyItem($item, $menuId, $newIds[(int) $item->menu_item_parent] ?? 0, $language);
        }

        return $menuId;
    }

    /**
     * Makes an existing menu the translation of another one.
     */
    public function link(int $sourceId, int $targetId, string $language): void
    {
        if ($this->translations->find(ElementType::Term, $sourceId) === null) {
            $this->translations->save(ElementType::Term, 'nav_menu', $sourceId, $this->context->default());
        }

        $source = $this->translations->find(ElementType::Term, $sourceId);
        $this->translations->save(ElementType::Term, 'nav_menu', $targetId, $language, $source->groupId, $source->sourceLanguage ?? $source->language);
    }

    private function copyItem(WP_Post $item, int $menuId, int $parentId, string $language): int
    {
        $objectId = (int) $item->object_id;
        $translatedId = match ($item->type) {
            'post_type' => $this->elements->postOrSelf($objectId, $language),
            'taxonomy' => $this->elements->termOrSelf($objectId, $language),
            default => $objectId,
        };

        $id = wp_update_nav_menu_item($menuId, 0, wp_slash([
            'menu-item-object-id' => $translatedId,
            'menu-item-object' => $item->object,
            'menu-item-type' => $item->type,
            'menu-item-parent-id' => $parentId,
            'menu-item-position' => $item->menu_order,
            'menu-item-title' => $translatedId === $objectId ? $item->title : '',
            'menu-item-url' => $item->type === 'custom' ? $item->url : '',
            'menu-item-description' => $item->description,
            'menu-item-attr-title' => $item->attr_title,
            'menu-item-target' => $item->target,
            'menu-item-classes' => implode(' ', (array) $item->classes),
            'menu-item-xfn' => $item->xfn,
            'menu-item-status' => 'publish',
        ]));

        return $id instanceof WP_Error ? 0 : $id;
    }
}
