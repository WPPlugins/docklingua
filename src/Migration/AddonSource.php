<?php

declare(strict_types=1);

namespace DockLingua\Migration;

defined('ABSPATH') || exit;

/**
 * A translation plugin made of a core plugin and add-ons, each of them bringing its own migration steps.
 */
abstract class AddonSource implements TranslationSource
{
    /** @var array<string, SourceAddon>|null */
    private ?array $addons = null;

    /**
     * Add-ons DockLingua knows, the core plugin included.
     *
     * @return list<SourceAddon>
     */
    abstract protected function knownAddons(): array;

    /**
     * Whether the plugin in this directory translates the site on its own.
     */
    abstract protected function isCore(string $slug): bool;

    /**
     * Whether an unknown plugin belongs to the family, judging by its header.
     *
     * @param array<string, string> $header
     */
    abstract protected function belongsToFamily(array $header): bool;

    public function isActive(): bool
    {
        foreach ($this->activeFiles() as $file) {
            if ($this->isCore(dirname($file))) {
                return true;
            }
        }

        return false;
    }

    public function obstacle(): ?string
    {
        return null;
    }

    public function plugins(): array
    {
        $addons = $this->addons();
        $active = $this->activeFiles();
        $plugins = [];

        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        foreach (get_plugins() as $file => $header) {
            $addon = $addons[dirname($file)] ?? null;

            if ($addon === null && !$this->belongsToFamily($header)) {
                continue;
            }

            $plugins[] = new SourcePlugin(
                $file,
                html_entity_decode((string) $header['Name'], ENT_QUOTES, 'UTF-8'),
                (string) $header['Version'],
                in_array($file, $active, true),
                $addon?->purpose() ?? __('DockLingua does not know this add-on. It will be switched off with the others, and its own data will stay in the database.', 'docklingua'),
                $addon !== null
            );
        }

        usort($plugins, fn (SourcePlugin $a, SourcePlugin $b): int => [$this->isCore(dirname($a->file)), $a->name] <=> [$this->isCore(dirname($b->file)), $b->name]);

        return $plugins;
    }

    /**
     * Data of an add-on that is switched off has no effect on the site, so it is left out.
     */
    public function steps(): array
    {
        $active = array_map(static fn (string $file): string => dirname($file), $this->activeFiles());
        $steps = [];

        foreach ($this->addons() as $slug => $addon) {
            if ($this->isRequired($addon) || in_array($slug, $active, true)) {
                $steps[] = $addon->steps();
            }
        }

        return array_merge(...$steps);
    }

    public function allSteps(): array
    {
        return array_merge(...array_map(static fn (SourceAddon $addon): array => $addon->steps(), array_values($this->addons())));
    }

    /**
     * Whether the add-on carries the data of the main plugin, which works whenever the source is active.
     */
    protected function isRequired(SourceAddon $addon): bool
    {
        return $this->isCore($addon->slug());
    }

    /**
     * @return array<string, SourceAddon>
     */
    protected function addons(): array
    {
        if ($this->addons === null) {
            $this->addons = [];

            foreach ($this->knownAddons() as $addon) {
                if ($addon instanceof SourceAddon) {
                    $this->addons[$addon->slug()] = $addon;
                }
            }
        }

        return $this->addons;
    }

    /**
     * @return list<string>
     */
    protected function activeFiles(): array
    {
        $files = array_map('strval', (array) get_option('active_plugins', []));

        return is_multisite() ? array_merge($files, array_map('strval', array_keys((array) get_site_option('active_sitewide_plugins', [])))) : $files;
    }
}
