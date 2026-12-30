<?php

/**
 * Functions plugins and themes expect from Polylang.
 *
 * phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- These names are the public API of Polylang.
 */

use DockLingua\Compat\Polylang\Facade\PolylangFacade;
use DockLingua\Compat\Polylang\PolylangApi;
use DockLingua\Compat\Polylang\PolylangSwitcher;
use DockLingua\Database\ElementType;
use DockLingua\Plugin;

defined('ABSPATH') || exit;

function docklingua_polylang(): PolylangApi
{
    return Plugin::instance()->get(PolylangApi::class);
}

if (!function_exists('PLL')) {
    function PLL() // phpcs:ignore WordPress.NamingConventions.ValidFunctionName -- Polylang API.
    {
        return Plugin::instance()->get(PolylangFacade::class);
    }
}

if (!function_exists('pll_the_languages')) {
    function pll_the_languages($args = [])
    {
        return Plugin::instance()->get(PolylangSwitcher::class)->render(is_array($args) || is_string($args) ? $args : []);
    }
}

if (!function_exists('pll_current_language')) {
    function pll_current_language($field = 'slug')
    {
        return docklingua_polylang()->field(docklingua_polylang()->current(), (string) $field);
    }
}

if (!function_exists('pll_default_language')) {
    function pll_default_language($field = 'slug')
    {
        return docklingua_polylang()->field(docklingua_polylang()->default(), (string) $field);
    }
}

if (!function_exists('pll_get_post')) {
    function pll_get_post($post_id, $lang = '')
    {
        return docklingua_polylang()->translation(ElementType::Post, (int) $post_id, $lang);
    }
}

if (!function_exists('pll_get_term')) {
    function pll_get_term($term_id, $lang = '')
    {
        return docklingua_polylang()->translation(ElementType::Term, (int) $term_id, $lang);
    }
}

if (!function_exists('pll_home_url')) {
    function pll_home_url($lang = '')
    {
        return docklingua_polylang()->homeUrl($lang);
    }
}

if (!function_exists('pll_register_string')) {
    function pll_register_string($name, $string, $context = 'Polylang', $multiline = false)
    {
        if (is_scalar($string)) {
            docklingua_polylang()->registerString((string) $name, (string) $string, (string) $context);
        }
    }
}

if (!function_exists('pll__')) {
    function pll__($string)
    {
        return is_scalar($string) ? docklingua_polylang()->translate((string) $string) : $string;
    }
}

if (!function_exists('pll_esc_html__')) {
    function pll_esc_html__($string)
    {
        return esc_html(pll__($string));
    }
}

if (!function_exists('pll_esc_attr__')) {
    function pll_esc_attr__($string)
    {
        return esc_attr(pll__($string));
    }
}

if (!function_exists('pll_e')) {
    /**
     * Translated strings may contain formatting, so the HTML allowed in post content is kept and everything else removed.
     */
    function pll_e($string)
    {
        echo wp_kses_post((string) pll__($string));
    }
}

if (!function_exists('pll_esc_html_e')) {
    function pll_esc_html_e($string)
    {
        echo esc_html((string) pll__($string));
    }
}

if (!function_exists('pll_esc_attr_e')) {
    function pll_esc_attr_e($string)
    {
        echo esc_attr((string) pll__($string));
    }
}

if (!function_exists('pll_translate_string')) {
    function pll_translate_string($string, $lang)
    {
        return is_scalar($string) ? docklingua_polylang()->translate((string) $string, $lang) : $string;
    }
}

if (!function_exists('pll_is_translated_post_type')) {
    function pll_is_translated_post_type($post_type)
    {
        return docklingua_polylang()->isTranslated(ElementType::Post, is_array($post_type) ? $post_type : (string) $post_type);
    }
}

if (!function_exists('pll_is_translated_taxonomy')) {
    function pll_is_translated_taxonomy($taxonomy)
    {
        return docklingua_polylang()->isTranslated(ElementType::Term, is_array($taxonomy) ? $taxonomy : (string) $taxonomy);
    }
}

