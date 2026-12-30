<?php

declare(strict_types=1);

namespace DockLingua\Integrations;

use DockLingua\Query\LanguageSql;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Support\Module;
use DockLingua\Support\Request;

defined('ABSPATH') || exit;

/**
 * Shows the filter set of the current language where Filter Everything looks for sets shared by many pages. It reads
 * the language itself only from WPML or Polylang Pro, in a query of its own.
 */
final class FilterEverything implements Module
{
    public function __construct(
        private readonly LanguageSql $sql,
        private readonly ContentPolicy $policy,
        private readonly Request $request,
    ) {
    }

    public function register(): void
    {
        if ($this->request->isVisitorFacing() && $this->policy->isPostTypeTranslatable((string) FLRT_FILTERS_SET_POST_TYPE)) {
            add_filter('query', $this->narrowSharedSets(...));
        }
    }

    public function narrowSharedSets(mixed $query): mixed
    {
        global $wpdb;

        $head = "SELECT {$wpdb->posts}.ID,{$wpdb->posts}.post_content,{$wpdb->posts}.post_excerpt,{$wpdb->posts}.post_name FROM {$wpdb->posts} ";

        if (
            !is_string($query)
            || !str_starts_with($query, $head)
            || !str_contains($query, "{$wpdb->posts}.post_type = '" . FLRT_FILTERS_SET_POST_TYPE . "'")
            || preg_match("/___-1'|'common___/", $query) !== 1
            || !$this->sql->narrows()
        ) {
            return $query;
        }

        $where = strpos($query, ' WHERE 1=1 ');

        return $where === false ? $query : substr_replace(
            $query,
            $this->sql->joinPosts($wpdb->posts) . ' WHERE 1=1 ' . $this->sql->wherePosts($wpdb->posts) . ' ',
            $where,
            strlen(' WHERE 1=1 ')
        );
    }
}
