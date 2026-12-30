<?php

declare(strict_types=1);

namespace DockLingua\Migration;

defined('ABSPATH') || exit;

/**
 * One kind of data copied from another plugin. Steps only read the data of the source plugin, they never change it.
 */
interface MigrationStep
{
    public function id(): string;

    public function label(): string;

    public function description(): string;

    /**
     * Number of records found in the source plugin.
     */
    public function total(): int;

    /**
     * Number of records that can be used, i.e. without leftovers of deleted content.
     */
    public function importable(): int;

    /**
     * Copies the next batch. Running the same batch twice must give the same result.
     *
     * @param int $cursor Value returned by the previous batch, 0 at the beginning.
     */
    public function run(int $cursor, int $limit): StepResult;
}
