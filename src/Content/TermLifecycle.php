<?php

declare(strict_types=1);

namespace DockLingua\Content;

use DockLingua\Database\ElementType;
use DockLingua\Database\TranslationRepository;
use DockLingua\Language\LanguageContext;
use DockLingua\Query\TermQueryFilter;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Support\Module;
use WP_Term;

defined('ABSPATH') || exit;

/**
 * Gives every new term a language and keeps the hierarchy and shared fields of translations the same.
 */
final class TermLifecycle implements Module
{
    private bool $running = false;

    public function __construct(
        private readonly TranslationRepository $translations,
        private readonly ElementTranslator $elements,
        private readonly FieldCopier $fields,
        private readonly LanguageContext $context,
        private readonly ContentPolicy $policy,
        private readonly TermQueryFilter $query,
    ) {
    }

    public function register(): void
    {
        add_action('created_term', $this->assignLanguage(...), 1, 3);
        add_action('delete_term', fn (int $termId) => $this->translations->delete(ElementType::Term, $termId));
        add_action('saved_term', $this->synchronize(...), 999, 3);
    }

    public function assignLanguage(int $termId, int $termTaxonomyId, string $taxonomy): void
    {
        if ($this->policy->isTaxonomyTranslatable($taxonomy) && $this->translations->find(ElementType::Term, $termId) === null) {
            $this->translations->save(ElementType::Term, $taxonomy, $termId, $this->context->currentOrDefault());
        }
    }

    public function synchronize(int $termId, int $termTaxonomyId, string $taxonomy): void
    {
        if ($this->running || $taxonomy === 'nav_menu' || !$this->translations->find(ElementType::Term, $termId)?->isOriginal()) {
            return;
        }

        $this->running = true;
        $source = $this->query->withoutAdjusting(static fn (): mixed => get_term($termId, $taxonomy));

        foreach ($this->translations->translations(ElementType::Term, $termId) as $language => $record) {
            if ($record->elementId !== $termId && $source instanceof WP_Term) {
                $parent = $source->parent > 0 ? (int) $this->elements->term($source->parent, (string) $language) : 0;
                wp_update_term($record->elementId, $taxonomy, ['parent' => $parent]);
                $this->fields->synchronize(ElementType::Term, $termId, $record->elementId, (string) $language);
            }
        }

        $this->running = false;
    }
}
