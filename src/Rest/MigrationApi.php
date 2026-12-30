<?php

declare(strict_types=1);

namespace DockLingua\Rest;

use DockLingua\Migration\MigrationException;
use DockLingua\Migration\MigrationRunner;
use DockLingua\Migration\MigrationState;
use DockLingua\Support\Module;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined('ABSPATH') || exit;

/**
 * Lets the migration screen start the migration and watch its progress.
 */
final class MigrationApi implements Module
{
    public const NAMESPACE = 'docklingua/v1';

    /** Short enough for servers with strict time limits. */
    private const SECONDS = 5.0;

    public function __construct(
        private readonly MigrationRunner $runner,
        private readonly MigrationState $state,
    ) {
    }

    public static function isAllowed(): bool
    {
        return current_user_can('manage_options') && current_user_can('activate_plugins');
    }

    public function register(): void
    {
        add_action('rest_api_init', $this->registerRoutes(...));
    }

    public function registerRoutes(): void
    {
        $this->route('/migration', fn (WP_REST_Request $request): WP_REST_Response|WP_Error => $this->respond(fn () => $this->runner->start((string) $request['source'])), [
            'source' => ['type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_key'],
        ]);
        $this->route('/migration/advance', fn (): WP_REST_Response|WP_Error => $this->respond(fn () => $this->runner->advance(self::SECONDS)));
        $this->route('/migration/rollback', fn (): WP_REST_Response|WP_Error => $this->respond(fn () => $this->runner->rollBack()));
    }

    /**
     * @param callable(WP_REST_Request): (WP_REST_Response|WP_Error) $callback
     * @param array<string, array<string, mixed>> $arguments
     */
    private function route(string $path, callable $callback, array $arguments = []): void
    {
        register_rest_route(self::NAMESPACE, $path, [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => $callback,
            'permission_callback' => self::isAllowed(...),
            'args' => $arguments,
        ]);
    }

    /**
     * @param callable(): mixed $action
     */
    private function respond(callable $action): WP_REST_Response|WP_Error
    {
        try {
            $result = $action();
        } catch (MigrationException $exception) {
            return new WP_Error('docklingua_migration', $exception->getMessage(), ['status' => 409]);
        }

        return new WP_REST_Response([
            'status' => $this->state->status(),
            'error' => (string) $this->state->get('error'),
            'steps' => array_map(static fn (array $step): array => array_intersect_key($step, array_flip(['id', 'importable', 'imported', 'total', 'processed'])), (array) $this->state->get('steps')),
            'position' => (int) $this->state->get('position'),
            'missing' => is_array($result) ? $result : [],
        ]);
    }
}
