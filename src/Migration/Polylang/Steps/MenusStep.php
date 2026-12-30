<?php

declare(strict_types=1);

namespace DockLingua\Migration\Polylang\Steps;

use DockLingua\Database\ElementType;
use DockLingua\Database\Tables;
use DockLingua\Migration\Polylang\PolylangData;
use DockLingua\Migration\SingleStep;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- One-off copy during the migration.

/**
 * Polylang gives each theme location one menu per language. Menus shown in the same location become translations of each other.
 */
final class MenusStep extends SingleStep
{
    public function __construct(private readonly PolylangData $data)
    {
    }

    public function id(): string
    {
        return 'menus';
    }

    public function label(): string
    {
        return __('Menus', 'docklingua');
    }

    public function description(): string
    {
        return __('Language of each menu assigned to a theme location, and which menus translate each other.', 'docklingua');
    }

    public function total(): int
    {
        return array_sum(array_map(count(...), $this->groups()));
    }

    protected function import(): void
    {
        global $wpdb;

        $next = 1 + max(
            (int) $wpdb->get_var($wpdb->prepare('SELECT MAX(term_id) FROM %i', $wpdb->terms)),
            (int) $wpdb->get_var($wpdb->prepare('SELECT MAX(group_id) FROM %i', Tables::translations()))
        );

        foreach ($this->groups() as $menus) {
            $group = $next++;
            $original = $menus[$this->data->defaultLanguage()] ?? min($menus);
            $originalLanguage = (string) array_search($original, $menus, true);

            foreach ($menus as $language => $menu) {
                $wpdb->query($wpdb->prepare(
                    'INSERT IGNORE INTO %i (element_type, subtype, element_id, group_id, language, source_language, needs_update) VALUES (%s, %s, %d, %d, %s, NULLIF(%s, %s), 0)',
                    Tables::translations(),
                    ElementType::Term->value,
                    'nav_menu',
                    $menu,
                    $group,
                    $language,
                    $menu === $original ? '' : $originalLanguage,
                    ''
                ));
            }
        }
    }

    /**
     * @return list<array<string, int>> Menus keyed by language, the current theme first.
     */
    private function groups(): array
    {
        $themes = (array) $this->data->setting('nav_menus', []);
        $current = (string) get_option('stylesheet');
        $themes = array_merge(array_intersect_key($themes, [$current => true]), array_diff_key($themes, [$current => true]));
        $menus = $this->existingMenus();
        $groups = [];
        $grouped = [];

        foreach ($themes as $locations) {
            foreach ((array) $locations as $byLanguage) {
                $byLanguage = array_filter(array_map('intval', array_intersect_key((array) $byLanguage, array_flip($this->data->languageCodes()))), static fn (int $menu): bool => isset($menus[$menu]));
                $index = null;

                foreach ($byLanguage as $menu) {
                    $index ??= $grouped[$menu] ?? null;
                }

                if ($index === null) {
                    $index = count($groups);
                    $groups[$index] = [];
                }

                foreach ($byLanguage as $language => $menu) {
                    if (!isset($grouped[$menu]) && !isset($groups[$index][$language])) {
                        $groups[$index][$language] = $menu;
                        $grouped[$menu] = $index;
                    }
                }
            }
        }

        return array_values(array_filter($groups));
    }

    /**
     * @return array<int, true>
     */
    private function existingMenus(): array
    {
        global $wpdb;

        return array_fill_keys(array_map('intval', $wpdb->get_col($wpdb->prepare('SELECT term_id FROM %i WHERE taxonomy = %s', $wpdb->term_taxonomy, 'nav_menu'))), true);
    }
}
