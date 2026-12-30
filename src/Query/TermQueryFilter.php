<?php

declare(strict_types=1);

namespace DockLingua\Query;

use DockLingua\Content\ElementTranslator;
use DockLingua\Database\ElementType;
use DockLingua\Database\TranslationRepository;
use DockLingua\Language\LanguageContext;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Settings\Settings;
use DockLingua\Settings\TranslationMode;
use DockLingua\Support\Module;
use DockLingua\Support\Request;
use WP_Term;
use WP_Term_Query;

defined('ABSPATH') || exit;

/**
 * Limits term queries to the current language and swaps terms for their translations on the front end.
 */
final class TermQueryFilter implements Module
{
    private const ID_ARGUMENTS = ['include', 'exclude', 'exclude_tree', 'child_of', 'parent'];

    private bool $adjusting = true;

    public function __construct(
        private readonly LanguageSql $sql,
        private readonly LanguageContext $context,
        private readonly ContentPolicy $policy,
        private readonly ElementTranslator $elements,
        private readonly TranslationRepository $translations,
        private readonly Settings $settings,
        private readonly Request $request,
    ) {
    }

    public function register(): void
    {
        add_filter('get_terms_args', $this->translateArguments(...), 10, 2);
        add_filter('term_exists_default_query_args', $this->findByIdInAnyLanguage(...), 10, 2);
        add_filter('terms_pre_query', $this->resolveLookup(...), 10, 2);
        add_filter('terms_clauses', $this->filterClauses(...), 10, 3);
        add_filter('get_terms', $this->adjustCounts(...), 10, 2);
        add_filter('get_term', $this->translateTerm(...), 1);
        add_filter('option_default_category', $this->translateDefaultTerm(...));
        add_filter('option_default_product_cat', $this->translateDefaultTerm(...));
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function withoutAdjusting(callable $callback): mixed
    {
        $previous = $this->adjusting;
        $this->adjusting = false;

        try {
            return $callback();
        } finally {
            $this->adjusting = $previous;
        }
    }

    /**
     * @param array<string, mixed> $arguments
     * @param list<string>|null $taxonomies
     * @return array<string, mixed>
     */
    public function translateArguments(array $arguments, ?array $taxonomies): array
    {
        if (!$this->request->isVisitorFacing() || $this->context->isDefault() || !$this->appliesTo($arguments, (array) $taxonomies)) {
            return $arguments;
        }

        foreach (self::ID_ARGUMENTS as $name) {
            if (empty($arguments[$name])) {
                continue;
            }

            $ids = $this->elements->termsOrSelf(wp_parse_id_list($arguments[$name]));
            $arguments[$name] = in_array($name, ['child_of', 'parent'], true) ? $ids[0] : $ids;
        }

        return $arguments;
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function findByIdInAnyLanguage(array $arguments, int|string $term): array
    {
        return is_int($term) ? [PostQueryFilter::SKIP => true] + $arguments : $arguments;
    }

    /**
     * Whether terms of this query are swapped for their translations.
     *
     * @param array<string> $taxonomies
     */
    public function isTranslating(array $taxonomies): bool
    {
        return $this->adjusting && $this->request->isVisitorFacing() && $this->translatable($taxonomies) !== [];
    }

    /**
     * Tax queries ask for terms by id or slug and must get exactly those, not their translations. The cached links
     * between posts and terms are shared by all languages, so they need the original terms as well.
     */
    public function resolveLookup(mixed $terms, WP_Term_Query $query): mixed
    {
        $isRelevant = $terms === null
            && ($this->isLookup($query->query_vars) || $this->fillsRelationsCache($query->query_vars))
            && $this->isTranslating((array) $query->query_vars['taxonomy']);

        return $isRelevant ? $this->withoutAdjusting(fn (): mixed => $this->lookUp($query->query_vars)) : $terms;
    }

    /**
     * When terms are not swapped for their translations, terms of different languages may share a slug, as Polylang
     * allows: a lookup by slug then finds the term of the current language first.
     *
     * @param array<string, mixed> $vars
     */
    private function lookUp(array $vars): mixed
    {
        $sharesSlugs = !empty($vars['slug']) && ($vars['fields'] ?? 'all') === 'all' && $this->settings->enabled('follow_content_language');

        if (!$sharesSlugs) {
            return (new WP_Term_Query())->query($vars);
        }

        $terms = (new WP_Term_Query())->query(array_merge($vars, ['number' => 0, 'offset' => '']));

        if (!is_array($terms) || count($terms) < 2) {
            return $terms;
        }

        $this->translations->prime(ElementType::Term, array_map(static fn (WP_Term $term): int => $term->term_id, $terms));
        $current = $this->context->currentOrDefault();
        $own = array_filter($terms, fn (WP_Term $term): bool => $this->elements->termLanguage($term->term_id) === $current);
        $number = (int) ($vars['number'] ?? 0);

        return array_slice(array_values($own + $terms), 0, $number > 0 ? $number : null);
    }

    /**
     * @param array<string, string> $clauses
     * @param list<string>|null $taxonomies
     * @param array<string, mixed> $arguments
     * @return array<string, string>
     */
    public function filterClauses(array $clauses, ?array $taxonomies, array $arguments): array
    {
        return $this->context->withinIfGiven($arguments[PostQueryFilter::LANGUAGE] ?? null, fn (): array => $this->narrowClauses($clauses, (array) $taxonomies, $arguments));
    }

    /**
     * @param array<string, string> $clauses
     * @param list<string> $taxonomies
     * @param array<string, mixed> $arguments
     * @return array<string, string>
     */
    private function narrowClauses(array $clauses, array $taxonomies, array $arguments): array
    {
        $translatable = $this->translatable($taxonomies);

        if (!$this->sql->narrows() || !$this->appliesTo($arguments, $taxonomies)) {
            return $clauses;
        }

        $clauses['join'] .= $this->sql->joinTerms($translatable);
        $clauses['where'] .= $this->sql->whereTerms($translatable);

        if ($this->sql->usesFallback()) {
            $clauses['where'] = str_replace('tt.count > 0', '( tt.count > 0 OR ' . $this->sql->originalTermHasPosts() . ' )', $clauses['where']);
        }

        return $clauses;
    }

    /**
     * Posts shown as a fallback are assigned to the original term only, so its count is closer to the truth.
     *
     * @param list<string>|null $taxonomies
     */
    public function adjustCounts(mixed $terms, ?array $taxonomies): mixed
    {
        if (!is_array($terms) || !$this->sql->usesFallback()) {
            return $terms;
        }

        $this->translations->prime(ElementType::Term, array_map(static fn (mixed $term): int => (int) ($term->term_id ?? 0), $terms));

        foreach ($terms as $term) {
            if (!$term instanceof WP_Term || $this->policy->taxonomyMode($term->taxonomy) !== TranslationMode::Fallback) {
                continue;
            }

            $original = $this->withoutAdjusting(fn (): mixed => get_term($this->elements->originalTerm($term->term_id), $term->taxonomy));

            if ($original instanceof WP_Term) {
                $term->count = max($term->count, $original->count);
            }
        }

        return $terms;
    }

    public function translateTerm(mixed $term): mixed
    {
        if (!$this->adjusting || !$term instanceof WP_Term || !$this->request->isVisitorFacing() || !$this->policy->isTaxonomyTranslatable($term->taxonomy) || $this->settings->enabled('follow_content_language')) {
            return $term;
        }

        $translatedId = $this->elements->term($term->term_id);

        if ($translatedId === null || $translatedId === $term->term_id) {
            return $term;
        }

        $translated = $this->withoutAdjusting(static fn (): mixed => get_term($translatedId, $term->taxonomy));

        if (!$translated instanceof WP_Term) {
            return $term;
        }

        $translated = clone $translated;

        if (isset($term->object_id)) {
            $translated->object_id = $term->object_id;
        }

        return $translated;
    }

    /**
     * The default term matters when content is saved; pages only compare it with terms they already have.
     */
    public function translateDefaultTerm(mixed $termId): mixed
    {
        if ($this->request->isRead() && !is_admin()) {
            return $termId;
        }

        $option = str_replace('option_', '', (string) current_filter());
        $configured = $this->settings->get('default_terms')[$option][$this->context->currentOrDefault()] ?? null;

        return $configured ?? ((int) $termId > 0 ? $this->elements->termOrSelf((int) $termId) : $termId);
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string> $taxonomies
     */
    private function appliesTo(array $arguments, array $taxonomies): bool
    {
        return $this->translatable($taxonomies) !== []
            && !$this->isLookup($arguments)
            && empty($arguments['object_ids'])
            && ($arguments[PostQueryFilter::SKIP] ?? false) !== true;
    }

    /**
     * WordPress looks up single terms (get_term_by(), term_exists(), slugs in tax queries) and term hierarchies in every
     * language; it recognizes them by these arguments only.
     *
     * @param array<string, mixed> $arguments
     */
    private function isLookup(array $arguments): bool
    {
        return ($arguments['get'] ?? '') === 'all' && (($arguments['orderby'] ?? '') === 'none' || ($arguments['fields'] ?? '') === 'id=>parent');
    }

    /**
     * Recognizes update_object_term_cache().
     *
     * @param array<string, mixed> $arguments
     */
    private function fillsRelationsCache(array $arguments): bool
    {
        return ($arguments['fields'] ?? '') === 'all_with_object_id' && ($arguments['update_term_meta_cache'] ?? true) === false;
    }

    /**
     * @param array<string> $taxonomies
     * @return list<string>
     */
    private function translatable(array $taxonomies): array
    {
        return array_values(array_filter(array_map('strval', $taxonomies), $this->policy->isTaxonomyTranslatable(...)));
    }
}
