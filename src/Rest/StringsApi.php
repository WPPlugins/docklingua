<?php

declare(strict_types=1);

namespace DockLingua\Rest;

use DockLingua\Language\LanguageRepository;
use DockLingua\Strings\StringRepository;
use DockLingua\Strings\StringScanner;
use DockLingua\Strings\StringStatus;
use DockLingua\Support\Module;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined('ABSPATH') || exit;

/**
 * Saves translations typed on the texts screen and finds new texts in the code.
 */
final class StringsApi implements Module
{
    public function __construct(
        private readonly StringRepository $strings,
        private readonly StringScanner $scanner,
        private readonly LanguageRepository $languages,
    ) {
    }

    public function register(): void
    {
        add_action('rest_api_init', $this->registerRoutes(...));
    }

    public function registerRoutes(): void
    {
        $isAllowed = static fn (): bool => current_user_can('manage_options');

        register_rest_route(MigrationApi::NAMESPACE, '/strings/(?P<id>\d+)', [
            'methods' => WP_REST_Server::EDITABLE,
            'callback' => $this->save(...),
            'permission_callback' => $isAllowed,
            'args' => [
                'language' => ['type' => 'string', 'required' => true, 'validate_callback' => fn (mixed $code): bool => is_string($code) && $this->languages->has($code)],
                'value' => ['type' => 'string', 'required' => true],
            ],
        ]);

        register_rest_route(MigrationApi::NAMESPACE, '/strings/scan', [
            'methods' => WP_REST_Server::CREATABLE,
            'callback' => $this->scan(...),
            'permission_callback' => $isAllowed,
            'args' => [
                'target' => ['type' => 'string', 'required' => true, 'validate_callback' => fn (mixed $target): bool => is_string($target) && isset($this->scanner->targets()[$target])],
            ],
        ]);
    }

    public function save(WP_REST_Request $request): WP_REST_Response|WP_Error
    {
        $id = (int) $request['id'];
        $value = (string) $request['value'];

        $string = $this->strings->get($id);

        if ($string === null) {
            return new WP_Error('docklingua_unknown_string', __('This text no longer exists.', 'docklingua'), ['status' => 404]);
        }

        $value = current_user_can('unfiltered_html') ? $value : $this->filter($value, $string->value);
        $this->strings->saveTranslation($id, (string) $request['language'], $value);

        return new WP_REST_Response(['value' => $value, 'status' => $value === '' ? 'missing' : StringStatus::Complete->value]);
    }

    /**
     * Themes print plain texts inside attributes too, so quotes are only left in texts that had HTML from the start.
     */
    private function filter(string $value, string $original): string
    {
        return str_contains($original, '<') ? wp_kses_post($value) : esc_attr($value);
    }

    public function scan(WP_REST_Request $request): WP_REST_Response
    {
        return new WP_REST_Response(['added' => $this->scanner->scan((string) $request['target'])]);
    }
}
