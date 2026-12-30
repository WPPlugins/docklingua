<?php

declare(strict_types=1);

namespace DockLingua\Content;

use DockLingua\Database\ElementType;
use DockLingua\Settings\FieldPolicy;
use DockLingua\Settings\FieldRule;

defined('ABSPATH') || exit;

/**
 * Copies custom fields of an original to its translation.
 */
final class FieldCopier
{
    /** Describes the editing session or the translation itself, so it never moves between posts. */
    private const PRIVATE_FIELDS = ['_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug', ElementMeta::DUPLICATE_OF];

    /** WordPress fields that need a rule even when nobody configured one. */
    private const DEFAULT_RULES = [
        '_thumbnail_id' => FieldRule::CopyOnce,
        '_wp_attached_file' => FieldRule::Copy,
        '_wp_attachment_metadata' => FieldRule::Copy,
        '_wp_attachment_backup_sizes' => FieldRule::Copy,
        '_wp_attachment_image_alt' => FieldRule::CopyOnce,
    ];

    public function __construct(
        private readonly FieldPolicy $policy,
        private readonly ElementTranslator $elements,
    ) {
    }

    /**
     * Refreshes fields that are always the same in every language.
     */
    public function synchronize(ElementType $type, int $sourceId, int $targetId, string $language): void
    {
        $this->copy($type, $sourceId, $targetId, $language, static fn (FieldRule $rule): bool => $rule === FieldRule::Copy);
    }

    /**
     * Fills a new translation with everything that is copied or waits for a translation.
     */
    public function initialize(ElementType $type, int $sourceId, int $targetId, string $language): void
    {
        $this->copy($type, $sourceId, $targetId, $language, static fn (FieldRule $rule): bool => $rule !== FieldRule::Ignore);
    }

    /**
     * Makes all fields the same, for translations kept as plain copies.
     */
    public function mirror(ElementType $type, int $sourceId, int $targetId, string $language): void
    {
        $this->copy($type, $sourceId, $targetId, $language, static fn (): bool => true);
    }

    /**
     * @param callable(FieldRule): bool $accepts
     */
    private function copy(ElementType $type, int $sourceId, int $targetId, string $language, callable $accepts): void
    {
        $source = (array) get_metadata($type->value, $sourceId);
        $target = (array) get_metadata($type->value, $targetId);

        foreach (array_diff(array_keys($source + $target), self::PRIVATE_FIELDS) as $key) {
            $key = (string) $key;
            $rule = $this->rule($type, $key);

            if ($accepts($rule)) {
                $this->replace($type, $targetId, $key, $this->translateValues($type, $sourceId, $key, (array) ($source[$key] ?? []), $language), (array) ($target[$key] ?? []));
            }
        }
    }

    private function rule(ElementType $type, string $key): FieldRule
    {
        $rule = $type === ElementType::Term ? $this->policy->termField($key) : $this->policy->postField($key);

        return $rule === FieldRule::Ignore ? self::DEFAULT_RULES[$key] ?? $rule : $rule;
    }

    /**
     * @param array<string> $rawValues
     * @return list<mixed>
     */
    private function translateValues(ElementType $type, int $sourceId, string $key, array $rawValues, string $language): array
    {
        return array_values(array_map(function (string $raw) use ($type, $sourceId, $key, $language): mixed {
            $value = maybe_unserialize($raw);

            if ($key === '_thumbnail_id') {
                $value = (string) $this->elements->postOrSelf((int) $value, $language);
            }

            /**
             * Lets integrations replace ids of posts and terms with ids of their translations.
             *
             * @param mixed $value
             */
            return apply_filters('docklingua_copied_field', $value, $key, $type->value, $sourceId, $language);
        }, $rawValues));
    }

    /**
     * @param list<mixed> $values
     * @param array<string> $current
     */
    private function replace(ElementType $type, int $targetId, string $key, array $values, array $current): void
    {
        if (array_map('maybe_serialize', $values) === array_values($current)) {
            return;
        }

        delete_metadata($type->value, $targetId, $key);

        foreach ($values as $value) {
            add_metadata($type->value, $targetId, $key, wp_slash($value));
        }
    }
}
