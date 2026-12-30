<?php

declare(strict_types=1);

namespace DockLingua\Migration;

defined('ABSPATH') || exit;

/**
 * Progress of the migration, kept in the database so it survives a closed browser tab.
 */
final class MigrationState
{
    public const IDLE = 'idle';
    public const RUNNING = 'running';
    public const FAILED = 'failed';
    public const COMPLETED = 'completed';
    public const ROLLED_BACK = 'rolled_back';

    public const OPTION = 'docklingua_migration';

    private const DEFAULTS = [
        'status' => self::IDLE,
        'source' => '',
        'steps' => [],
        'position' => 0,
        'cursor' => 0,
        'error' => '',
        'deactivated' => [],
        'active_plugins' => [],
        'started_at' => 0,
        'finished_at' => 0,
    ];

    /** @var array<string, mixed>|null */
    private ?array $values = null;

    public function get(string $key): mixed
    {
        return $this->all()[$key];
    }

    public function status(): string
    {
        return (string) $this->get('status');
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->values ??= array_merge(self::DEFAULTS, array_intersect_key((array) get_option(self::OPTION, []), self::DEFAULTS));
    }

    /**
     * @param array<string, mixed> $changes
     */
    public function update(array $changes): void
    {
        $this->values = array_merge($this->all(), $changes);
        update_option(self::OPTION, $this->values, false);
    }

    /**
     * @param array<string, mixed> $values
     */
    public function restart(array $values): void
    {
        $this->values = self::DEFAULTS;
        $this->update($values);
    }

    public function refresh(): void
    {
        $this->values = null;
        wp_cache_delete(self::OPTION, 'options');
    }
}