if (!function_exists('pll_languages_list')) {
    function pll_languages_list($args = [])
    {
        return docklingua_polylang()->languagesList(is_array($args) ? $args : []);
    }
}

if (!function_exists('pll_set_post_language')) {
    function pll_set_post_language($id, $lang)
    {
        return docklingua_polylang()->setLanguage(ElementType::Post, (int) $id, $lang);
    }
}

if (!function_exists('pll_set_term_language')) {
    function pll_set_term_language($id, $lang)
    {
        return docklingua_polylang()->setLanguage(ElementType::Term, (int) $id, $lang);
    }
}

if (!function_exists('pll_save_post_translations')) {
    function pll_save_post_translations($arr)
    {
        return docklingua_polylang()->saveTranslations(ElementType::Post, (array) $arr);
    }
}

if (!function_exists('pll_save_term_translations')) {
    function pll_save_term_translations($arr)
    {
        return docklingua_polylang()->saveTranslations(ElementType::Term, (array) $arr);
    }
}

if (!function_exists('pll_get_post_language')) {
    function pll_get_post_language($post_id, $field = 'slug')
    {
        return docklingua_polylang()->field(docklingua_polylang()->elementLanguage(ElementType::Post, (int) $post_id), (string) $field);
    }
}

if (!function_exists('pll_get_term_language')) {
    function pll_get_term_language($term_id, $field = 'slug')
    {
        return docklingua_polylang()->field(docklingua_polylang()->elementLanguage(ElementType::Term, (int) $term_id), (string) $field);
    }
}

if (!function_exists('pll_get_post_translations')) {
    function pll_get_post_translations($post_id)
    {
        return docklingua_polylang()->elementTranslations(ElementType::Post, (int) $post_id);
    }
}

if (!function_exists('pll_get_term_translations')) {
    function pll_get_term_translations($term_id)
    {
        return docklingua_polylang()->elementTranslations(ElementType::Term, (int) $term_id);
    }
}

if (!function_exists('pll_count_posts')) {
    function pll_count_posts($lang, $args = [])
    {
        return docklingua_polylang()->countPosts($lang, is_array($args) ? $args : []);
    }
}

if (!function_exists('pll_insert_post')) {
    function pll_insert_post(array $postarr, $language)
    {
        return docklingua_polylang()->insertPost($postarr, $language);
    }
}

if (!function_exists('pll_update_post')) {
    function pll_update_post(array $postarr)
    {
        $id = wp_update_post($postarr, true);

        if (!is_wp_error($id) && isset($postarr['lang'])) {
            docklingua_polylang()->setLanguage(ElementType::Post, (int) $id, $postarr['lang']);
        }

        if (!is_wp_error($id) && isset($postarr['translations'])) {
            docklingua_polylang()->linkTranslations(ElementType::Post, (int) $id, $postarr['translations']);
        }

        return $id;
    }
}

if (!function_exists('pll_insert_term')) {
    function pll_insert_term(string $term, string $taxonomy, $language, array $args = [])
    {
        return docklingua_polylang()->insertTerm($term, $taxonomy, $language, $args);
    }
}

if (!function_exists('pll_update_term')) {
    function pll_update_term(int $term_id, array $args = [])
    {
        $term = get_term($term_id);
        $result = $term instanceof WP_Term ? wp_update_term($term_id, $term->taxonomy, $args) : new WP_Error('invalid_term', __('Empty Term.', 'docklingua'));

        if (!is_wp_error($result) && isset($args['lang'])) {
            docklingua_polylang()->setLanguage(ElementType::Term, $term_id, $args['lang']);
        }

        if (!is_wp_error($result) && isset($args['translations'])) {
            docklingua_polylang()->linkTranslations(ElementType::Term, $term_id, $args['translations']);
        }

        return $result;
    }
}
