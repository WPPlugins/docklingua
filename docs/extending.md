# Extending DockLingua

Classes live in `src/`, namespace `DockLingua\`. Add your filters at the top level of your plugin, not in a later hook: DockLingua reads them as soon as `plugins_loaded` starts.

## Support another add-on of WPML or Polylang

Implement `DockLingua\Migration\SourceAddon` (`WpmlAddon` for WPML) and register it with `docklingua_wpml_addons` or `docklingua_polylang_addons`:

```php
final class MediaAddon implements WpmlAddon
{
    public function slug(): string
    {
        return 'wpml-media-translation'; // directory of the plugin
    }

    public function purpose(): string
    {
        return __('Translated images and files.', 'my-plugin');
    }

    public function steps(): array
    {
        return []; // list of MigrationStep
    }
}

add_filter('docklingua_wpml_addons', static fn (array $addons): array => [...$addons, new MediaAddon()]);
```

The migration screen shows the add-on and switches it off with the others. Its steps run only while it is active: the data of an add-on that is switched off has no effect on the site. The main plugin is the exception, its steps always run. An add-on that nobody registered is still listed and switched off, with a note that its own data is not copied.

Loco Translate is registered as an add-on of both WPML and Polylang. Its step needs the languages of the site before they are copied, so it reads them from the source through `DockLingua\Migration\SourceLanguages` (locale => language code). An add-on that works with several source plugins can do the same.

## Support another translation plugin

Implement `DockLingua\Migration\TranslationSource` and register it:

```php
add_filter('docklingua_translation_sources', static fn (array $sources): array => [...$sources, new TranslatePressSource()]);
```

A plugin made of a main plugin and add-ons can extend `DockLingua\Migration\AddonSource`, as `WpmlSource` and `PolylangSource` do. It finds the installed add-ons, lists them and collects the steps of the active ones (`steps()`) and of all of them (`allSteps()`).

| Method | Meaning |
| --- | --- |
| `id()`, `label()` | Identifier and name |
| `isActive()` | The plugin translates the site now, so DockLingua stays on standby |
| `hasData()` | There is something to migrate, even if the plugin is switched off |
| `obstacle()` | Why the data cannot be migrated, e.g. a setting DockLingua does not support, or `null`. The migration screen shows it and does not start |
| `plugins()` | Plugins to switch off, dependent ones first |
| `steps()` | Data to copy, from the plugins that are active now |
| `allSteps()` | Steps of every plugin of the source, also switched off: the migration screen describes a finished migration with them |
| `leftovers()` | What is not copied, shown to the administrator |

`isActive()` runs on every request, so read only the list of active plugins in it.

## Write a migration step

- Extend `SingleStep` for a few settings, or `BatchStep` for a table with a numeric key.
- Only read the data of the source plugin. Never change or delete it.
- The same batch may run twice after an interrupted request, so use `INSERT ... ON DUPLICATE KEY UPDATE` or `INSERT IGNORE`.
- `importable()` must be equal to the number of records that `run()` reports as imported. The migration stops, with the old plugins still active, when fewer records arrive.

## Support a theme or a plugin on a translated site

Implement `DockLingua\Support\Module` (one method, `register()`) and add it with `docklingua_integrations`.

Queries are narrowed to the current language. Two query vars change it for a single query, also in `get_terms()`; they work only when set in code, never from an address:

| Query var | Meaning |
| --- | --- |
| `PostQueryFilter::SKIP` (`docklingua_all_languages`) | `true`: content of every language |
| `PostQueryFilter::LANGUAGE` (`docklingua_language`) | Code of the language to use instead of the current one |

## Other hooks

| Filter | Changes |
| --- | --- |
| `docklingua_modules` | Features that run on a translated site |
| `docklingua_screens` | Tabs of the admin page |
| `docklingua_rewrite_bases` | Translatable parts of addresses |
| `docklingua_alternate_links` | Addresses of language versions in the switcher and hreflang |
| `docklingua_language_home_url` | Home page of a language in the switcher |
| `docklingua_translate_home_url` | Whether `home_url()` gets the directory of the current language |
| `docklingua_home_url_allowed_callers`, `docklingua_home_url_denied_callers` | In Polylang mode: files and functions whose `home_url()` calls get, or never get, the home page of the current language |
| `docklingua_hreflang_links` | hreflang links of a page, URL per hreflang value |
| `docklingua_hide_empty_archive_link` | Whether a link to an archive with nothing in a language is left out, when the setting is on |
| `docklingua_field_rule` | What happens with a custom field in translations |
| `docklingua_copied_field` | Value of a custom field copied to a translation |
| `docklingua_flag_url` | Flag image of a language, for themes that show flags |
| `docklingua_sitepress_call` | Result of a WPML method that DockLingua does not have |

DockLingua provides the functions of WPML and Polylang, but does not run the filters of Polylang. Code that used them moves to these filters:

| Polylang filter | DockLingua filter |
| --- | --- |
| `pll_rel_hreflang_attributes` | `docklingua_hreflang_links` |
| `pll_hide_archive_translation_url` | `docklingua_hide_empty_archive_link` |
| `pll_home_url_white_list` | `docklingua_home_url_allowed_callers` |
| `pll_home_url_black_list` | `docklingua_home_url_denied_callers` |
| `pll_get_post_types`, `pll_get_taxonomies` | Content settings of DockLingua. The migration finds the types these filters added by the languages of their content. |

| Action | When |
| --- | --- |
| `docklingua_migration_completed` | The data is copied and the old plugins are off |
| `docklingua_translation_created` | A translation of a post was created |
| `docklingua_translation_saved` | The language or the group of an element has changed |
| `docklingua_post_synchronized` | A translation got the shared data of its original |
| `docklingua_string_translated`, `docklingua_strings_changed` | Texts have changed |
| `docklingua_language_switched` | The current language has changed within a request |
| `docklingua_settings_updated` | Settings were saved |
| `docklingua_flush_page_cache` | Page caches should be cleared |

## Run the tests

`tests/security.php` checks who may see and change translations. It creates its own users and posts and removes them at the end, but run it on a copy of a site:

```
wp eval-file wp-content/plugins/docklingua/tests/security.php
```
