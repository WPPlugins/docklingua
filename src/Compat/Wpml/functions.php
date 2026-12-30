<?php

/**
 * Functions other plugins and themes expect from a WPML-compatible plugin.
 *
 * phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- These names are a public API shared by multilingual plugins.
 */

use DockLingua\Compat\Wpml\Api;
use DockLingua\Plugin;

defined('ABSPATH') || exit;

if (!function_exists('icl_object_id')) {
    function icl_object_id($element_id, $element_type = 'post', $return_original_if_missing = false, $language_code = null)
    {
        return Plugin::instance()->get(Api::class)->objectId($element_id, (string) $element_type, (bool) $return_original_if_missing, $language_code);
    }
}

if (!function_exists('wpml_object_id_filter')) {
    function wpml_object_id_filter($element_id, $element_type = 'post', $return_original_if_missing = false, $language_code = null)
    {
        return icl_object_id($element_id, $element_type, $return_original_if_missing, $language_code);
    }
}

if (!function_exists('icl_get_languages')) {
    function icl_get_languages($arguments = '')
    {
        return Plugin::instance()->get(Api::class)->activeLanguages($arguments);
    }
}

if (!function_exists('icl_get_home_url')) {
    function icl_get_home_url()
    {
        return Plugin::instance()->get(Api::class)->homeUrl();
    }
}

if (!function_exists('wpml_get_home_url')) {
    function wpml_get_home_url()
    {
        return icl_get_home_url();
    }
}

if (!function_exists('icl_get_current_language')) {
    function icl_get_current_language()
    {
        return Plugin::instance()->get(Api::class)->currentLanguage();
    }
}

if (!function_exists('wpml_get_current_language')) {
    function wpml_get_current_language()
    {
        return icl_get_current_language();
    }
}

if (!function_exists('icl_get_default_language')) {
    function icl_get_default_language()
    {
        return Plugin::instance()->get(Api::class)->defaultLanguage();
    }
}

if (!function_exists('wpml_get_default_language')) {
    function wpml_get_default_language()
    {
        return icl_get_default_language();
    }
}

if (!function_exists('wpml_get_setting')) {
    function wpml_get_setting($key, $default = false)
    {
        return Plugin::instance()->get(Api::class)->setting((string) $key, $default);
    }
}

if (!function_exists('icl_get_setting')) {
    function icl_get_setting($key, $default = false)
    {
        return wpml_get_setting($key, $default);
    }
}

if (!function_exists('wpml_get_language_information')) {
    function wpml_get_language_information($unused = null, $post_id = null)
    {
        return apply_filters('wpml_post_language_details', null, $post_id);
    }
}

if (!function_exists('icl_register_string')) {
    function icl_register_string($domain, $name, $value, $allow_empty_value = false, $source_language = '')
    {
        return Plugin::instance()->get(Api::class)->registerString(
            is_array($domain) ? (string) ($domain['domain'] ?? '') : (string) $domain,
            (string) $name,
            (string) $value,
            (string) $source_language
        );
    }
}

if (!function_exists('icl_t')) {
    function icl_t($domain, $name, $value = false, &$has_translation = null, $disable_auto_register = false, $language = null)
    {
        $original = (string) $value;
        $translated = Plugin::instance()->get(Api::class)->translateString($original, (string) $domain, (string) $name, $language);
        $has_translation = $translated !== $original;

        return $translated;
    }
}

if (!function_exists('icl_translate')) {
    function icl_translate($domain, $name, $value = false, $allow_empty_value = false, &$has_translation = null, $target_language = null)
    {
        return icl_t($domain, $name, $value, $has_translation, false, $target_language);
    }
}

if (!function_exists('icl_st_is_registered_string')) {
    function icl_st_is_registered_string($domain, $name)
    {
        return Plugin::instance()->get(Api::class)->stringId((string) $domain, (string) $name) ?? false;
    }
}

if (!function_exists('icl_get_string_id')) {
    function icl_get_string_id($value, $domain, $name = false)
    {
        return Plugin::instance()->get(Api::class)->stringId((string) $domain, $name === false ? md5((string) $value) : (string) $name) ?? 0;
    }
}

if (!function_exists('icl_add_string_translation')) {
    function icl_add_string_translation($string_id, $language, $value = null)
    {
        Plugin::instance()->get(Api::class)->saveStringTranslation((int) $string_id, (string) $language, (string) $value);

        return (int) $string_id;
    }
}

if (!function_exists('icl_language_selector')) {
    function icl_language_selector()
    {
        do_action('wpml_add_language_selector');
    }
}
