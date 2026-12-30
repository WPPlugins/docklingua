<?php

declare(strict_types=1);

namespace DockLingua\Admin\Screens;

use DockLingua\Migration\MigrationRunner;
use DockLingua\Migration\MigrationState;
use DockLingua\Migration\MigrationStep;
use DockLingua\Migration\SourcePlugin;
use DockLingua\Migration\SourceRegistry;
use DockLingua\Migration\TranslationSource;
use DockLingua\OperatingMode;
use DockLingua\Rest\MigrationApi;

defined('ABSPATH') || exit;

/**
 * Shows which plugins will be replaced and what data will be copied, and runs the migration.
 */
final class MigrationScreen implements Screen
{
    public function __construct(
        private readonly SourceRegistry $sources,
        private readonly MigrationState $state,
        private readonly MigrationRunner $runner,
        private readonly OperatingMode $mode,
    ) {
    }

    public function id(): string
    {
        return 'migration';
    }

    public function label(): string
    {
        return __('Migration', 'docklingua');
    }

    public function isAvailable(): bool
    {
        return MigrationApi::isAllowed() && $this->source() !== null;
    }

    public function render(): void
    {
        $source = $this->source();

        if ($source === null) {
            return;
        }

        $isDone = $this->state->status() === MigrationState::COMPLETED && $this->mode->current() !== OperatingMode::STANDBY;
        $steps = $isDone ? $this->migratedSteps($source) : $source->steps();

        printf('<div class="docklingua-migration" data-source="%s" data-status="%s">', esc_attr($source->id()), esc_attr($isDone ? 'completed' : $this->state->status()));
        $isDone ? $this->renderSummary($source) : $this->renderOffer($source);
        $this->renderProgress();
        echo '<div class="docklingua-columns">';
        $this->renderPlugins($source, $isDone);
        $this->renderData($steps, $isDone);
        echo '</div>';
        $this->renderLeftovers($source);
        $isDone ? $this->renderRollbackDialog($source) : $this->renderMigrationDialog($source);
        echo '</div>';
    }

    private function renderOffer(TranslationSource $source): void
    {
        $count = count($this->activePlugins($source));
        $isInterrupted = $this->state->status() === MigrationState::RUNNING;

        echo '<section class="docklingua-hero" aria-labelledby="docklingua-hero-title">';
        printf('<h2 id="docklingua-hero-title">%s</h2>', esc_html($source->isActive()
            /* translators: %s: name of a translation plugin. */
            ? sprintf(__('%s translates this site now', 'docklingua'), $source->label())
            /* translators: %s: name of a translation plugin. */
            : sprintf(__('This site still has data of %s', 'docklingua'), $source->label())));
        printf('<p>%s</p>', esc_html__('Visitors see no change until you migrate. The migration copies the data below, checks that everything arrived, and only then switches the old plugins off.', 'docklingua'));

        if ($this->state->status() === MigrationState::FAILED) {
            printf('<p class="docklingua-error"><strong>%s</strong> %s</p>', esc_html__('The last migration stopped.', 'docklingua'), esc_html((string) $this->state->get('error')));
        }

        $obstacle = $this->runner->obstacle($source);

        if ($obstacle !== null) {
            printf('<p class="docklingua-error">%s</p></section>', esc_html($obstacle));

            return;
        }

        printf(
            '<button type="button" class="docklingua-button" data-docklingua="%s">%s</button>',
            esc_attr($isInterrupted ? 'resume' : 'open'),
            esc_html($isInterrupted ? __('Continue the migration', 'docklingua') : ($count === 0
                ? __('Migrate the data', 'docklingua')
                /* translators: %d: number of plugins. */
                : sprintf(_n('Migrate and switch off %d plugin', 'Migrate and switch off %d plugins', $count, 'docklingua'), $count)))
        );
        printf('<p class="docklingua-hint">%s</p></section>', esc_html__('The old data stays in the database, so you can go back at any time.', 'docklingua'));
    }

