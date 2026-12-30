<?php

declare(strict_types=1);

namespace DockLingua\Query;

use DockLingua\Database\Tables;
use DockLingua\Language\LanguageContext;
use DockLingua\Language\LanguageRepository;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Settings\TranslationMode;
use DockLingua\Support\Request;

defined('ABSPATH') || exit;

/**
 * SQL fragments that narrow queries down to the current language.
 *
 * Text columns of WordPress and DockLingua tables are never compared with each other, as their collations may differ.
 */
final class LanguageSql
{
    public function __construct(
        private readonly LanguageContext $context,
        private readonly LanguageRepository $languages,
        private readonly ContentPolicy $policy,
        private readonly Request $request,
    ) {
    }

    /**
     * Queries are narrowed to the current language, and lists of every language to the languages the user may see.
     */
    public function narrows(): bool
    {
        return !$this->context->isAll() || !$this->languages->seesHidden();
    }

    public function joinPosts(string $postsAlias): string
    {
        global $wpdb;

        return $wpdb->prepare(
            ' LEFT JOIN %i AS docklingua_post ON docklingua_post.element_id = %i.ID AND docklingua_post.element_type = %s ',
            Tables::translations(),
            $postsAlias,
            'post'
        );
    }

    public function wherePosts(string $postsAlias): string
    {
        global $wpdb;

        $types = $this->policy->postTypes();

        if ($types === []) {
            return '';
        }

        if ($this->context->isAll()) {
            return $this->visibleLanguages('docklingua_post', $wpdb->prepare('%i.post_type NOT IN (' . $this->placeholders($types) . ')', $postsAlias, ...$types)); // phpcs:ignore WordPress.DB
        }

        $conditions = [
            $wpdb->prepare('%i.post_type NOT IN (' . $this->placeholders($types) . ')', $postsAlias, ...$types), // phpcs:ignore WordPress.DB
            $wpdb->prepare('docklingua_post.language = %s', $this->context->current()),
        ];

        if ($this->context->isDefault()) {
            $conditions[] = 'docklingua_post.language IS NULL';
        }

        $fallback = $this->usesFallback() ? $this->policy->postTypes(TranslationMode::Fallback) : [];

        if ($fallback !== []) {
            // phpcs:disable WordPress.DB -- Only generated %s placeholders are interpolated.
            $conditions[] = $wpdb->prepare(
                'docklingua_post.language = %s AND %i.post_type IN (' . $this->placeholders($fallback) . ') AND NOT EXISTS (
                    SELECT 1 FROM %i AS docklingua_translated
                    INNER JOIN %i AS docklingua_target ON docklingua_target.ID = docklingua_translated.element_id
                    WHERE docklingua_translated.group_id = docklingua_post.group_id
                        AND docklingua_translated.language = %s
                        AND ( docklingua_target.post_status IN (\'publish\', \'private\') OR ( docklingua_target.post_type = \'attachment\' AND docklingua_target.post_status = \'inherit\' ) )
                )',
                $this->context->default(),
                $postsAlias,
                ...$fallback,
                ...[Tables::translations(), $wpdb->posts, $this->context->current()]
            );
            // phpcs:enable WordPress.DB
        }

        return ' AND ( ( ' . implode(' ) OR ( ', $conditions) . ' ) ) ';
    }

    /**
     * @param list<string> $taxonomies
     */
    public function joinTerms(array $taxonomies): string
    {
        global $wpdb;

        // phpcs:disable WordPress.DB -- Only generated %s placeholders are interpolated.
        return $wpdb->prepare(
            ' LEFT JOIN %i AS docklingua_term ON docklingua_term.element_id = t.term_id AND docklingua_term.element_type = %s AND docklingua_term.subtype IN (' . $this->placeholders($taxonomies) . ') ',
            Tables::translations(),
            'term',
            ...$taxonomies
        );
        // phpcs:enable WordPress.DB
    }

    /**
     * @param list<string> $taxonomies Translatable taxonomies of the query.
     */
    public function whereTerms(array $taxonomies): string
    {
        global $wpdb;

        if ($this->context->isAll()) {
            return $this->visibleLanguages('docklingua_term', $wpdb->prepare('tt.taxonomy NOT IN (' . $this->placeholders($taxonomies) . ')', ...$taxonomies)); // phpcs:ignore WordPress.DB
        }

        $conditions = [
            $wpdb->prepare('tt.taxonomy NOT IN (' . $this->placeholders($taxonomies) . ')', ...$taxonomies), // phpcs:ignore WordPress.DB
            $wpdb->prepare('docklingua_term.language = %s', $this->context->current()),
        ];

        if ($this->context->isDefault()) {
            $conditions[] = 'docklingua_term.language IS NULL';
        }

        $fallback = $this->usesFallback() ? array_values(array_intersect($taxonomies, $this->policy->taxonomies(TranslationMode::Fallback))) : [];

        if ($fallback !== []) {
            // phpcs:disable WordPress.DB -- Only generated %s placeholders are interpolated.
            $conditions[] = $wpdb->prepare(
                'docklingua_term.language = %s AND tt.taxonomy IN (' . $this->placeholders($fallback) . ') AND NOT EXISTS (
                    SELECT 1 FROM %i AS docklingua_translated
                    WHERE docklingua_translated.group_id = docklingua_term.group_id AND docklingua_translated.language = %s
                )',
                $this->context->default(),
                ...$fallback,
                ...[Tables::translations(), $this->context->current()]
            );
            // phpcs:enable WordPress.DB
        }

        return ' AND ( ( ' . implode(' ) OR ( ', $conditions) . ' ) ) ';
    }

    /**
     * Condition that is true when the original of a fallback term has posts.
     */
    public function originalTermHasPosts(): string
    {
        global $wpdb;

        return $wpdb->prepare(
            'EXISTS (
                SELECT 1 FROM %i AS docklingua_original
                INNER JOIN %i AS docklingua_original_tt ON docklingua_original_tt.term_id = docklingua_original.element_id
                WHERE docklingua_original.group_id = docklingua_term.group_id AND docklingua_original.language = %s AND docklingua_original_tt.count > 0
            )',
            Tables::translations(),
            $wpdb->term_taxonomy,
            $this->context->default()
        );
    }

    public function usesFallback(): bool
    {
        return !$this->context->isDefault() && !$this->context->isAll() && ($this->request->isVisitorFacing() || $this->request->isRest());
    }

    /**
     * Content of hidden and removed languages stays out of lists of every language.
     */
    private function visibleLanguages(string $alias, string $untranslated): string
    {
        global $wpdb;

        $codes = $this->languages->codes();
        $conditions = [$untranslated, "{$alias}.language IS NULL"];

        if ($codes !== []) {
            $conditions[] = $wpdb->prepare("{$alias}.language IN (" . $this->placeholders($codes) . ')', ...$codes); // phpcs:ignore WordPress.DB -- The alias is a constant of this class.
        }

        return ' AND ( ( ' . implode(' ) OR ( ', $conditions) . ' ) ) ';
    }

    /**
     * @param array<mixed> $values
     */
    private function placeholders(array $values): string
    {
        return implode(',', array_fill(0, count($values), '%s'));
    }
}
