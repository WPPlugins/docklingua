<?php

declare(strict_types=1);

namespace DockLingua\Compat\Polylang;

use DockLingua\Language\LanguageContext;
use DockLingua\Query\PostQueryFilter;
use DockLingua\Support\Module;
use DockLingua\Support\Request;
use WP_Query;

defined('ABSPATH') || exit;

/**
 * Queries behave as Polylang runs them: the lang argument chooses the language, and pages show posts of their own
 * language also to code that turns the query filters off.
 */
final class PolylangQueries implements Module
{
    public function __construct(
        private readonly PostQueryFilter $filter,
        private readonly Request $request,
    ) {
    }

    public function register(): void
    {
        add_action('parse_query', $this->readPostLanguage(...), 1);
        add_filter('get_terms_args', $this->readTermLanguage(...), 1);
        add_filter('posts_pre_query', $this->narrowUnfiltered(...), 10, 2);
        add_filter('woocommerce_get_wp_query_args', $this->keepShopLanguage(...), 10, 2);
        add_filter('woocommerce_variable_children_args', $this->allVariations(...));
    }

    public function readPostLanguage(WP_Query $query): void
    {
        if (isset($query->query_vars['lang'])) {
            foreach ($this->languageVars($query->query_vars['lang']) as $name => $value) {
                $query->set($name, $value);
            }
        }
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function readTermLanguage(array $arguments): array
    {
        return isset($arguments['lang']) ? $this->languageVars($arguments['lang']) + $arguments : $arguments;
    }

    /**
     * WooCommerce drops empty arguments, so an empty language would mean the current one.
     *
     * @param array<string, mixed> $queryArgs
     * @param array<string, mixed> $shopArgs
     * @return array<string, mixed>
     */
    public function keepShopLanguage(array $queryArgs, array $shopArgs): array
    {
        return isset($shopArgs['lang']) && !isset($queryArgs['lang']) ? ['lang' => $shopArgs['lang']] + $queryArgs : $queryArgs;
    }

    /**
     * A product keeps its variations whichever language the page is in.
     *
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function allVariations(array $arguments): array
    {
        return [PostQueryFilter::SKIP => true] + $arguments;
    }

    /**
     * WordPress builds the query of code that turns the filters off without them, so the language goes into the
     * finished query. Menu items have no language in Polylang: the menu of each language chooses them.
     */
    public function narrowUnfiltered(mixed $posts, WP_Query $query): mixed
    {
        if (
            $posts !== null
            || !$query->get('suppress_filters')
            || in_array('nav_menu_item', (array) $query->get('post_type'), true)
            || !$this->request->isVisitorFacing()
        ) {
            return $posts;
        }

        $join = $this->filter->filterJoin('', $query);

        if ($join === '' || preg_match('/\sWHERE 1=1\s/', $query->request, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return $posts;
        }

        $query->request = substr_replace($query->request, $join . ' WHERE 1=1 ' . $this->filter->filterWhere('', $query) . ' ', $match[0][1], strlen($match[0][0]));

        return $posts;
    }

    /**
     * Polylang reads an empty language as every language. Languages hidden from visitors stay hidden.
     *
     * @return array<string, mixed>
     */
    private function languageVars(mixed $lang): array
    {
        if ($lang === '') {
            return [PostQueryFilter::LANGUAGE => LanguageContext::ALL];
        }

        return is_string($lang) && !str_contains($lang, ',') ? [PostQueryFilter::LANGUAGE => $lang] : [];
    }
}
