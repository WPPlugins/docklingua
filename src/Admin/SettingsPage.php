<?php

declare(strict_types=1);

namespace DockLingua\Admin;

use DockLingua\Admin\Screens\ContentScreen;
use DockLingua\Admin\Screens\FieldsScreen;
use DockLingua\Admin\Screens\LanguagesScreen;
use DockLingua\Admin\Screens\MenusScreen;
use DockLingua\Admin\Screens\MigrationScreen;
use DockLingua\Admin\Screens\SavableScreen;
use DockLingua\Admin\Screens\Screen;
use DockLingua\Admin\Screens\StringsScreen;
use DockLingua\OperatingMode;
use DockLingua\Support\Module;

defined('ABSPATH') || exit;

/**
 * The DockLingua page in the admin menu, with one tab per screen.
 */
final class SettingsPage implements Module
{
    public const SLUG = 'docklingua';
    public const SAVE_ACTION = 'docklingua_save';

    private const CAPABILITY = 'manage_options';
    private const MESSAGE = 'docklingua_message_';
    private const ACTIVATED = 'docklingua_activated';

    /** @var array<string, Screen>|null */
    private ?array $screens = null;

    public function __construct(
        private readonly OperatingMode $mode,
        private readonly MigrationScreen $migration,
        private readonly LanguagesScreen $languages,
        private readonly ContentScreen $content,
        private readonly FieldsScreen $fields,
        private readonly StringsScreen $strings,
        private readonly MenusScreen $menus,
    ) {
    }

    public static function url(string $screen = '', array $arguments = []): string
    {
        return add_query_arg(array_filter(['page' => self::SLUG, 'tab' => $screen]) + $arguments, admin_url('admin.php'));
    }

    /**
     * Fields every form of a screen needs.
     */
    public static function formFields(string $screen): void
    {
        printf('<input type="hidden" name="action" value="%s"><input type="hidden" name="screen" value="%s">', esc_attr(self::SAVE_ACTION), esc_attr($screen));
        wp_nonce_field(self::SAVE_ACTION . '_' . $screen);
    }

    public function register(): void
    {
        add_action('admin_menu', $this->addPage(...));
        add_action('admin_enqueue_scripts', $this->enqueue(...));
        add_action('admin_post_' . self::SAVE_ACTION, $this->save(...));
        add_action('admin_notices', $this->announceMigration(...));
        add_filter('plugin_action_links_' . plugin_basename(DOCKLINGUA_FILE), $this->addSettingsLink(...));
    }

    /**
     * The page is added only when the user may open at least one tab. A site administrator of a network without
     * activate_plugins, for example, has nothing to do here while WPML or Polylang is active.
     */
    public function addPage(): void
    {
        if (!$this->hasScreens()) {
            return;
        }

        add_menu_page('DockLingua', 'DockLingua', self::CAPABILITY, self::SLUG, $this->render(...), 'dashicons-translation', 81);
    }

    public function enqueue(string $hook): void
    {
        if ($hook !== 'toplevel_page_' . self::SLUG) {
            return;
        }

        wp_enqueue_style('docklingua-admin', plugins_url('assets/css/admin.css', DOCKLINGUA_FILE), [], DOCKLINGUA_VERSION);
        wp_enqueue_script('docklingua-settings', plugins_url('assets/js/settings.js', DOCKLINGUA_FILE), ['wp-api-fetch', 'wp-i18n', 'wp-a11y'], DOCKLINGUA_VERSION, ['in_footer' => true]);
        wp_set_script_translations('docklingua-settings', 'docklingua', DOCKLINGUA_DIR . 'languages');
    }

    public function render(): void
    {
        $current = $this->current();

        if ($current === null) {
            wp_die(esc_html__('You are not allowed to change these settings.', 'docklingua'), '', ['response' => 403]);
        }

        echo '<div class="wrap docklingua">';
        echo '<header class="docklingua-header"><h1>DockLingua</h1>';
        $this->renderMode();
        echo '</header><hr class="wp-header-end">';
        $this->renderTabs($current);
        $this->renderMessage();
        $current->render();
        echo '</div>';
    }

