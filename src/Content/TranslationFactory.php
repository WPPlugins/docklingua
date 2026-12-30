<?php

declare(strict_types=1);

namespace DockLingua\Content;

use DockLingua\Database\ElementType;
use DockLingua\Database\TranslationRecord;
use DockLingua\Database\TranslationRepository;
use DockLingua\Language\LanguageContext;
use WP_Error;
use WP_Post;
use WP_Term;

defined('ABSPATH') || exit;

/**
 * Creates translations of posts and terms.
 */
final class TranslationFactory
{
    private const COPIED_PROPERTIES = [
        'post_title', 'post_content', 'post_excerpt', 'post_type', 'post_author', 'post_password', 'comment_status', 'ping_status', 'menu_order', 'post_mime_type',
    ];

    public function __construct(
        private readonly TranslationRepository $translations,
        private readonly ElementTranslator $elements,
        private readonly PostSynchronizer $synchronizer,
        private readonly FieldCopier $fields,
        private readonly LanguageContext $context,
    ) {
    }

    /**
     * Creates a draft with the content of the original, ready to be translated. Returns the existing translation if there is one.
     */
    public function post(WP_Post $source, string $language, ?string $status = null): int|WP_Error
    {
        $existing = $this->translations->translatedId(ElementType::Post, $source->ID, $language);

        if ($existing !== null && get_post($existing) instanceof WP_Post) {
            return $existing;
        }

        $record = $this->recordOf(ElementType::Post, $source->post_type, $source->ID);
        $data = array_intersect_key($source->to_array(), array_flip(self::COPIED_PROPERTIES));
        $data['post_status'] = $status ?? ($source->post_type === 'attachment' ? 'inherit' : 'draft');
        $data['post_parent'] = $source->post_parent > 0 ? (int) $this->elements->post($source->post_parent, $language) : 0;

        $id = $this->context->within($language, static fn (): int|WP_Error => wp_insert_post(wp_slash($data), true));

        if ($id instanceof WP_Error) {
            return $id;
        }

        $this->translations->save(ElementType::Post, $source->post_type, $id, $language, $record->groupId, $this->originalLanguage($record));
        $this->fields->initialize(ElementType::Post, $source->ID, $id, $language);
        $this->synchronizer->copyTerms($source->ID, $id, $language);
        clean_post_cache($id);

        do_action('docklingua_translation_created', $id, $source->ID, $language);

        return $id;
    }

    public function term(WP_Term $source, string $language, string $name, string $slug = ''): int|WP_Error
    {
        $record = $this->recordOf(ElementType::Term, $source->taxonomy, $source->term_id);
        $arguments = [
            'slug' => $slug !== '' ? $slug : sanitize_title($name . ($name === $source->name ? '-' . $language : '')),
            'parent' => $source->parent > 0 ? (int) $this->elements->term($source->parent, $language) : 0,
        ];

        $created = $this->context->within($language, static fn (): array|WP_Error => wp_insert_term(wp_slash($name), $source->taxonomy, $arguments));

        if ($created instanceof WP_Error) {
            return $created;
        }

        $id = (int) $created['term_id'];
        $this->translations->save(ElementType::Term, $source->taxonomy, $id, $language, $record->groupId, $this->originalLanguage($record));
        $this->fields->initialize(ElementType::Term, $source->term_id, $id, $language);

        return $id;
    }

    /**
     * Content from before the plugin was installed has no record yet and counts as written in the default language.
     */
    private function recordOf(ElementType $type, string $subtype, int $id): TranslationRecord
    {
        if ($this->translations->find($type, $id) === null) {
            $this->translations->save($type, $subtype, $id, $this->context->default());
        }

        return $this->translations->find($type, $id);
    }

    private function originalLanguage(TranslationRecord $record): string
    {
        return $record->sourceLanguage ?? $record->language;
    }
}
