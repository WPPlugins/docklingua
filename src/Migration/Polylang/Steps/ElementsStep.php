<?php

declare(strict_types=1);

namespace DockLingua\Migration\Polylang\Steps;

use DockLingua\Database\ElementType;
use DockLingua\Database\Tables;
use DockLingua\Migration\BatchStep;
use DockLingua\Migration\Polylang\PolylangData;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-off copy between tables; the SQL fragments below are built from constants and escaped values.

/**
 * Copies the language of each post or term and the groups of translations.
 *
 * Polylang keeps the language as a term relationship and each group of translations as a term,
 * whose description lists the members by language. The id of that term becomes the id of the group.
 */
final class ElementsStep extends BatchStep
{
    private const ORDERS = ['shop_order', 'shop_order_placehold', 'shop_order_refund'];

    public function __construct(
        private readonly PolylangData $data,
        private readonly ElementType $type,
    ) {
    }

    public function id(): string
    {
        return $this->type->value . '_translations';
    }

    public function label(): string
    {
        return $this->type === ElementType::Post ? __('Posts, pages, products and media', 'docklingua') : __('Categories, tags and attributes', 'docklingua');
    }

    public function description(): string
    {
        return $this->type === ElementType::Post
            ? __('Language of each item and links between translations. The content itself stays where it is.', 'docklingua')
            : __('Language of each term and links between translations.', 'docklingua');
    }

