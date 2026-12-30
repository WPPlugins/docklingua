<?php

declare(strict_types=1);

namespace DockLingua\Migration;

defined('ABSPATH') || exit;

/**
 * A step that converts a handful of settings at once.
 */
abstract class SingleStep implements MigrationStep
{
    public function importable(): int
    {
        return $this->total();
    }

    final public function run(int $cursor, int $limit): StepResult
    {
        $this->import();
        $total = $this->total();

        return new StepResult($total, $total);
    }

    abstract protected function import(): void;
}
