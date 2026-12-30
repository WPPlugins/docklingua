<?php

declare(strict_types=1);

namespace DockLingua;

defined('ABSPATH') || exit;

use DockLingua\Admin\Content\LanguageMenu;
use DockLingua\Admin\Content\ListColumns;
use DockLingua\Admin\Content\MenuEditor;
use DockLingua\Admin\Content\PostCounts;
use DockLingua\Admin\Content\TermFields;
use DockLingua\Admin\Content\TranslatePostAction;
use DockLingua\Admin\Content\TranslationsBox;
use DockLingua\Admin\SettingsPage;
use DockLingua\Cli\Command;
use DockLingua\Compat\Polylang\PolylangCompatibility;
use DockLingua\Compat\Polylang\PolylangHomeUrl;
use DockLingua\Compat\Polylang\PolylangQueries;
use DockLingua\Compat\Polylang\PolylangRestFields;
use DockLingua\Compat\Polylang\PolylangYoast;
use DockLingua\Compat\Wpml\WpmlCompatibility;
use DockLingua\Content\PostLifecycle;
use DockLingua\Content\PostSynchronizer;
use DockLingua\Content\SharedFiles;
use DockLingua\Content\TermLifecycle;
use DockLingua\Database\Schema;
use DockLingua\Frontend\HreflangTags;
use DockLingua\Frontend\LanguageSwitcher;
use DockLingua\Frontend\NavigationMenus;
use DockLingua\Integrations\Integrations;
use DockLingua\Language\LanguageCookie;
use DockLingua\Language\LocaleManager;
use DockLingua\Query\LanguageCache;
use DockLingua\Query\PostFinder;
use DockLingua\Query\PostQueryFilter;
use DockLingua\Query\QueryVarsTranslator;
use DockLingua\Query\TermQueryFilter;
use DockLingua\Rest\MigrationApi;
use DockLingua\Rest\StringsApi;
use DockLingua\Settings\Settings;
use DockLingua\Strings\GettextOverrides;
use DockLingua\Strings\OptionStrings;
use DockLingua\Strings\ScriptTranslations;
use DockLingua\Strings\WidgetStrings;
use DockLingua\Support\Container;
use DockLingua\Support\Module;
use DockLingua\Support\PageCache;
use DockLingua\Support\Request;
use DockLingua\Url\LanguageRedirects;
use DockLingua\Url\RewriteRules;
use DockLingua\Url\UrlFilters;
use WP_CLI;

final class Plugin
{
    /** Features that change the site. They only run when no other translation plugin does. */
    private const SITE_MODULES = [
        LocaleManager::class,
        LanguageCookie::class,
        UrlFilters::class,
        RewriteRules::class,
        LanguageRedirects::class,
        PostFinder::class,
        PostQueryFilter::class,
        QueryVarsTranslator::class,
        TermQueryFilter::class,
        LanguageCache::class,
        NavigationMenus::class,
        HreflangTags::class,
        LanguageSwitcher::class,
        GettextOverrides::class,
        ScriptTranslations::class,
        OptionStrings::class,
        WidgetStrings::class,
        PostLifecycle::class,
        PostSynchronizer::class,
        TermLifecycle::class,
        SharedFiles::class,
        StringsApi::class,
        PageCache::class,
    ];

    private const EDITOR_MODULES = [
        LanguageMenu::class,
        ListColumns::class,
        PostCounts::class,
        TranslationsBox::class,
        TranslatePostAction::class,
        TermFields::class,
        MenuEditor::class,
    ];

    private static ?self $instance = null;

    private function __construct(private readonly Container $container)
    {
    }

    public static function instance(): self
    {
        return self::$instance ??= new self(self::container());
    }

    private static function container(): Container
    {
        $container = new Container();
        $container->bind(Container::class, static fn (): Container => $container);

        return $container;
    }

    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    public function get(string $id): object
    {
        return $this->container->get($id);
    }

    public function boot(): void
    {
        register_activation_hook(DOCKLINGUA_FILE, function (): void {
            $this->get(Schema::class)->install();
            SettingsPage::rememberActivation();
        });
        register_deactivation_hook(DOCKLINGUA_FILE, static fn () => delete_option('rewrite_rules'));
        add_action('plugins_loaded', $this->start(...), PHP_INT_MIN);
    }

    private function start(): void
    {
        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::add_command('docklingua', $this->get(Command::class));
        }

        $this->registerModule(MigrationApi::class);

        if (is_admin()) {
            $this->registerModule(SettingsPage::class);
        }

        if (!$this->get(OperatingMode::class)->isActive()) {
            return;
        }

        $modules = array_merge(self::SITE_MODULES, is_admin() ? self::EDITOR_MODULES : []);

        $settings = $this->get(Settings::class);

        if (!$this->get(Request::class)->isPluginManagement()) {
            if ($settings->enabled('legacy_api')) {
                $modules[] = WpmlCompatibility::class;
            }

            if ($settings->enabled('polylang_api')) {
                array_push($modules, PolylangCompatibility::class, PolylangQueries::class, PolylangRestFields::class, PolylangHomeUrl::class, PolylangYoast::class);
            }
        }

        /**
         * Adds or removes features that run on a translated site.
         *
         * @param list<class-string<Module>|Module> $modules
         */
        foreach (apply_filters('docklingua_modules', $modules) as $module) {
            $this->registerModule($module);
        }

        add_action('plugins_loaded', fn () => $this->registerModule(Integrations::class), 1);
    }

    private function registerModule(mixed $module): void
    {
        $instance = is_string($module) ? $this->get($module) : $module;

        if ($instance instanceof Module) {
            $instance->register();
        }
    }
}
