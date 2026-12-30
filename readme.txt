=== DockLingua ===
Contributors: jacycha
Tags: multilingual, translation, language switcher, hreflang, woocommerce
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Translate content, texts, addresses and your shop with one plugin, and move from WPML or Polylang in a few clicks.

== Description ==

DockLingua translates a whole WordPress site: posts, pages, products, media, categories, menus, custom fields, texts of themes and plugins, addresses and shop emails. One plugin does the work that usually takes a main plugin and a set of add-ons.

= Moving from WPML or Polylang =

1. Activate DockLingua next to your translation plugin. As long as that plugin is active, visitors see no change.
2. Open DockLingua in the admin menu. You see which plugins will be switched off and how many records of each kind will be copied.
3. Start the migration. DockLingua copies the data, checks that everything arrived, and only then switches the old plugins off.

The data of the old plugins is never changed or deleted, so you can go back with one click.

From WPML, the migration covers WPML Multilingual CMS, WPML String Translation, WPML Multilingual & Multicurrency for WooCommerce (without extra currencies), Advanced Custom Fields Multilingual, Ninja Forms Multilingual and WPML SEO. Themes and plugins that call the public functions, filters, shortcodes and widgets of WPML keep working.

From Polylang, the migration covers Polylang, Polylang Pro, Polylang for WooCommerce and ACF Options for Polylang: languages, translations of posts, terms and menus, translated texts and settings, translated URL slugs, shop texts, emails and the language of orders. Themes and plugins that call the `pll_*` functions or `PLL()` keep working, and so do the `lang` and `translations` fields of the REST API. Filters of Polylang are not run: `docs/extending.md` lists the DockLingua filters that replace them. As in Polylang, a page keeps its own language: links to it, and visits to its address in another language, lead to the page itself. Queries also behave as in Polylang: `get_posts()` returns content of the current language, the `lang` argument chooses another one or, when empty, all of them, and hreflang links and the language switcher leave out empty archives.

Polylang must keep the language in a directory, e.g. `/en/`. Sites that use subdomains, separate domains or the `/language/` prefix are not migrated, and the migration screen says why.

= Moving from Loco Translate =

Loco Translate is migrated together with WPML or Polylang. Texts of themes, plugins and WordPress that you changed in Loco Translate are copied to DockLingua, also those used by scripts, and Loco Translate is switched off. Files that Loco Translate saved in the system or author location of a translation keep working without it.

= Features =

* Each language in its own directory, with translated parts of addresses.
* Languages hidden from visitors until their content is ready, also in the REST API.
* Language switcher as a shortcode: `[docklingua_switcher]`.
* Links between language versions for search engines (hreflang).
* Custom fields that are copied, translated or left alone, with support for Advanced Custom Fields.
* Translations of texts in themes, plugins, widgets and settings.
* A menu for each language.
* WooCommerce: translated shop pages, payment and shipping methods, one cart and one stock for all languages, emails in the language of the order.
* Separate values of ACF option pages for each language.
* Ninja Forms: translated fields, messages and emails.
* Filter Everything: a filter set for each language.
* WP-CLI: `wp docklingua status`, `wp docklingua migrate` and `wp docklingua rollback`.

= For developers =

Support for other translation plugins and add-ons can be added with filters. The file `docs/extending.md` describes how.

DockLingua is not affiliated with the authors of the plugins named here. Their names are used only to say what DockLingua works with.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/` or install it from the Plugins screen.
2. Activate it.
3. Open DockLingua in the admin menu. Migrate from your current translation plugin, or choose your languages.

Make a backup of the database before a migration.

== Frequently Asked Questions ==

= Which data is not migrated? =

The migration screen lists it before you start. From Polylang these are license keys, translated author biographies, fallback languages and synchronized posts of Polylang Pro, and translated slugs of archives, author and search pages and pagination. From Loco Translate these are plural forms of languages with more than two of them, plural forms of script texts, and translations into languages the site does not have.

= Does anything change on my site when I activate the plugin? =

Not while another supported translation plugin is active. DockLingua then only shows its own admin page.

= Can I undo the migration? =

Yes. "Bring the old plugins back" switches them on again. Their data was never touched. Translations you made after the migration stay in DockLingua only.

= Should I delete the old plugins after the migration? =

Yes, once you have checked the site. Plugins that are switched off still have their files on the server, and those files can contain security holes.

= What happens to my translations when I delete DockLingua? =

Posts and pages stay. Languages, links between translations and translated texts stay in the database too, unless you choose "Delete the data together with the plugin" in the settings.

= Does the plugin send data anywhere? =

No. When you add a language, WordPress downloads its own language pack from WordPress.org.

== Screenshots ==

1. The migration screen finds WPML, Polylang and Loco Translate and lists the plugins it will switch off and the data it will copy.
2. Before the migration starts, DockLingua names every plugin it will switch off.
3. After the migration: what was copied, which plugins were switched off, and a button to bring them back.
4. Languages, their addresses and the settings for hreflang links and the language switcher.
5. Texts of the theme and plugins, with filters and a search for new texts in the code.
6. Translations in the list of posts and in the block editor.
7. The same site in English and Polish, each at its own address.

== Changelog ==

= 1.0.0 =
* First version, with migrations from WPML, from Polylang, Polylang Pro and Polylang for WooCommerce, and from Loco Translate.
