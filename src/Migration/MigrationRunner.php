<?php

declare(strict_types=1);

namespace DockLingua\Migration;

use DockLingua\Database\Schema;
use DockLingua\Database\TranslationRepository;
use DockLingua\Strings\StringRepository;
use DockLingua\Support\PageCache;
use Throwable;

defined('ABSPATH') || exit;

/**
 * Copies the data in small batches and switches the old plugins off once everything is in place.
 */
final class MigrationRunner
{
    private const BATCH = 500;

    public function __construct(
        private readonly SourceRegistry $sources,
        private readonly MigrationState $state,
        private readonly MigrationLock $lock,
        private readonly PluginSwitch $plugins,
        private readonly Schema $schema,
        private readonly TranslationRepository $translations,
        private readonly StringRepository $strings,
        private readonly PageCache $pageCache,
    ) {
    }

    /**
     * The reason why the migration cannot start, or null when it can.
     */
    public function obstacle(TranslationSource $source): ?string
    {
        return match (true) {
            !$source->hasData() => __('The data of the old plugin is incomplete, so it cannot be migrated.', 'docklingua'),
            $this->state->status() === MigrationState::COMPLETED && !$source->isActive() => __('This site is already migrated. Starting again would replace the translations made since then.', 'docklingua'),
            $this->plugins->areNetworkActive(array_column($source->plugins(), 'file')) => __('The old plugins are active for the whole network. Activate them on each site separately, then migrate the sites one by one.', 'docklingua'),
            default => $source->obstacle(),
        };
    }

    /**
     * @throws MigrationException
     */
    public function start(string $sourceId): void
    {
        $source = $this->source($sourceId);
        $obstacle = $this->obstacle($source);

        if ($obstacle !== null) {
            throw new MigrationException(esc_html($obstacle));
        }

        $this->exclusively(function () use ($source): void {
            $this->schema->install();
            $this->schema->truncate();
            $this->state->restart([
                'status' => MigrationState::RUNNING,
                'source' => $source->id(),
                'steps' => array_map(static fn (MigrationStep $step): array => [
                    'id' => $step->id(),
                    'label' => $step->label(),
                    'total' => $step->total(),
                    'importable' => $step->importable(),
                    'processed' => 0,
                    'imported' => 0,
                ], $source->steps()),
                'active_plugins' => $this->plugins->active(),
                'started_at' => time(),
            ]);
        });
    }

    /**
     * Works for the given number of seconds and can be called again until the status is no longer "running".
     *
     * @throws MigrationException
     */
    public function advance(float $seconds): void
    {
        $this->exclusively(function () use ($seconds): void {
            $this->state->refresh();

            if ($this->state->status() !== MigrationState::RUNNING) {
                return;
            }

            $source = $this->source((string) $this->state->get('source'));
            $steps = $source->steps();
            $deadline = microtime(true) + $seconds;

            try {
                while (isset($steps[$this->state->get('position')]) && microtime(true) < $deadline) {
                    $this->runBatch($steps[$this->state->get('position')]);
                }

                if (!isset($steps[$this->state->get('position')])) {
                    $this->finish($source);
                }
            } catch (Throwable $exception) {
                $this->state->update(['status' => MigrationState::FAILED, 'error' => $exception->getMessage()]);
            }
        });
    }

    /**
     * Brings the old plugins back. Their data was never touched, so the site returns to the state before the migration.
     *
     * @return list<string> Plugins that are no longer on the disk.
     * @throws MigrationException
     */
    public function rollBack(): array
    {
        if ($this->state->status() !== MigrationState::COMPLETED) {
            throw new MigrationException(esc_html__('There is no finished migration to undo.', 'docklingua'));
        }

        return $this->exclusively(function (): array {
            $missing = $this->plugins->restore(
                array_column((array) $this->state->get('deactivated'), 'file'),
                (array) $this->state->get('active_plugins')
            );

            $this->state->update(['status' => MigrationState::ROLLED_BACK, 'finished_at' => time()]);
            $this->flushCaches();

            return $missing;
        });
    }

    private function runBatch(MigrationStep $step): void
    {
        $position = (int) $this->state->get('position');
        $result = $step->run((int) $this->state->get('cursor'), self::BATCH);

        $this->assertNoDatabaseError();

        $progress = (array) $this->state->get('steps');
        $progress[$position]['processed'] += $result->processed;
        $progress[$position]['imported'] += $result->imported;

        $this->state->update([
            'steps' => $progress,
            'position' => $result->cursor === null ? $position + 1 : $position,
            'cursor' => $result->cursor ?? 0,
        ]);
    }

    private function finish(TranslationSource $source): void
    {
        foreach ((array) $this->state->get('steps') as $step) {
            if ($step['imported'] < $step['importable']) {
                throw new MigrationException(esc_html(sprintf(
                    /* translators: 1: kind of data, 2: number of copied records, 3: number of expected records. */
                    __('%1$s: only %2$d of %3$d records were copied. The old plugins are still active.', 'docklingua'),
                    $step['label'],
                    $step['imported'],
                    $step['importable']
                )));
            }
        }

        $active = array_values(array_filter($source->plugins(), static fn (SourcePlugin $plugin): bool => $plugin->active));
        $this->plugins->deactivate(array_column($active, 'file'));

        $this->state->update([
            'status' => MigrationState::COMPLETED,
            'deactivated' => array_map(static fn (SourcePlugin $plugin): array => ['file' => $plugin->file, 'name' => $plugin->name], $active),
            'finished_at' => time(),
        ]);

        $this->flushCaches();
        do_action('docklingua_migration_completed', $source->id());
    }

    private function flushCaches(): void
    {
        $this->translations->forget();
        $this->strings->flushCache();
        delete_option('rewrite_rules');
        $this->pageCache->flushWithQueries();
    }

    private function assertNoDatabaseError(): void
    {
        global $wpdb;

        if ($wpdb->last_error !== '') {
            throw new MigrationException(esc_html($wpdb->last_error));
        }
    }

    private function source(string $id): TranslationSource
    {
        return $this->sources->get($id) ?? throw new MigrationException(esc_html__('This translation plugin is not supported.', 'docklingua'));
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private function exclusively(callable $callback): mixed
    {
        if (!$this->lock->acquire()) {
            throw new MigrationException(esc_html__('The migration is already running in another window.', 'docklingua'));
        }

        try {
            return $callback();
        } finally {
            $this->lock->release();
        }
    }
}
