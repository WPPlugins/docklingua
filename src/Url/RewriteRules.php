<?php

declare(strict_types=1);

namespace DockLingua\Url;

use DockLingua\Language\LanguageContext;
use DockLingua\Support\Module;
use DockLingua\Support\Request;

defined('ABSPATH') || exit;

/**
 * Rules are stored once, with the bases of the default language, and translated when a page in another language reads them.
 */
final class RewriteRules implements Module
{
    /** @var array<string, array<string, string>> */
    private array $translated = [];

    public function __construct(
        private readonly SlugTranslator $slugs,
        private readonly UrlConverter $urls,
        private readonly LanguageContext $context,
        private readonly Request $request,
    ) {
    }

    public function register(): void
    {
        add_filter('option_rewrite_rules', $this->filterStored(...), 1);
        add_filter('rewrite_rules_array', $this->filterGenerated(...), PHP_INT_MAX);
        add_filter('pre_update_option_rewrite_rules', $this->preventStoringTranslated(...));
    }

    public function filterStored(mixed $rules): mixed
    {
        if (!is_array($rules) || $rules === [] || !$this->shouldTranslate()) {
            return $rules;
        }

        $language = $this->context->current();
        $key = $language . count($rules);

        return $this->translated[$key] ??= $this->translate($rules, $language);
    }

    /**
     * @param array<string, string> $rules
     * @return array<string, string>
     */
    public function filterGenerated(array $rules): array
    {
        return $this->shouldTranslate() ? $this->translate($rules, $this->context->current()) : $rules;
    }

    public function preventStoringTranslated(mixed $rules): mixed
    {
        return $this->shouldTranslate() ? '' : $rules;
    }

    private function shouldTranslate(): bool
    {
        return ($this->request->isVisitorFacing() || $this->request->isRest()) && did_action('init') > 0 && $this->urls->directory($this->context->current()) !== '';
    }

    /**
     * @param array<string, string> $rules
     * @return array<string, string>
     */
    private function translate(array $rules, string $language): array
    {
        $rules = $this->withLanguageRules($rules, $language);
        $bases = $this->slugs->rewriteBases($language);

        if ($bases === []) {
            return $rules;
        }

        $translated = [];

        foreach ($rules as $pattern => $query) {
            $pattern = (string) $pattern;
            $keep = true;

            foreach ($bases as $base) {
                $replaced = $this->replaceBase($pattern, $base['from'], $base['to']);

                if ($replaced !== null) {
                    $translated[$replaced] ??= $query;
                    $keep = $keep && $base['keep'];
                }
            }

            if ($keep) {
                $translated[$pattern] ??= $query;
            }
        }

        return $translated;
    }

    /**
     * Rules some themes add for one language, e.g. "^en/product/(.+)", apply to the addresses of that language,
     * which reach WordPress without the language directory.
     *
     * @param array<string, string> $rules
     * @return array<string, string>
     */
    private function withLanguageRules(array $rules, string $language): array
    {
        $directory = ltrim($this->urls->directory($language), '/') . '/';
        $scoped = [];

        foreach ($rules as $pattern => $query) {
            $pattern = (string) $pattern;
            $anchor = str_starts_with($pattern, '^') ? '^' : '';

            if (str_starts_with(substr($pattern, strlen($anchor)), $directory)) {
                $scoped[$anchor . substr($pattern, strlen($anchor . $directory))] ??= $query;
            }
        }

        return $scoped + $rules;
    }

    private function replaceBase(string $pattern, string $from, string $to): ?string
    {
        foreach (['', '^', '(', '^('] as $prefix) {
            $start = $prefix . $from;

            if (str_starts_with($pattern, $start) && in_array(substr($pattern, strlen($start), 1), ['/', ')', ''], true)) {
                return $prefix . $to . substr($pattern, strlen($start));
            }
        }

        return null;
    }
}
