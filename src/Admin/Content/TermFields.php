<?php

declare(strict_types=1);

namespace DockLingua\Admin\Content;

use DockLingua\Content\TranslationFactory;
use DockLingua\Database\ElementType;
use DockLingua\Database\TranslationRepository;
use DockLingua\Language\LanguageRepository;
use DockLingua\Query\TermQueryFilter;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Support\Module;
use WP_Taxonomy;
use WP_Term;

defined('ABSPATH') || exit;

/**
 * Lets editors name a category or a tag in other languages on its edit screen.
 */
final class TermFields implements Module
{
    private const NONCE = 'docklingua_term';

    private bool $saving = false;

    public function __construct(
        private readonly TranslationRepository $translations,
        private readonly LanguageRepository $languages,
        private readonly TranslationFactory $factory,
        private readonly ContentPolicy $policy,
        private readonly TermQueryFilter $query,
    ) {
    }

    public function register(): void
    {
        add_action('admin_init', function (): void {
            foreach (array_diff($this->policy->taxonomies(), ['nav_menu']) as $taxonomy) {
                add_action("{$taxonomy}_edit_form_fields", $this->render(...), 20);
                add_action("edited_{$taxonomy}", fn (int $termId) => $this->save($termId, $taxonomy), 20);
            }
        });
    }

    public function render(WP_Term $term): void
    {
        $group = $this->translations->translations(ElementType::Term, $term->term_id);
        $own = $this->translations->language(ElementType::Term, $term->term_id) ?? $this->languages->default();

        printf('<tr class="form-field" id="docklingua-translations"><th scope="row">%s</th><td>', esc_html__('Translations', 'docklingua'));
        wp_nonce_field(self::NONCE . $term->term_id, self::NONCE, false);

        foreach ($this->languages->all() as $code => $language) {
            if ((string) $code === $own) {
                continue;
            }

            $translated = isset($group[$code]) ? $this->find($group[$code]->elementId, $term->taxonomy) : null;

            if ($translated !== null) {
                printf('<p>%s: <a href="%s">%s</a></p>', esc_html($language->nativeName), esc_url(add_query_arg('lang', $code, (string) get_edit_term_link($translated))), esc_html($translated->name));
            } else {
                printf('<p><label for="docklingua-term-%1$s">%2$s</label><input type="text" id="docklingua-term-%1$s" name="docklingua_terms[%1$s]" value=""></p>', esc_attr((string) $code), esc_html(sprintf(
                    /* translators: %s: name of a language. */
                    __('Name in %s', 'docklingua'),
                    $language->nativeName
                )));
            }
        }

        echo '</td></tr>';
    }

    private function save(int $termId, string $taxonomy): void
    {
        if (!isset($_POST[self::NONCE]) || !wp_verify_nonce(sanitize_key(wp_unslash($_POST[self::NONCE])), self::NONCE . $termId)) {
            return;
        }

        if (!$this->mayCreateTranslations($termId, $taxonomy)) {
            return;
        }

        $term = $this->find($termId, $taxonomy);

        if ($this->saving || $term === null) {
            return;
        }

        $this->saving = true;
        $names = isset($_POST['docklingua_terms']) ? array_map('sanitize_text_field', (array) wp_unslash($_POST['docklingua_terms'])) : [];
        $existing = $this->translations->translations(ElementType::Term, $termId);

        foreach (array_diff_key(array_filter($names), $existing) as $language => $name) {
            if ($this->languages->has((string) $language)) {
                $this->factory->term($term, (string) $language, $name);
            }
        }

        $this->saving = false;
    }

    /**
     * Saving the names creates terms, so the user needs the rights to edit this term and to manage and edit terms of
     * the taxonomy.
     */
    private function mayCreateTranslations(int $termId, string $taxonomy): bool
    {
        $object = get_taxonomy($taxonomy);

        return $object instanceof WP_Taxonomy
            && current_user_can('edit_term', $termId)
            && current_user_can($object->cap->manage_terms)
            && current_user_can($object->cap->edit_terms);
    }

    private function find(int $termId, string $taxonomy): ?WP_Term
    {
        $term = $this->query->withoutAdjusting(static fn (): mixed => get_term($termId, $taxonomy));

        return $term instanceof WP_Term ? $term : null;
    }
}
