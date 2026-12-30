<?php

declare(strict_types=1);

namespace DockLingua\Cli;

use DockLingua\Migration\MigrationException;
use DockLingua\Migration\MigrationRunner;
use DockLingua\Migration\MigrationState;
use DockLingua\Migration\SourcePlugin;
use DockLingua\Migration\SourceRegistry;
use DockLingua\Migration\TranslationSource;
use DockLingua\OperatingMode;
use WP_CLI;

defined('ABSPATH') || exit;

/**
 * Migrates a site from another translation plugin to DockLingua.
 */
final class Command
{
    private const STEP_SECONDS = 10.0;

    public function __construct(
        private readonly SourceRegistry $sources,
        private readonly MigrationRunner $runner,
        private readonly MigrationState $state,
        private readonly OperatingMode $mode,
    ) {
    }

    /**
     * Shows detected translation plugins and the data that would be migrated.
     *
     * ## EXAMPLES
     *
     *     wp docklingua status
     */
    public function status(): void
    {
        WP_CLI::log('Mode: ' . $this->mode->current());
        WP_CLI::log('Migration: ' . $this->state->status());

        foreach ($this->sources->detected() as $source) {
            WP_CLI::log("\n" . $source->label());
            WP_CLI\Utils\format_items('table', array_map(static fn (SourcePlugin $plugin): array => $plugin->toArray(), $source->plugins()), ['name', 'version', 'active', 'supported', 'file']);
            WP_CLI\Utils\format_items('table', $this->plan($source), ['data', 'found', 'to migrate']);
        }
    }

    /**
     * Copies all data and switches the old translation plugins off.
     *
     * ## OPTIONS
     *
     * [<source>]
     * : Id of the plugin to migrate from. Defaults to the detected one.
     *
     * [--yes]
     * : Skip the confirmation.
     *
     * ## EXAMPLES
     *
     *     wp docklingua migrate --yes
     *
     * @param list<string> $arguments
     * @param array<string, mixed> $options
     */
    public function migrate(array $arguments, array $options): void
    {
        $source = isset($arguments[0]) ? $this->sources->get($arguments[0]) : $this->sources->detected()[0] ?? null;

        if ($source === null) {
            WP_CLI::error('No translation plugin to migrate from was found.');
        }

        WP_CLI::confirm("Migrate from {$source->label()} and switch its plugins off?", $options);

        try {
            $this->runner->start($source->id());

            do {
                $this->runner->advance(self::STEP_SECONDS);
            } while ($this->state->status() === MigrationState::RUNNING);
        } catch (MigrationException $exception) {
            WP_CLI::error($exception->getMessage());
        }

        WP_CLI\Utils\format_items('table', (array) $this->state->get('steps'), ['label', 'total', 'importable', 'imported']);

        if ($this->state->status() !== MigrationState::COMPLETED) {
            WP_CLI::error((string) $this->state->get('error'));
        }

        $this->remindAboutCache();
        WP_CLI::success('Migration finished. Switched off: ' . implode(', ', array_column((array) $this->state->get('deactivated'), 'name')));
    }

    /**
     * Switches the old translation plugins back on.
     *
     * ## OPTIONS
     *
     * [--yes]
     * : Skip the confirmation.
     *
     * ## EXAMPLES
     *
     *     wp docklingua rollback
     *
     * @param list<string> $arguments
     * @param array<string, mixed> $options
     */
    public function rollback(array $arguments, array $options): void
    {
        WP_CLI::confirm('Bring the old translation plugins back?', $options);

        try {
            $missing = $this->runner->rollBack();
        } catch (MigrationException $exception) {
            WP_CLI::error($exception->getMessage());
        }

        foreach ($missing as $file) {
            WP_CLI::warning("{$file} is no longer installed.");
        }

        $this->remindAboutCache();
        WP_CLI::success('The old plugins are active again. DockLingua is on standby.');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function plan(TranslationSource $source): array
    {
        $plan = [];

        foreach ($source->steps() as $step) {
            $plan[] = ['data' => $step->label(), 'found' => $step->total(), 'to migrate' => $step->importable()];
        }

        return $plan;
    }

    /**
     * Some cache plugins switch themselves off in WP-CLI, so their files survive the flush.
     */
    private function remindAboutCache(): void
    {
        WP_CLI::warning('Clear the page cache in the admin area now: cache plugins may ignore WP-CLI.');
    }
}
