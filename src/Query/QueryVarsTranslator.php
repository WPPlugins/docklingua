<?php

declare(strict_types=1);

namespace DockLingua\Query;

use DockLingua\Content\ElementTranslator;
use DockLingua\Language\LanguageContext;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Settings\TranslationMode;
use DockLingua\Support\Module;
use DockLingua\Support\Request;
use WP_Query;
use WP_Term;

defined('ABSPATH') || exit;

/**
 * Lets templates keep using ids of the default language: queries made on translated pages get the translated ids.
 */
final class QueryVarsTranslator implements Module
{
    private const POST_LISTS = ['post__in', 'post__not_in', 'post_parent__in'];
    private const TERM_LISTS = ['category__in', 'category__not_in', 'category__and', 'tag__in', 'tag__not_in', 'tag__and'];
    private const TERM_IDS = ['tag_id'];

    public function __construct(
        private readonly ElementTranslator $elements,
        private readonly LanguageContext $context,
        private readonly ContentPolicy $policy,
        private readonly Request $request,
    ) {
    }

    public function register(): void
    {
        add_action('parse_query', $this->translateVars(...));
        add_action('parse_tax_query', $this->translateTaxQuery(...));
    }

    public function translateVars(WP_Query $query): void
    {
        if (!$this->applies($query)) {
            return;
        }

        foreach (['p', 'page_id'] as $var) {
            $id = (int) $query->get($var);

            if ($id > 0) {
                $query->set($var, $this->elements->publicPost($id) ?? $id);
            }
        }

        foreach (self::POST_LISTS as $var) {
            $ids = $query->get($var);

            if (is_array($ids) && $ids !== []) {
                $query->set($var, $this->elements->postsOrSelf($ids));
            }
        }

        $parent = $query->get('post_parent');

        if (is_numeric($parent) && (int) $parent > 0 && $query->get('post_type') !== 'attachment') {
            $query->set('post_parent', $this->elements->postOrSelf((int) $parent));
        }

        foreach (self::TERM_LISTS as $var) {
            $ids = $query->get($var);

            if (is_array($ids) && $ids !== []) {
                $query->set($var, $this->elements->termsOrSelf($ids));
            }
        }

        foreach (self::TERM_IDS as $var) {
            if ((int) $query->get($var) > 0) {
                $query->set($var, $this->elements->termOrSelf((int) $query->get($var)));
            }
        }
    }

    /**
     * Categories shown with a fallback match posts of both the translated and the original term.
     */
    public function translateTaxQuery(WP_Query $query): void
    {
        if (!$this->applies($query) || $query->get('suppress_filters') || !is_object($query->tax_query ?? null)) {
            return;
        }

        $query->tax_query->queries = $this->translateClauses($query->tax_query->queries);
    }

    /**
     * @param array<mixed> $clauses
     * @return array<mixed>
     */
    private function translateClauses(array $clauses): array
    {
        foreach ($clauses as $key => $clause) {
            if (!is_array($clause)) {
                continue;
            }

            if (!isset($clause['taxonomy'])) {
                $clauses[$key] = $this->translateClauses($clause);
                continue;
            }

            if ($this->policy->isTaxonomyTranslatable((string) $clause['taxonomy']) && !empty($clause['terms'])) {
                $clauses[$key] = $this->translateClause($clause);
            }
        }

        return $clauses;
    }

    /**
     * @param array<string, mixed> $clause
     * @return array<string, mixed>
     */
    private function translateClause(array $clause): array
    {
        $taxonomy = (string) $clause['taxonomy'];
        $ids = [];

        foreach ((array) $clause['terms'] as $value) {
            $term = $this->findTerm($value, (string) ($clause['field'] ?? 'term_id'), $taxonomy);

            if ($term === null) {
                return $clause;
            }

            $ids[] = $this->elements->termOrSelf($term);

            if ($this->policy->taxonomyMode($taxonomy) === TranslationMode::Fallback) {
                $ids[] = $this->elements->originalTerm($term);
            }
        }

        $clause['field'] = 'term_id';
        $clause['terms'] = array_values(array_unique($ids));

        return $clause;
    }

    private function findTerm(mixed $value, string $field, string $taxonomy): ?int
    {
        if (in_array($field, ['term_id', 'id', 'ID'], true)) {
            return (int) $value;
        }

        $term = get_term_by($field, $value, $taxonomy);

        return $term instanceof WP_Term ? $term->term_id : null;
    }

    private function applies(WP_Query $query): bool
    {
        return $this->request->isVisitorFacing() && !$this->context->isDefault() && $query->get(PostQueryFilter::SKIP) !== true;
    }
}
