<?php

declare(strict_types=1);

namespace DockLingua\Migration\Wpml\Steps;

use DockLingua\Database\ElementType;
use DockLingua\Database\Tables;
use DockLingua\Migration\BatchStep;
use DockLingua\Migration\Wpml\WpmlData;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-off copy between tables; the SQL fragments below are constants of this class.

/**
 * Copies the links between translations of posts, terms or comments.
 *
 * Texts of different tables are compared as binary, because the tables may use different collations.
 */
final class ElementsStep extends BatchStep
{
    private const ALIVE = [
        'post' => 'INNER JOIN {table} AS alive ON alive.ID = source.element_id AND CAST(alive.post_type AS BINARY) = CAST(SUBSTRING(source.element_type, 6) AS BINARY)',
        'term' => "INNER JOIN {table} AS alive ON alive.term_taxonomy_id = source.element_id AND CAST(alive.taxonomy AS BINARY) = CAST(SUBSTRING(source.element_type, 5) AS BINARY) AND alive.taxonomy <> 'translation_priority'",
        'comment' => 'INNER JOIN {table} AS alive ON alive.comment_ID = source.element_id',
    ];

    private const COLUMNS = [
        'post' => 'alive.post_type, alive.ID',
        'term' => 'alive.taxonomy, alive.term_id',
        'comment' => "'', alive.comment_ID",
    ];

    public function __construct(
        private readonly WpmlData $data,
        private readonly ElementType $type,
    ) {
    }

    public function id(): string
    {
        return $this->type->value . '_translations';
    }

    public function label(): string
    {
        return match ($this->type) {
            ElementType::Post => __('Posts, pages, products and media', 'docklingua'),
            ElementType::Term => __('Categories, tags and menus', 'docklingua'),
            ElementType::Comment => __('Comments', 'docklingua'),
        };
    }

    public function description(): string
    {
        return match ($this->type) {
            ElementType::Post => __('Language of each item, links between translations and "needs update" marks. The content itself stays where it is.', 'docklingua'),
            ElementType::Term => __('Language of each term and menu, and links between translations.', 'docklingua'),
            ElementType::Comment => __('Languages assigned to comments.', 'docklingua'),
        };
    }

    public function total(): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE element_type LIKE %s', $this->data->table('translations'), $this->pattern()));
    }

    public function importable(): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i AS source {$this->aliveJoin()} WHERE source.element_type LIKE %s AND source.language_code IN ({$this->languages()})",
            $this->data->table('translations'),
            $this->pattern()
        ));
    }

    protected function nextIds(int $cursor, int $limit): array
    {
        global $wpdb;

        return $wpdb->get_col($wpdb->prepare(
            'SELECT translation_id FROM %i WHERE element_type LIKE %s AND translation_id > %d ORDER BY translation_id LIMIT %d',
            $this->data->table('translations'),
            $this->pattern(),
            $cursor,
            $limit
        ));
    }

    protected function import(int $firstId, int $lastId): int
    {
        global $wpdb;

        $columns = self::COLUMNS[$this->type->value];
        $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO %i (element_type, subtype, element_id, group_id, language, source_language, needs_update)
            SELECT %s, {$columns}, source.trid, source.language_code, NULLIF(source.source_language_code, ''),
                COALESCE((SELECT MAX(status.needs_update) FROM %i AS status WHERE status.translation_id = source.translation_id), 0)
            FROM %i AS source {$this->aliveJoin()}
            WHERE source.element_type LIKE %s AND source.language_code IN ({$this->languages()}) AND source.translation_id BETWEEN %d AND %d",
            Tables::translations(),
            $this->type->value,
            $this->data->table('translation_status'),
            $this->data->table('translations'),
            $this->pattern(),
            $firstId,
            $lastId
        ));

        return $this->countImported($firstId, $lastId);
    }

    /**
     * Counts copied records instead of trusting the number of inserted rows, so a repeated batch is counted correctly.
     */
    private function countImported(int $firstId, int $lastId): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i AS source {$this->aliveJoin()}
            INNER JOIN %i AS copy ON copy.group_id = source.trid AND CAST(copy.language AS BINARY) = CAST(source.language_code AS BINARY) AND copy.element_type = %s
            WHERE source.element_type LIKE %s AND source.translation_id BETWEEN %d AND %d",
            $this->data->table('translations'),
            Tables::translations(),
            $this->type->value,
            $this->pattern(),
            $firstId,
            $lastId
        ));
    }

    private function aliveJoin(): string
    {
        global $wpdb;

        $table = match ($this->type) {
            ElementType::Post => $wpdb->posts,
            ElementType::Term => $wpdb->term_taxonomy,
            ElementType::Comment => $wpdb->comments,
        };

        return str_replace('{table}', "`{$table}`", self::ALIVE[$this->type->value]);
    }

    private function languages(): string
    {
        global $wpdb;

        return implode(',', array_map(static fn (string $code): string => $wpdb->prepare('%s', $code), $this->data->languageCodes()));
    }

    private function pattern(): string
    {
        return match ($this->type) {
            ElementType::Post => 'post\\_%',
            ElementType::Term => 'tax\\_%',
            ElementType::Comment => 'comment%',
        };
    }
}
