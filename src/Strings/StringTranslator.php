<?php

declare(strict_types=1);

namespace DockLingua\Strings;

use DockLingua\Language\LanguageContext;

defined('ABSPATH') || exit;

/**
 * Looks up string translations in memory.
 */
final class StringTranslator
{
    /** @var array<string, array{texts: array<string, string>, names: array<string, string>, approved: array<string, string>, domains: array<string, true>, anywhere: array<string, string>}> */
    private array $indexes = [];

    public function __construct(
        private readonly StringRepository $strings,
        private readonly LanguageContext $context,
    ) {
        add_action('docklingua_strings_changed', function (): void {
            $this->indexes = [];
        });
    }

    /**
     * Translation of a string identified by its name.
     */
    public function byName(string $domain, string $name, ?string $language = null, string $context = ''): ?string
    {
        return $this->index($language)['names'][$this->key($domain, $context, $name)] ?? null;
    }

    /**
     * Same as byName(), but only when the translation is up to date. Used where a stale value would break URLs.
     */
    public function approved(string $domain, string $name, ?string $language = null): ?string
    {
        return $this->index($language)['approved'][$this->key($domain, '', $name)] ?? null;
    }

    public function byText(string $domain, string $text, ?string $language = null, string $context = ''): ?string
    {
        $index = $this->index($language);

        if (!isset($index['domains'][$domain])) {
            return null;
        }

        $key = $this->key($domain, $context, $text);

        return $index['texts'][$key] ?? $index['names'][$key] ?? null;
    }

    /**
     * Translation of a text registered in any domain, the way Polylang looks texts up.
     */
    public function byTextAnywhere(string $text, ?string $language = null): ?string
    {
        return $this->index($language)['anywhere'][$text] ?? null;
    }

    /**
     * @return array{texts: array<string, string>, names: array<string, string>, approved: array<string, string>, domains: array<string, true>, anywhere: array<string, string>}
     */
    private function index(?string $language): array
    {
        $language ??= $this->context->currentOrDefault();

        if (!isset($this->indexes[$language])) {
            $index = ['texts' => [], 'names' => [], 'approved' => [], 'domains' => [], 'anywhere' => []];

            foreach ($this->strings->overrides($language) as $row) {
                $name = $this->key($row['domain'], $row['context'], $row['name']);
                $index['domains'][$row['domain']] = true;
                $index['names'][$name] = $row['translation'];
                $index['texts'][$this->key($row['domain'], $row['context'], $row['value'])] = $row['translation'];
                $index['anywhere'][$row['value']] ??= $row['translation'];

                if ($row['status'] === StringStatus::Complete->value) {
                    $index['approved'][$name] = $row['translation'];
                }
            }

            $this->indexes[$language] = $index;
        }

        return $this->indexes[$language];
    }

    private function key(string $domain, string $context, string $text): string
    {
        return $domain . "\0" . $context . "\0" . $text;
    }
}
