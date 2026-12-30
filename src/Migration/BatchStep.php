<?php

declare(strict_types=1);

namespace DockLingua\Migration;

defined('ABSPATH') || exit;

/**
 * A step that walks through a table by its numeric key.
 */
abstract class BatchStep implements MigrationStep
{
    final public function run(int $cursor, int $limit): StepResult
    {
        $ids = array_map('intval', $this->nextIds($cursor, $limit));

        if ($ids === []) {
            return new StepResult(0, 0);
        }

        $last = $ids[count($ids) - 1];

        return new StepResult(count($ids), $this->import($ids[0], $last), count($ids) < $limit ? null : $last);
    }

    /**
     * @return array<int|string> Sorted keys greater than the cursor.
     */
    abstract protected function nextIds(int $cursor, int $limit): array;

    /**
     * Copies the records whose keys are within the given range.
     *
     * @return int Number of copied records.
     */
    abstract protected function import(int $firstId, int $lastId): int;
}
