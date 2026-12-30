<?php

declare(strict_types=1);

namespace DockLingua\Admin\Screens;

use DockLingua\Admin\SettingsPage;
use DockLingua\Content\MenuFactory;
use DockLingua\Database\ElementType;
use DockLingua\Database\TranslationRepository;
use DockLingua\Language\Language;
use DockLingua\Language\LanguageRepository;
use DockLingua\OperatingMode;
use DockLingua\Query\PostQueryFilter;
use WP_Error;
use WP_Term;

defined('ABSPATH') || exit;

/**
 * Shows which menus are translations of each other and creates the missing ones.
 */
final class MenusScreen implements SavableScreen
{
    public function __construct(
        private readonly TranslationRepository $translations,
        private readonly LanguageRepository $languages,
        private readonly MenuFactory $factory,
        private readonly OperatingMode $mode,
    ) {
    }

    public function id(): string
    {
        return 'menus';
    }

    public function label(): string
    {
        return __('Menus', 'docklingua');
    }

    public function isAvailable(): bool
    {
        return $this->mode->isActive() && current_user_can('edit_theme_options');
    }

    public function render(): void
    {
        $menus = $this->menus();

        printf('<section class="docklingua-card"><h2>%s</h2><p>%s</p>', esc_html__('Menus in each language', 'docklingua'), esc_html__('Places of the theme show the menu of the current language. Without one, the original menu is shown with translated links.', 'docklingua'));

        if ($menus === []) {
            printf('<p>%s</p></section>', esc_html__('This site has no menus yet.', 'docklingua'));

            return;
        }

        echo '<table class="docklingua-table"><thead><tr>';
        array_map(static fn (Language $language) => printf('<th scope="col">%s</th>', esc_html($language->nativeName)), $this->languages->all());
        echo '</tr></thead><tbody>';

        foreach ($this->originals($menus) as $menu) {
            $group = $this->translations->translations(ElementType::Term, $menu->term_id);
            echo '<tr>';

            foreach ($this->languages->all() as $code => $language) {
                $id = isset($group[$code]) ? $group[$code]->elementId : ($group === [] && $code === $this->languages->default() ? $menu->term_id : 0);
                echo '<td>';
                isset($menus[$id]) ? $this->renderLink($menus[$id], (string) $code) : $this->renderForms($menu, $language, $menus);
                echo '</td>';
            }

            echo '</tr>';
        }

        echo '</tbody></table></section>';
    }

    public function fields(): array
    {
        return ['menu', 'existing', 'language'];
    }

    public function save(array $input): string
    {
        $menus = $this->menus();
        $source = $menus[absint($input['menu'] ?? 0)] ?? null;
        $target = $menus[absint($input['existing'] ?? 0)] ?? null;
        $language = sanitize_key($input['language'] ?? '');

        if (!$source instanceof WP_Term || !$this->languages->has($language) || !current_user_can('edit_theme_options')) {
            return __('This menu cannot be translated.', 'docklingua');
        }

        if ($target instanceof WP_Term && $target->term_id !== $source->term_id) {
            $this->factory->link($source->term_id, $target->term_id, $language);

            return __('The menus were linked.', 'docklingua');
        }

        $result = $this->factory->create($source, $language);

        return $result instanceof WP_Error ? esc_html($result->get_error_message()) : __('The menu was created. Check its links and titles.', 'docklingua');
    }

    private function renderLink(WP_Term $menu, string $language): void
    {
        printf(
            '<a href="%s">%s</a>',
            esc_url(add_query_arg(['action' => 'edit', 'menu' => $menu->term_id, 'lang' => $language], admin_url('nav-menus.php'))),
            esc_html($menu->name)
        );
    }

    /**
     * @param array<int, WP_Term> $menus
     */
    private function renderForms(WP_Term $source, Language $language, array $menus): void
    {
        $free = array_filter($menus, fn (WP_Term $menu): bool => $menu->term_id !== $source->term_id && count($this->translations->translations(ElementType::Term, $menu->term_id)) < 2);

        printf('<form method="post" action="%s" class="docklingua-inline">', esc_url(admin_url('admin-post.php')));
        SettingsPage::formFields($this->id());
        printf('<input type="hidden" name="menu" value="%d"><input type="hidden" name="language" value="%s">', absint($source->term_id), esc_attr($language->code));

        if ($free !== []) {
            printf(
                '<select name="existing" aria-label="%s"><option value="0">%s</option>',
                /* translators: 1: name of a menu, 2: name of a language. */
                esc_attr(sprintf(__('Menu that translates %1$s into %2$s', 'docklingua'), $source->name, $language->nativeName)),
                esc_html__('New menu', 'docklingua')
            );
            array_walk($free, static fn (WP_Term $menu) => printf('<option value="%d">%s</option>', absint($menu->term_id), esc_html($menu->name)));
            echo '</select>';
        }

        printf('<button class="docklingua-button is-secondary">%s</button></form>', esc_html__('Add translation', 'docklingua'));
    }

    /**
     * @param array<int, WP_Term> $menus
     * @return list<WP_Term>
     */
    private function originals(array $menus): array
    {
        return array_values(array_filter($menus, function (WP_Term $menu) use ($menus): bool {
            $original = $this->translations->original(ElementType::Term, $menu->term_id);

            return $original === null || $original->elementId === $menu->term_id || !isset($menus[$original->elementId]);
        }));
    }

    /**
     * @return array<int, WP_Term>
     */
    private function menus(): array
    {
        $menus = get_terms(['taxonomy' => 'nav_menu', 'hide_empty' => false, PostQueryFilter::SKIP => true]);

        return is_array($menus) ? array_column($menus, null, 'term_id') : [];
    }
}