    private function renderSummary(TranslationSource $source): void
    {
        $names = array_column((array) $this->state->get('deactivated'), 'name');

        echo '<section class="docklingua-hero is-done" aria-labelledby="docklingua-hero-title">';
        /* translators: %s: name of a translation plugin. */
        printf('<h2 id="docklingua-hero-title" tabindex="-1">%s</h2>', esc_html(sprintf(__('DockLingua has replaced %s', 'docklingua'), $source->label())));
        printf('<p>%s</p>', esc_html(sprintf(
            /* translators: 1: number of plugins, 2: date and time. */
            _n('%1$d plugin was switched off on %2$s.', '%1$d plugins were switched off on %2$s.', count($names), 'docklingua'),
            count($names),
            wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $this->state->get('finished_at'))
        )));
        printf('<p>%s</p>', esc_html__('Check the site in every language. Then delete the old plugins: switched off, their files are still on the server, together with any security holes they have.', 'docklingua'));
        printf(
            '<p class="docklingua-actions"><a class="docklingua-button" href="%s">%s</a> <a class="docklingua-button is-secondary" href="%s">%s</a> <button type="button" class="docklingua-button is-quiet" data-docklingua="open">%s</button></p></section>',
            esc_url(home_url('/')),
            esc_html__('View the site', 'docklingua'),
            esc_url(admin_url('plugins.php?plugin_status=inactive')),
            esc_html__('Delete the old plugins', 'docklingua'),
            esc_html__('Bring the old plugins back', 'docklingua')
        );
    }

    private function renderProgress(): void
    {
        printf(
            '<section class="docklingua-hero" data-docklingua="progress" hidden aria-labelledby="docklingua-progress-title">
                <h2 id="docklingua-progress-title" tabindex="-1">%s</h2>
                <p>%s</p>
                <progress max="100" value="0" aria-labelledby="docklingua-progress-title"></progress>
                <p class="docklingua-hint" data-docklingua="progress-text"></p>
            </section>
            <div class="docklingua-error-box" data-docklingua="error" role="alert" hidden></div>',
            esc_html__('Migration in progress', 'docklingua'),
            esc_html__('Keep this page open. If you close it, you can continue later.', 'docklingua')
        );
    }

    private function renderPlugins(TranslationSource $source, bool $isDone): void
    {
        $switchedOff = array_column((array) $this->state->get('deactivated'), 'file');

        printf('<section class="docklingua-card" aria-labelledby="docklingua-plugins-title"><h2 id="docklingua-plugins-title">%s</h2><ul class="docklingua-plugins">', esc_html($isDone ? __('Replaced plugins', 'docklingua') : __('Plugins that will be switched off', 'docklingua')));

        foreach ($source->plugins() as $plugin) {
            [$class, $label] = $this->pluginState($plugin, in_array($plugin->file, $switchedOff, true));

            printf(
                '<li><div class="docklingua-plugin-name"><strong>%s</strong> <span>%s</span></div><p>%s</p><span class="docklingua-state %s">%s</span></li>',
                esc_html($plugin->name),
                esc_html($plugin->version),
                esc_html($plugin->purpose),
                esc_attr($class),
                esc_html($label)
            );
        }

        echo '</ul></section>';
    }

    /**
     * @return array{string, string} CSS class and label.
     */
    private function pluginState(SourcePlugin $plugin, bool $wasSwitchedOff): array
    {
        return match (true) {
            $plugin->active => ['is-active', __('Active, will be switched off', 'docklingua')],
            $wasSwitchedOff => ['is-off', __('Switched off', 'docklingua')],
            default => ['is-off', __('Already inactive', 'docklingua')],
        };
    }

    /**
     * The old plugins are switched off after the migration, so the steps that ran are looked up among all the steps of the source.
     *
     * @return list<MigrationStep>
     */
    private function migratedSteps(TranslationSource $source): array
    {
        $known = [];

        foreach ($source->allSteps() as $step) {
            $known[$step->id()] = $step;
        }

        $steps = [];

        foreach ((array) $this->state->get('steps') as $recorded) {
            $step = $known[(string) ($recorded['id'] ?? '')] ?? null;

            if ($step !== null) {
                $steps[] = $step;
            }
        }

        return $steps;
    }

    /**
     * @param list<MigrationStep> $steps
     */
    private function renderData(array $steps, bool $isDone): void
    {
        $imported = array_column((array) $this->state->get('steps'), 'imported', 'id');

        printf(
            '<section class="docklingua-card" aria-labelledby="docklingua-data-title"><h2 id="docklingua-data-title">%s</h2><table class="docklingua-table"><thead><tr><th scope="col">%s</th><th scope="col" class="is-number">%s</th><th scope="col">%s</th></tr></thead><tbody>',
            esc_html($isDone ? __('Migrated data', 'docklingua') : __('Data that will be migrated', 'docklingua')),
            esc_html__('Data', 'docklingua'),
            esc_html__('Records', 'docklingua'),
            esc_html__('Status', 'docklingua')
        );

        foreach ($steps as $step) {
            $count = $isDone ? (int) ($imported[$step->id()] ?? 0) : $step->importable();
            $skipped = $isDone ? 0 : $step->total() - $step->importable();

            printf(
                '<tr data-step="%s"><th scope="row">%s<span>%s</span></th><td class="is-number">%s%s</td><td data-docklingua="status">%s</td></tr>',
                esc_attr($step->id()),
                esc_html($step->label()),
                esc_html($step->description()),
                esc_html(number_format_i18n($count)),
                /* translators: %s: number of records. */
                $skipped > 0 ? '<span>' . esc_html(sprintf(__('%s without content, skipped', 'docklingua'), number_format_i18n($skipped))) . '</span>' : '',
                esc_html($isDone ? __('Copied', 'docklingua') : __('Waiting', 'docklingua'))
            );
        }

        echo '</tbody></table></section>';
    }

    private function renderLeftovers(TranslationSource $source): void
    {
        printf('<details class="docklingua-card"><summary>%s</summary><ul class="docklingua-list">', esc_html__('What is not migrated', 'docklingua'));

        foreach ($source->leftovers() as $leftover) {
            printf('<li>%s</li>', esc_html($leftover));
        }

        echo '</ul></details>';
    }

    private function renderMigrationDialog(TranslationSource $source): void
    {
        $plugins = $this->activePlugins($source);

        $this->renderDialog(
            __('Start the migration?', 'docklingua'),
            $plugins === [] ? __('The data will be copied to DockLingua, which will start to translate the site.', 'docklingua') : __('After the data is copied, these plugins will be switched off and DockLingua will translate the site:', 'docklingua'),
            array_map(static fn (SourcePlugin $plugin): string => $plugin->name, $plugins),
            $this->state->status() === MigrationState::ROLLED_BACK
                ? __('Translations saved in DockLingua after the previous migration will be replaced. It is wise to have a fresh backup of the database.', 'docklingua')
                : __('It is wise to have a fresh backup of the database.', 'docklingua'),
            'start',
            __('Start the migration', 'docklingua')
        );
    }

    private function renderRollbackDialog(TranslationSource $source): void
    {
        $this->renderDialog(
            __('Bring the old plugins back?', 'docklingua'),
            /* translators: %s: name of a translation plugin. */
            sprintf(__('%s will translate the site again and DockLingua will go on standby. Translations made after the migration stay in DockLingua only.', 'docklingua'), $source->label()),
            array_column((array) $this->state->get('deactivated'), 'name'),
            '',
            'rollback',
            __('Bring them back', 'docklingua')
        );
    }

    /**
     * @param list<string> $items
     */
    private function renderDialog(string $title, string $text, array $items, string $hint, string $action, string $button): void
    {
        printf('<dialog class="docklingua-dialog" data-docklingua="dialog" aria-labelledby="docklingua-dialog-title"><h2 id="docklingua-dialog-title">%s</h2><p>%s</p>', esc_html($title), esc_html($text));

        if ($items !== []) {
            echo '<ul class="docklingua-list">';
            array_walk($items, static fn (string $item) => printf('<li>%s</li>', esc_html($item)));
            echo '</ul>';
        }

        printf(
            '%s<form method="dialog" class="docklingua-actions"><button type="button" class="docklingua-button" data-docklingua="%s">%s</button> <button class="docklingua-button is-secondary">%s</button></form></dialog>',
            $hint === '' ? '' : '<p class="docklingua-hint">' . esc_html($hint) . '</p>',
            esc_attr($action),
            esc_html($button),
            esc_html__('Cancel', 'docklingua')
        );
    }

    /**
     * @return list<SourcePlugin>
     */
    private function activePlugins(TranslationSource $source): array
    {
        return array_values(array_filter($source->plugins(), static fn (SourcePlugin $plugin): bool => $plugin->active));
    }

    private function source(): ?TranslationSource
    {
        return $this->sources->active() ?? $this->sources->get((string) $this->state->get('source')) ?? $this->sources->detected()[0] ?? null;
    }
}
