<?php

declare(strict_types=1);

namespace DockLingua\Database;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The plugin owns this table and keeps a per-request cache of it.

/**
 * Stores which elements are translations of each other.
 */
final class TranslationRepository
{
    private const CHUNK = 500;

    /** @var array<string, array<int, TranslationRecord|null>> */
    private array $records = [];

    /** @var array<int, array<string, TranslationRecord>> */
    private array $groups = [];

    public function find(ElementType $type, int $elementId): ?TranslationRecord
    {
        if ($elementId <= 0) {
            return null;
        }

        if (!array_key_exists($elementId, $this->records[$type->value] ?? [])) {
            $this->prime($type, [$elementId]);
        }

        return $this->records[$type->value][$elementId] ?? null;
    }

    public function language(ElementType $type, int $elementId): ?string
    {
        return $this->find($type, $elementId)?->language;
    }

    /**
     * @return array<string, TranslationRecord> Keyed by language code, the given element included.
     */
    public function translations(ElementType $type, int $elementId): array
    {
        $record = $this->find($type, $elementId);

        return $record === null ? [] : $this->group($record->groupId);
    }

    /**
     * @return array<string, TranslationRecord>
     */
    public function group(int $groupId): array
    {
        global $wpdb;

        if (!isset($this->groups[$groupId])) {
            $this->groups[$groupId] = [];
            $this->remember($wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE group_id = %d', Tables::translations(), $groupId)));
        }

        return $this->groups[$groupId];
    }

    public function translatedId(ElementType $type, int $elementId, string $language): ?int
    {
        return ($this->translations($type, $elementId)[$language] ?? null)?->elementId;
    }

    public function original(ElementType $type, int $elementId): ?TranslationRecord
    {
        foreach ($this->translations($type, $elementId) as $record) {
            if ($record->isOriginal()) {
                return $record;
            }
        }

        return null;
    }

    /**
     * Loads whole translation groups of the given elements with one query.
     *
     * @param array<int> $elementIds
     */
    public function prime(ElementType $type, array $elementIds): void
    {
        global $wpdb;

        $missing = array_values(array_diff(
            array_unique(array_filter(array_map('intval', $elementIds))),
            array_keys($this->records[$type->value] ?? [])
        ));

        foreach (array_chunk($missing, self::CHUNK) as $ids) {
            foreach ($ids as $id) {
                $this->records[$type->value][$id] = null;
            }

            $placeholders = implode(',', array_fill(0, count($ids), '%d'));
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Only generated %d placeholders are interpolated.
            $this->remember($wpdb->get_results($wpdb->prepare(
                "SELECT related.* FROM %i AS element
                INNER JOIN %i AS related ON related.group_id = element.group_id
                WHERE element.element_type = %s AND element.element_id IN ({$placeholders})",
                Tables::translations(),
                Tables::translations(),
                $type->value,
                ...$ids
            )));
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
        }
    }

    /**
     * Assigns a language to an element and optionally joins it to an existing translation group.
     */
    public function save(ElementType $type, string $subtype, int $elementId, string $language, ?int $groupId = null, ?string $sourceLanguage = null): void
    {
        global $wpdb;

        $current = $this->find($type, $elementId);
        $groupId ??= $current !== null ? $current->groupId : $this->nextGroupId();
        $occupant = $this->group($groupId)[$language] ?? null;

        if ($occupant !== null && $occupant->elementId !== $elementId) {
            $this->detach($occupant);
        }

        $data = [
            'element_type' => $type->value,
            'subtype' => $subtype,
            'element_id' => $elementId,
            'group_id' => $groupId,
            'language' => $language,
            'source_language' => $sourceLanguage,
        ];

        if ($current === null) {
            $wpdb->insert(Tables::translations(), $data);
        } else {
            $wpdb->update(Tables::translations(), $data, ['translation_id' => $current->id]);
        }

        $this->forget();

        do_action('docklingua_translation_saved', $type->value, $elementId, $language, $groupId);
    }

    public function delete(ElementType $type, int $elementId): void
    {
        global $wpdb;

        $record = $this->find($type, $elementId);

        if ($record === null) {
            return;
        }

        $wpdb->delete(Tables::translations(), ['translation_id' => $record->id]);
        $this->forget();

        if ($record->isOriginal()) {
            $this->promoteNewOriginal($record->groupId);
        }
    }

    public function markOutdated(int $groupId, bool $outdated, ?string $language = null): void
    {
        global $wpdb;

        $where = ['group_id' => $groupId] + ($language === null ? [] : ['language' => $language]);
        $wpdb->update(Tables::translations(), ['needs_update' => (int) $outdated], $where);
        $wpdb->query($wpdb->prepare('UPDATE %i SET needs_update = 0 WHERE group_id = %d AND source_language IS NULL', Tables::translations(), $groupId));

        $this->forget();
    }

    /**
     * @return array<string, array<string, int>> Counts keyed by "type:subtype" and language.
     */
    public function counts(): array
    {
        global $wpdb;

        $counts = [];
        $rows = $wpdb->get_results($wpdb->prepare('SELECT element_type, subtype, language, COUNT(*) AS total FROM %i GROUP BY element_type, subtype, language', Tables::translations()));

        foreach ($rows as $row) {
            $counts["{$row->element_type}:{$row->subtype}"][$row->language] = (int) $row->total;
        }

        return $counts;
    }

    public function forget(): void
    {
        $this->records = [];
        $this->groups = [];
    }

    private function detach(TranslationRecord $record): void
    {
        global $wpdb;

        $wpdb->update(Tables::translations(), ['group_id' => $this->nextGroupId(), 'source_language' => null], ['translation_id' => $record->id]);
    }

    private function promoteNewOriginal(int $groupId): void
    {
        global $wpdb;

        $remaining = $this->group($groupId);

        if ($remaining === []) {
            return;
        }

        $original = reset($remaining);
        $wpdb->query($wpdb->prepare('UPDATE %i SET source_language = %s WHERE group_id = %d', Tables::translations(), $original->language, $groupId));
        $wpdb->query($wpdb->prepare('UPDATE %i SET source_language = NULL, needs_update = 0 WHERE translation_id = %d', Tables::translations(), $original->id));
        $this->forget();
    }

    private function nextGroupId(): int
    {
        global $wpdb;

        return 1 + (int) $wpdb->get_var($wpdb->prepare('SELECT MAX(group_id) FROM %i', Tables::translations()));
    }

    /**
     * @param list<object>|null $rows
     */
    private function remember(?array $rows): void
    {
        foreach ($rows ?? [] as $row) {
            $record = TranslationRecord::fromRow($row);
            $this->records[$record->type->value][$record->elementId] = $record;
            $this->groups[$record->groupId][$record->language] = $record;
        }
    }
}
