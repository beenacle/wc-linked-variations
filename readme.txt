=== WC Linked Variations ===
Contributors: beenacle
Tags: woocommerce, linked products, variations, product linking, swatches
Requires at least: 5.9
Tested up to: 7.1
Requires PHP: 7.4
WC requires at least: 6.0
WC tested up to: 11.3.1
Stable tag: 1.2.10
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Link separate WooCommerce products together by shared attributes and display them as variable-product-style switchers on product pages.

== Description ==

WC Linked Variations lets you group individual WooCommerce products and present them on product pages as if they were variations of the same product. Customers see buttons, dropdowns, or image thumbnails to switch between linked products — just like a variable product.

**Key features:**

* Link products manually or automatically via taxonomy (category, tag, or custom taxonomy)
* Link by any WooCommerce product attribute (color, size, material, etc.)
* Three display styles: buttons, dropdowns, image thumbnails
* Multi-attribute support (e.g. Color + Size simultaneously)
* Out-of-stock products shown as faded/disabled
* Shortcode support for page builders: `[wclv_links]`
* Extensible with action hooks and filters

== Installation ==

1. Upload the `wc-linked-variations` folder to `/wp-content/plugins/`
2. Activate the plugin through the Plugins menu in WordPress
3. Go to Products > Linked Variations to create your first group

== Frequently Asked Questions ==

= What product types does this work with? =
The plugin works with any WooCommerce product type — simple, external, grouped, etc.

= Can I link products by multiple attributes? =
Yes. When creating a group, select multiple attributes and the plugin will render one row per attribute on the product page.

= Does it work with page builders? =
Yes. Use the `[wclv_links]` shortcode inside any page builder element.

== Changelog ==

= 1.2.10 =
* Performance: a group's products, their meta and terms, and term ordering are now loaded in bulk. On a 50-product group the plugin's database queries per product page dropped from 176 to 10, making its overhead close to zero
* Tested with WordPress 7.1 and WooCommerce 11.3.1

= 1.2.9 =
* Database: the plugin now records its schema version and creates or updates its table automatically on the next page load after an update, instead of only on activation. On multisite, each site gets its table the first time it loads the plugin (previously only the site where it was activated did), and a deleted site's table is dropped with it
* Uninstall: now cleans up every site on a network, also removes trashed groups, and deletes all plugin options
* Accessibility: switcher rows are labelled for screen readers (a real label for the dropdown, a labelled group for buttons and swatches), the current option is marked with `aria-current`, and out-of-stock options announce "Out of stock"
* Security: taxonomy-based groups only accept product taxonomies, both when saving and when searching terms
* Admin: translated strings in the groups list columns are escaped
* Requires WordPress 5.9 or later (the built-in updater relies on a function WordPress 5.9 provides for PHP 7.4)

= 1.2.8 =
* Switcher: a value with no exact match for the current selection is now shown instead of hidden, linking to the closest match (the product sharing the most of the current values, with earlier attributes taking priority and in-stock products preferred). These options get a dashed border (`wclv-btn--closest` / `wclv-img-swatch--closest`). Return false from the new `wclv_link_closest_match` filter to hide them as before
* Switcher: out-of-stock options now link to their product, so shoppers can view it or sign up for back-in-stock alerts. They stay dimmed and struck through, using the new `wclv-btn--out-of-stock` / `wclv-img-swatch--out-of-stock` classes; in the dropdown style they are no longer disabled. Return false from the new `wclv_link_out_of_stock` filter to make them non-clickable as before
* Options passed to the `wclv_group_products` and `wclv_option_html` filters now include `is_exact`

= 1.2.7 =
* Performance: product pages no longer load every group and re-resolve every taxonomy-based group on each view. Group membership is cached in a single index that is rebuilt only when a group is saved, published or deleted, or when a product's status or terms change in a taxonomy a group uses
* Performance: the switcher loads each linked attribute's terms for the whole group in one query instead of looking them up per product and per option (a 50-product group went from about 600 term lookups per page view to 2 queries)

= 1.2.6 =
* Fix: the current product's value is now always highlighted as selected in each switcher row. Previously it showed as a plain link back to the same page whenever another product in the group with the same value was listed first
* Fix: only published groups are shown on the storefront. Draft, pending and trashed groups (including `[wclv_links group_id="…"]`) no longer render; publish a group to make it live
* Security: linked-variation groups now use WooCommerce's product capabilities, so only users who can manage products (administrators and shop managers) can create or edit them. Contributors and authors can no longer create groups; editors without product permissions lose access too

= 1.2.5 =
* Product selection: the admin picker now matches SKUs as well as product names, with SKU matches listed first, so products in a series that differ only by SKU can be found by typing it
* Product selection: each product in the picker shows its SKU alongside its name and ID, making near-identical names easy to tell apart

= 1.2.4 =
* Fix: variation selectors now respect custom term ordering created by third-party term-ordering plugins (e.g. Post Types Order / Taxonomy Terms Order), which store the position under the generic `order` term meta key. Term ordering is read from WooCommerce's native `order_{taxonomy}` key first and falls back to `order`, so both native and plugin-driven ordering are honoured
* Fix: permanently deleting a linked-variation group now removes its stored data instead of leaving an orphaned row (wired to `before_delete_post`; trashing is unaffected so restores stay lossless)

= 1.2.3 =
* Variation selectors now respect WooCommerce's custom term ordering (menu order) instead of product order; can be toggled with the `wclv_respect_menu_order` filter
* WordPress-native hardening: explicit text-domain loading on init, input unslashing at the save/import boundaries, `wp_kses_post()` on the filtered option markup, translator comments, Select2 stylesheet enqueued on the group screen, non-autoloaded dismissal flag, and complete option cleanup on uninstall

= 1.2.2 =
* Product selection: the admin picker can now link draft, pending, scheduled and private products, not just published ones — each non-published product is labelled with its status so it's clear what you're selecting
* Storefront: linked products are now shown only while published, keeping unpublished products out of the switcher (also fixes a previously-published product that was later unpublished still appearing to visitors)
* Added `wclv_search_product_statuses` and `wclv_is_product_displayable` filters

= 1.2.1 =
* In-plugin self-updater: install updates straight from GitHub Releases via Dashboard → Updates

= 1.2.0 =
* Add automated GitHub Releases build-and-publish workflow

= 1.1.1 =
* Move Iconic import tool from sidebar menu to auto-detecting admin notice
* Update tested compatibility to WordPress 6.9 and WooCommerce 10.6.2

= 1.1.0 =
* Add import tool for Iconic WooCommerce Linked Variations (Products > Import from Iconic)
* Declare HPOS compatibility with WooCommerce
* Add GitHub auto-update support

= 1.0.0 =
* Initial release