    public function save(): void
    {
        $screenId = isset($_POST['screen']) ? sanitize_key(wp_unslash($_POST['screen'])) : '';

        check_admin_referer(self::SAVE_ACTION . '_' . $screenId);

        if (!current_user_can(self::CAPABILITY)) {
            wp_die(esc_html__('You are not allowed to change these settings.', 'docklingua'), '', ['response' => 403]);
        }

        $screen = $this->screens()[$screenId] ?? null;

        if (!$screen instanceof SavableScreen) {
            wp_die(esc_html__('You are not allowed to change these settings.', 'docklingua'), '', ['response' => 403]);
        }

        $input = [];

        // Only the fields of this screen are read. Each one is plain text: a choice, a code, a slug or a name, also inside nested arrays.
        foreach ($screen->fields() as $field) {
            if (isset($_POST[$field])) {
                $input[$field] = map_deep(wp_unslash($_POST[$field]), 'sanitize_text_field');
            }
        }

        set_transient(self::MESSAGE . get_current_user_id(), $screen->save($input), MINUTE_IN_SECONDS);
        wp_safe_redirect(wp_get_referer() ?: self::url($screen->id()));
        exit;
    }

    /**
     * @param array<string, string> $links
     * @return array<string, string>
     */
    public function addSettingsLink(array $links): array
    {
        if (!$this->hasScreens()) {
            return $links;
        }

        return ['settings' => sprintf('<a href="%s">%s</a>', esc_url(self::url()), esc_html__('Settings', 'docklingua'))] + $links;
    }

    /**
     * Remembers that the plugin was just switched on, so the Plugins screen can point to the setup once.
     */
    public static function rememberActivation(): void
    {
        set_transient(self::ACTIVATED, 1, HOUR_IN_SECONDS);
    }

    /**
     * Points to the setup once, on the Plugins screen, right after the plugin was switched on.
     */
    public function announceMigration(): void
    {
        if (get_current_screen()?->id !== 'plugins' || !current_user_can(self::CAPABILITY) || !get_transient(self::ACTIVATED)) {
            return;
        }

        delete_transient(self::ACTIVATED);

        if ($this->mode->isActive() || !$this->hasScreens()) {
            return;
        }

        wp_admin_notice(
            sprintf(
                '%s <a href="%s">%s</a>',
                esc_html__('DockLingua is on standby and does not change your site yet.', 'docklingua'),
                esc_url(self::url()),
                esc_html__('Open the setup', 'docklingua')
            ),
            ['type' => 'info', 'dismissible' => true]
        );
    }

    private function renderMode(): void
    {
        $modes = [
            OperatingMode::STANDBY => __('On standby', 'docklingua'),
            OperatingMode::SETUP => __('Waiting for setup', 'docklingua'),
            OperatingMode::ACTIVE => __('Translating this site', 'docklingua'),
        ];

        printf('<p class="docklingua-mode is-%s">%s</p>', esc_attr($this->mode->current()), esc_html($modes[$this->mode->current()]));
    }

    private function renderTabs(Screen $current): void
    {
        if (count($this->screens()) < 2) {
            return;
        }

        printf('<nav class="docklingua-tabs" aria-label="%s"><ul>', esc_attr__('DockLingua sections', 'docklingua'));

        foreach ($this->screens() as $screen) {
            printf(
                '<li><a href="%s"%s>%s</a></li>',
                esc_url(self::url($screen->id())),
                $screen->id() === $current->id() ? ' aria-current="page"' : '',
                esc_html($screen->label())
            );
        }

        echo '</ul></nav>';
    }

    private function renderMessage(): void
    {
        $key = self::MESSAGE . get_current_user_id();
        $message = get_transient($key);

        if (is_string($message) && $message !== '') {
            delete_transient($key);
            wp_admin_notice($message, ['type' => 'success', 'dismissible' => true]);
        }
    }

    private function current(): ?Screen
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Chooses the tab to display.
        $requested = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';
        $screens = $this->screens();

        return $screens[$requested] ?? $screens[array_key_first($screens) ?? ''] ?? null;
    }

    private function hasScreens(): bool
    {
        return $this->screens() !== [];
    }

    /**
     * @return array<string, Screen>
     */
    private function screens(): array
    {
        if ($this->screens === null) {
            $this->screens = [];

            /**
             * Adds tabs to the DockLingua page.
             *
             * @param list<Screen> $screens
             */
            foreach (apply_filters('docklingua_screens', [$this->languages, $this->content, $this->fields, $this->strings, $this->menus, $this->migration]) as $screen) {
                if ($screen instanceof Screen && $screen->isAvailable()) {
                    $this->screens[$screen->id()] = $screen;
                }
            }
        }

        return $this->screens;
    }
}