    public function total(): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(DISTINCT relation.object_id) FROM %i AS relation INNER JOIN %i AS language ON language.term_taxonomy_id = relation.term_taxonomy_id WHERE language.taxonomy = %s',
            $wpdb->term_relationships,
            $wpdb->term_taxonomy,
            $this->languageTaxonomy()
        ));
    }

    public function importable(): int
    {
        global $wpdb;

        return (int) $wpdb->get_var("SELECT COUNT(DISTINCT element.id) FROM ({$this->elementsQuery()}) AS element");
    }

    protected function nextIds(int $cursor, int $limit): array
    {
        global $wpdb;

        return $wpdb->get_col($wpdb->prepare(
            'SELECT DISTINCT relation.object_id FROM %i AS relation INNER JOIN %i AS language ON language.term_taxonomy_id = relation.term_taxonomy_id
            WHERE language.taxonomy = %s AND relation.object_id > %d ORDER BY relation.object_id LIMIT %d',
            $wpdb->term_relationships,
            $wpdb->term_taxonomy,
            $this->languageTaxonomy(),
            $cursor,
            $limit
        ));
    }

    protected function import(int $firstId, int $lastId): int
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM ({$this->elementsQuery()}) AS element WHERE element.id BETWEEN %d AND %d ORDER BY element.id", $firstId, $lastId)) ?: [];
        $groups = $this->groups($rows);
        $existing = $this->existing($groups);
        $nextGroup = $this->firstFreeGroupId();
        $values = [];
        $seen = [];

        foreach ($rows as $row) {
            $id = (int) $row->id;

            if (isset($seen[$id])) {
                continue;
            }

            $seen[$id] = true;
            $members = $groups[(int) $row->group_id] ?? [];

            if (($members[$row->language] ?? null) === $id) {
                $members = array_filter($members, static fn (int $member): bool => isset($existing[$member]));
                $original = $this->original($members);
                $values[] = $original === $id
                    ? $wpdb->prepare('(%s, %s, %d, %d, %s, NULL, 0)', $this->type->value, $row->subtype, $id, (int) $row->group_id, $row->language)
                    : $wpdb->prepare('(%s, %s, %d, %d, %s, %s, 0)', $this->type->value, $row->subtype, $id, (int) $row->group_id, $row->language, (string) array_search($original, $members, true));
                continue;
            }

            $values[] = $wpdb->prepare('(%s, %s, %d, %d, %s, NULL, 0)', $this->type->value, $row->subtype, $id, $nextGroup++, $row->language);
        }

        if ($values !== []) {
            $wpdb->query($wpdb->prepare('INSERT IGNORE INTO %i (element_type, subtype, element_id, group_id, language, source_language, needs_update) VALUES ', Tables::translations()) . implode(',', $values));
        }

        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE element_type = %s AND element_id BETWEEN %d AND %d',
            Tables::translations(),
            $this->type->value,
            $firstId,
            $lastId
        ));
    }

    /**
     * Items in a known language, with their subtype and the group they belong to, if any.
     */
    private function elementsQuery(): string
    {
        global $wpdb;

        $languages = implode(',', array_map(static fn (string $code): string => $wpdb->prepare('%s', $code), $this->data->languageCodes()));

        if ($this->type === ElementType::Post) {
            $orders = implode(',', array_map(static fn (string $type): string => $wpdb->prepare('%s', $type), self::ORDERS));

            return $wpdb->prepare(
                "SELECT element.ID AS id, element.post_type AS subtype, language_term.slug AS language, COALESCE(group_taxonomy.term_id, 0) AS group_id
                FROM %i AS element
                INNER JOIN %i AS language_relation ON language_relation.object_id = element.ID
                INNER JOIN %i AS language_taxonomy ON language_taxonomy.term_taxonomy_id = language_relation.term_taxonomy_id AND language_taxonomy.taxonomy = %s
                INNER JOIN %i AS language_term ON language_term.term_id = language_taxonomy.term_id
                LEFT JOIN (%i AS group_relation INNER JOIN %i AS group_taxonomy ON group_taxonomy.term_taxonomy_id = group_relation.term_taxonomy_id AND group_taxonomy.taxonomy = %s)
                    ON group_relation.object_id = element.ID
                WHERE CAST(language_term.slug AS BINARY) IN ({$languages}) AND element.post_type NOT IN ({$orders}) AND element.ID > 0",
                $wpdb->posts,
                $wpdb->term_relationships,
                $wpdb->term_taxonomy,
                PolylangData::LANGUAGE_TAXONOMY,
                $wpdb->terms,
                $wpdb->term_relationships,
                $wpdb->term_taxonomy,
                PolylangData::POST_GROUPS
            );
        }

        $own = implode(',', array_map(static fn (string $taxonomy): string => $wpdb->prepare('%s', $taxonomy), [PolylangData::LANGUAGE_TAXONOMY, PolylangData::TERM_LANGUAGE_TAXONOMY, PolylangData::POST_GROUPS, PolylangData::TERM_GROUPS]));

        return $wpdb->prepare(
            "SELECT element.term_id AS id, element.taxonomy AS subtype, SUBSTRING(language_term.slug, 5) AS language, COALESCE(group_taxonomy.term_id, 0) AS group_id
            FROM %i AS element
            INNER JOIN %i AS language_relation ON language_relation.object_id = element.term_id
            INNER JOIN %i AS language_taxonomy ON language_taxonomy.term_taxonomy_id = language_relation.term_taxonomy_id AND language_taxonomy.taxonomy = %s
            INNER JOIN %i AS language_term ON language_term.term_id = language_taxonomy.term_id
            LEFT JOIN (%i AS group_relation INNER JOIN %i AS group_taxonomy ON group_taxonomy.term_taxonomy_id = group_relation.term_taxonomy_id AND group_taxonomy.taxonomy = %s)
                ON group_relation.object_id = element.term_id
            WHERE CAST(SUBSTRING(language_term.slug, 5) AS BINARY) IN ({$languages}) AND element.taxonomy NOT IN ({$own}) AND element.term_id > 0",
            $wpdb->term_taxonomy,
            $wpdb->term_relationships,
            $wpdb->term_taxonomy,
            PolylangData::TERM_LANGUAGE_TAXONOMY,
            $wpdb->terms,
            $wpdb->term_relationships,
            $wpdb->term_taxonomy,
            PolylangData::TERM_GROUPS
        );
    }

    /**
     * Members of the groups the rows belong to, as Polylang lists them.
     *
     * @param list<object> $rows
     * @return array<int, array<string, int>>
     */
    private function groups(array $rows): array
    {
        global $wpdb;

        $ids = array_values(array_unique(array_filter(array_map(static fn (object $row): int => (int) $row->group_id, $rows))));

        if ($ids === []) {
            return [];
        }

        $descriptions = $wpdb->get_results($wpdb->prepare(
            'SELECT term_id, description FROM %i WHERE taxonomy = %s AND term_id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ')',
            $wpdb->term_taxonomy,
            $this->type === ElementType::Post ? PolylangData::POST_GROUPS : PolylangData::TERM_GROUPS,
            ...$ids
        )) ?: [];
        $codes = $this->data->languageCodes();
        $groups = [];

        foreach ($descriptions as $description) {
            $members = is_serialized($description->description) ? @unserialize(trim($description->description), ['allowed_classes' => false]) : []; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors -- Data written by Polylang; objects are refused.
            $groups[(int) $description->term_id] = array_map('intval', array_filter(is_array($members) ? $members : [], static fn (mixed $id, mixed $code): bool => is_numeric($id) && in_array((string) $code, $codes, true), ARRAY_FILTER_USE_BOTH));
        }

        return $groups;
    }

    /**
     * @param array<int, array<string, int>> $groups
     * @return array<int, true> Members that still exist.
     */
    private function existing(array $groups): array
    {
        global $wpdb;

        $ids = array_values(array_unique(array_merge([], ...array_values(array_map('array_values', $groups)))));

        if ($ids === []) {
            return [];
        }

        $found = $wpdb->get_col($wpdb->prepare(
            $this->type === ElementType::Post
                ? 'SELECT ID FROM %i WHERE ID IN (' . implode(',', array_fill(0, count($ids), '%d')) . ')'
                : 'SELECT term_id FROM %i WHERE term_id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ')',
            $this->type === ElementType::Post ? $wpdb->posts : $wpdb->terms,
            ...$ids
        ));

        return array_fill_keys(array_map('intval', $found), true);
    }

    /**
     * Polylang has no original version. The one in the default language plays its part, or else the oldest one.
     *
     * @param array<string, int> $members
     */
    private function original(array $members): int
    {
        return $members[$this->data->defaultLanguage()] ?? ($members === [] ? 0 : min($members));
    }

    /**
     * Items without translations get groups of their own, numbered above every term id, so they never meet a group of Polylang.
     */
    private function firstFreeGroupId(): int
    {
        global $wpdb;

        return 1 + max(
            (int) $wpdb->get_var($wpdb->prepare('SELECT MAX(term_id) FROM %i', $wpdb->terms)),
            (int) $wpdb->get_var($wpdb->prepare('SELECT MAX(group_id) FROM %i', Tables::translations()))
        );
    }

    private function languageTaxonomy(): string
    {
        return $this->type === ElementType::Post ? PolylangData::LANGUAGE_TAXONOMY : PolylangData::TERM_LANGUAGE_TAXONOMY;
    }
}
