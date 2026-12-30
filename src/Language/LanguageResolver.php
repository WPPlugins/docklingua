<?php

declare(strict_types=1);

namespace DockLingua\Language;

use DockLingua\Database\ElementType;
use DockLingua\Database\TranslationRepository;
use DockLingua\Settings\Settings;
use DockLingua\Support\Request;
use DockLingua\Url\UrlConverter;

defined('ABSPATH') || exit;

/**
 * Detects the language of the request. Pages depend on the URL only, which keeps them safe for full page caches.
 */
final class LanguageResolver
{
    public const FRONT_COOKIE = 'docklingua_language';
    public const ADMIN_COOKIE = 'docklingua_admin_language';

    public function __construct(
        private readonly LanguageRepository $languages,
        private readonly UrlConverter $urls,
        private readonly TranslationRepository $translations,
        private readonly Settings $settings,
        private readonly Request $request,
    ) {
    }

    public function resolve(): string
    {
        $candidates = match (true) {
            $this->request->isRest() => $this->restCandidates(),
            $this->request->isFrontAjax() => $this->visitorCandidates(),
            is_admin() => $this->adminCandidates(),
            default => $this->frontCandidates(),
        };

        foreach ($candidates as $candidate) {
            if ($candidate !== null && ($this->languages->has($candidate) || ($candidate === LanguageContext::ALL && $this->mayUseAll()))) {
                return $candidate;
            }
        }

        return $this->languages->default();
    }

    /**
     * AJAX requests of the admin area are open to everyone, unlike its screens. REST requests of code written for
     * Polylang expect content of every language when they name none.
     */
    private function mayUseAll(): bool
    {
        return ($this->request->isAdminScreen() && (!$this->request->isAjax() || current_user_can('edit_posts')))
            || ($this->request->isRest() && $this->settings->enabled('polylang_api'));
    }

    /**
     * @return iterable<string|null>
     */
    private function frontCandidates(): iterable
    {
        $preview = (int) ($this->request->param('preview_id') ?: ($this->request->param('preview') !== '' ? $this->request->param('p') : 0));

        yield $preview > 0 ? $this->translations->language(ElementType::Post, $preview) : null;
        yield $this->urls->languageFromPath($this->request->relativePath());
    }

    /**
     * @return iterable<string|null>
     */
    private function visitorCandidates(): iterable
    {
        yield $this->request->param('lang');
        yield $this->urls->languageFromUrl($this->request->referer());
        yield $this->request->cookie(self::FRONT_COOKIE);
    }

    /**
     * @return iterable<string|null>
     */
    private function restCandidates(): iterable
    {
        $fromUrl = $this->urls->languageFromPath($this->request->relativePath());

        yield $fromUrl === $this->languages->default() ? null : $fromUrl;
        yield from str_contains($this->request->referer(), '/wp-admin/') ? $this->adminCandidates() : $this->visitorCandidates();
        yield LanguageContext::ALL;
    }

    /**
     * @return iterable<string|null>
     */
    private function adminCandidates(): iterable
    {
        yield $this->request->param('lang');
        yield $this->languageOfEditedElement();
        yield $this->request->cookie(self::ADMIN_COOKIE);
    }

    private function languageOfEditedElement(): ?string
    {
        $postId = (int) ($this->request->param('post') ?: $this->request->param('post_ID'));

        if ($postId > 0) {
            return $this->translations->language(ElementType::Post, $postId);
        }

        $termId = (int) $this->request->param('tag_ID');

        return $termId > 0 ? $this->translations->language(ElementType::Term, $termId) : null;
    }
}
