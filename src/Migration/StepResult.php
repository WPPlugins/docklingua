<?php

declare(strict_types=1);

namespace DockLingua\Migration;

defined('ABSPATH') || exit;

final class StepResult
{
    /**
     * @param int|null $cursor Where the next batch starts, null when the step is finished.
     */
    public function __construct(
        public readonly int $processed,
        public readonly int $imported,
        public readonly ?int $cursor = null,
    ) {
    }
}
