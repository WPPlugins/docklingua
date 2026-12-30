<?php

declare(strict_types=1);

namespace DockLingua\Content;

use DockLingua\Database\ElementType;
use DockLingua\Database\TranslationRepository;
use DockLingua\Language\LanguageContext;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Settings\TranslationMode;

defined('ABSPATH') || exit;

/**
 * Maps post and term ids between languages.
 */
final class ElementTranslator
{
    private const PUBLIC_STATUSES = ['publish', 'inherit'];

    public function __construct(
        private readonly TranslationRepository $translations,
        private readonly LanguageContext $context,
        private readonly ContentPolicy $policy,
    ) {
    }

    public function post(int $postId, ?string $language = null): ?int
    {
        return $this->translations->translatedId(ElementType::Post, $postId, $language ?? $this->context->currentOrDefault());
    }

    /**
     * Translation that the current user can see.
     */
    public function publicPost(int $postId, ?string $language = null): ?int
    {
        $translated = $this->post($postId, $language);

        if ($translated === null) {
            return null;
        }

        $status = get_post_status($translated);
        $isVisible = in_array($status, self::PUBLIC_STATUSES, true) || ($status === 'private' && current_user_can('read_post', $translated));

        return $isVisible ? $translated : null;
    }

    public function term(int $termId, ?string $language = null): ?int
    {
        return $this->translations->translatedId(ElementType::Term, $termId, $language ?? $this->context->currentOrDefault());
    }

    public function postOrSelf(int $postId, ?string $language = null): int
    {
        return $this->post($postId, $language) ?? $postId;
    }

    public function termOrSelf(int $termId, ?string $language = null): int
    {
        return $this->term($termId, $language) ?? $termId;
    }

    public function originalPost(int $postId): int
    {
        return $this->translations->original(ElementType::Post, $postId)?->elementId ?? $postId;
    }

    public function originalTerm(int $termId): int
    {
        return $this->translations->original(ElementType::Term, $termId)?->elementId ?? $termId;
    }

    public function postLanguage(int $postId): ?string
    {
        return $this->translations->language(ElementType::Post, $postId);
    }

    public function termLanguage(int $termId): ?string
    {
        return $this->translations->language(ElementType::Term, $termId);
    }

    /**
     * Whether an original without a translation is shown in other languages.
     */
    public function postFallsBack(int $postId): bool
    {
        return $this->policy->postTypeMode((string) get_post_type($postId)) === TranslationMode::Fallback
            && $this->postLanguage($postId) === $this->context->default();
    }

    /**
     * @param array<mixed> $ids
     * @return list<int>
     */
    public function postsOrSelf(array $ids): array
    {
        $ids = array_map('intval', $ids);
        $this->translations->prime(ElementType::Post, $ids);

        return array_values(array_unique(array_map(fn (int $id): int => $this->postOrSelf($id), $ids)));
    }

    /**
     * @param array<mixed> $ids
     * @return list<int>
     */
    public function termsOrSelf(array $ids): array
    {
        $ids = array_map('intval', $ids);
        $this->translations->prime(ElementType::Term, array_map('abs', $ids));

        return array_values(array_unique(array_map(
            fn (int $id): int => $id < 0 ? -$this->termOrSelf(-$id) : $this->termOrSelf($id),
            $ids
        )));
    }
}
