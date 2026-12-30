<?php

declare(strict_types=1);

namespace DockLingua\Migration;

use DockLingua\Migration\Polylang\PolylangSource;
use DockLingua\Migration\Wpml\WpmlSource;

defined('ABSPATH') || exit;

final class SourceRegistry
{
    /** @var array<string, TranslationSource>|null */
    private ?array $sources = null;

    public function __construct(
        private readonly WpmlSource $wpml,
        private readonly PolylangSource $polylang,
    ) {
    }

    /**
     * @return array<string, TranslationSource>
     */
    public function all(): array
    {
        if ($this->sources === null) {
            $this->sources = [];

            /**
             * Registers sources of other translation plugins.
             *
             * @param list<TranslationSource> $sources
             */
            foreach (apply_filters('docklingua_translation_sources', [$this->wpml, $this->polylang]) as $source) {
                if ($source instanceof TranslationSource) {
                    $this->sources[$source->id()] = $source;
                }
            }
        }

        return $this->sources;
    }

    public function get(string $id): ?TranslationSource
    {
        return $this->all()[$id] ?? null;
    }

    public function active(): ?TranslationSource
    {
        foreach ($this->all() as $source) {
            if ($source->isActive()) {
                return $source;
            }
        }

        return null;
    }

    /**
     * @return list<TranslationSource>
     */
    public function detected(): array
    {
        return array_values(array_filter($this->all(), static fn (TranslationSource $source): bool => $source->isActive() || $source->hasData()));
    }
}
