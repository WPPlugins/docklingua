<?php

declare(strict_types=1);

namespace DockLingua\Admin\Screens;

use DockLingua\Admin\SettingsPage;
use DockLingua\Language\Language;
use DockLingua\Language\LanguageRepository;
use DockLingua\OperatingMode;
use DockLingua\Settings\ContentPolicy;
use DockLingua\Settings\Settings;
use DockLingua\Settings\TranslationMode;
use DockLingua\Strings\StringRepository;
use DockLingua\Url\SlugTranslator;
use WP_Post_Type;
use WP_Taxonomy;

defined('ABSPATH') || exit;

/**
 * Chooses which content is translated and what translations share with the original.
 */
final class ContentScreen implements SavableScreen
{
    private const HIDDEN_TYPES = ['nav_menu_item', 'revision', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_global_styles', 'wp_font_family', 'wp_font_face', 'acf-field', 'acf-field-group'];
    private const HIDDEN_TAXONOMIES = ['nav_menu', 'link_category', 'post_format', 'wp_theme', 'wp_template_part_area', 'wp_pattern_category'];

    public function __construct(
        private readonly Settings $settings,
        private readonly ContentPolicy $policy,
        private readonly LanguageRepository $languages,
        private readonly SlugTranslator $slugs,
        private readonly StringRepository $strings,
        private readonly OperatingMode $mode,
    ) {
    }

    public function id(): string
    {
        return 'content';
    }

    public function label(): string
    {
        return __('Content', 'docklingua');
    }

    public function isAvailable(): bool
    {
        return $this->mode->isActive();
    }

    public function render(): void
    {
        printf('<form method="post" action="%s">', esc_url(admin_url('admin-post.php')));
        SettingsPage::formFields($this->id());
        $this->renderTypes(__('Content types', 'docklingua'), 'post_types', $this->postTypes(), fn (string $name): TranslationMode => $this->policy->postTypeMode($name), $this->slugs->postTypeSlug(...));
        $this->renderTypes(__('Categories, tags and other groups', 'docklingua'), 'taxonomies', $this->taxonomies(), fn (string $name): TranslationMode => $this->policy->taxonomyMode($name), $this->slugs->taxonomySlug(...));
        $this->renderSharedProperties();
        submit_button(__('Save content settings', 'docklingua'), 'docklingua-button');
        echo '</form>';
    }

    public function fields(): array
    {
        return ['post_types', 'taxonomies', 'sync', 'slugs'];
    }

    public function save(array $input): string
    {
        $this->settings->update([
            'post_types' => $this->modes((array) ($input['post_types'] ?? []), $this->postTypes()) + (array) $this->settings->get('post_types'),
            'taxonomies' => $this->modes((array) ($input['taxonomies'] ?? []), $this->taxonomies()) + (array) $this->settings->get('taxonomies'),
            'sync' => array_map(static fn (string $property): bool => !empty($input['sync'][$property]), array_combine(array_keys($this->sharedProperties()), array_keys($this->sharedProperties()))),
        ]);

        $this->saveSlugs((array) ($input['slugs']['post_types'] ?? []), $this->postTypes(), SlugTranslator::postTypeStringName(...));
        $this->saveSlugs((array) ($input['slugs']['taxonomies'] ?? []), $this->taxonomies(), SlugTranslator::taxonomyStringName(...));
        delete_option('rewrite_rules');

        return __('The content settings were saved.', 'docklingua');
    }

    /**
     * @param array<string, WP_Post_Type|WP_Taxonomy> $types
     * @param callable(string): TranslationMode $mode
     * @param callable(string, string): string $slug
     */
    private function renderTypes(string $title, string $group, array $types, callable $mode, callable $slug): void
    {
        $languages = $this->languages->all();

        printf('<section class="docklingua-card"><h2>%s</h2><div class="docklingua-scroll"><table class="docklingua-table"><thead><tr><th scope="col">%s</th><th scope="col">%s</th>', esc_html($title), esc_html__('Name', 'docklingua'), esc_html__('Translation', 'docklingua'));
        array_walk($languages, static fn (Language $language) => printf(
            '<th scope="col">%s</th>',
            /* translators: %s: name of a language. */
            esc_html(sprintf(__('Address in %s', 'docklingua'), $language->nativeName))
        ));
        echo '</tr></thead><tbody>';

        foreach ($types as $name => $type) {
            printf('<tr><th scope="row">%s<span>%s</span></th><td><select name="%s[%s]" aria-label="%s">', esc_html($type->labels->name), esc_html($name), esc_attr($group), esc_attr($name), esc_attr(sprintf(
                /* translators: %s: name of a content type. */
                __('Translation of: %s', 'docklingua'),
                $type->labels->name
            )));

            foreach ($this->modeLabels() as $value => $label) {
                printf('<option value="%s"%s>%s</option>', esc_attr($value), selected($mode($name)->value, $value, false), esc_html($label));
            }

            echo '</select></td>';

            foreach ($languages as $language) {
                $this->renderSlug($group, $name, $type, $language, $slug($name, $language->code));
            }

            echo '</tr>';
        }

        echo '</tbody></table></div></section>';
    }

    private function renderSlug(string $group, string $name, WP_Post_Type|WP_Taxonomy $type, Language $language, string $slug): void
    {
        if ($slug === '') {
            echo '<td>—</td>';

            return;
        }

        printf(
            '<td><input type="text" name="slugs[%s][%s][%s]" value="%s" aria-label="%s"></td>',
            esc_attr($group),
            esc_attr($name),
            esc_attr($language->code),
            esc_attr(rawurldecode($slug)),
            /* translators: 1: name of a content type, 2: name of a language. */
            esc_attr(sprintf(__('Address of %1$s in %2$s', 'docklingua'), $type->labels->name, $language->nativeName))
        );
    }

    private function renderSharedProperties(): void
    {
        printf('<section class="docklingua-card"><h2>%s</h2><p>%s</p><fieldset class="docklingua-checks"><legend class="screen-reader-text">%1$s</legend>', esc_html__('Shared with the original', 'docklingua'), esc_html__('When the original is saved, its translations get the same:', 'docklingua'));

        foreach ($this->sharedProperties() as $property => $label) {
            printf('<label><input type="checkbox" name="sync[%s]" value="1"%s> %s</label>', esc_attr($property), checked($this->settings->syncs($property), true, false), esc_html($label));
        }

        echo '</fieldset></section>';
    }

    /**
     * @return array<string, string>
     */
    private function modeLabels(): array
    {
        return [
            TranslationMode::Translate->value => __('Translate', 'docklingua'),
            TranslationMode::Fallback->value => __('Translate, show the original when missing', 'docklingua'),
            TranslationMode::None->value => __('Same in every language', 'docklingua'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function sharedProperties(): array
    {
        return [
            'post_date' => __('Publication date', 'docklingua'),
            'taxonomies' => __('Categories and tags', 'docklingua'),
            'page_parent' => __('Parent page', 'docklingua'),
            'page_order' => __('Order', 'docklingua'),
            'page_template' => __('Template', 'docklingua'),
            'post_format' => __('Post format', 'docklingua'),
            'comment_status' => __('Comments on or off', 'docklingua'),
            'ping_status' => __('Pings on or off', 'docklingua'),
            'sticky' => __('Sticking to the front page', 'docklingua'),
            'password' => __('Password', 'docklingua'),
            'private_status' => __('Private status', 'docklingua'),
            'deletion' => __('Moving to the trash and back', 'docklingua'),
        ];
    }

    /**
     * @return array<string, WP_Post_Type>
     */
    private function postTypes(): array
    {
        $types = get_post_types(['public' => true], 'objects') + get_post_types(['show_ui' => true], 'objects');

        return array_diff_key($types, array_flip(self::HIDDEN_TYPES));
    }

    /**
     * @return array<string, WP_Taxonomy>
     */
    private function taxonomies(): array
    {
        $taxonomies = get_taxonomies(['public' => true], 'objects') + get_taxonomies(['show_ui' => true], 'objects');

        return array_diff_key($taxonomies, array_flip(self::HIDDEN_TAXONOMIES));
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, object> $types
     * @return array<string, string>
     */
    private function modes(array $input, array $types): array
    {
        $modes = [];

        foreach (array_intersect_key($input, $types) as $name => $value) {
            $modes[$name] = (TranslationMode::tryFrom((string) $value) ?? TranslationMode::None)->value;
        }

        return $modes;
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, WP_Post_Type|WP_Taxonomy> $types
     * @param callable(string): string $stringName
     */
    private function saveSlugs(array $input, array $types, callable $stringName): void
    {
        foreach (array_intersect_key($input, $types) as $name => $slugs) {
            $original = is_array($types[$name]->rewrite) ? trim((string) ($types[$name]->rewrite['slug'] ?? ''), '/') : '';

            foreach ($original === '' ? [] : array_intersect_key((array) $slugs, $this->languages->all()) as $language => $slug) {
                $slug = implode('/', array_map('sanitize_title', explode('/', trim((string) $slug, '/'))));

                if ($slug !== $this->currentSlug($types[$name], (string) $language)) {
                    $id = $this->strings->register(SlugTranslator::DOMAIN, $stringName($name), $original, '');

                    if ($this->strings->get($id)?->language === (string) $language) {
                        $this->strings->changeLanguage($id, '');
                    }

                    $this->strings->saveTranslation($id, (string) $language, $slug === $original ? '' : $slug);
                }
            }
        }
    }

    private function currentSlug(WP_Post_Type|WP_Taxonomy $type, string $language): string
    {
        return $type instanceof WP_Taxonomy ? $this->slugs->taxonomySlug($type->name, $language) : $this->slugs->postTypeSlug($type->name, $language);
    }
}
