=== Performant Quantity Calculator for WooCommerce ===
Tags: quantity calculator, materials calculator, building materials, measurement calculator, woocommerce
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Shoppers enter their measurements and get a materials list with the working shown. One click adds every item to the WooCommerce cart.

== Description ==

Performant Quantity Calculator for WooCommerce is in development and not yet released.

== Frequently Asked Questions ==

= How do I show a calculator on a product page? =

Put the shortcode in the product's description, for example `[performant_quantity_calculator id="123"]`. The Calculators screen shows each calculator's shortcode. In the block editor you can also add the "Quantity calculator" block.

= Can I use it from the command line? =

Yes. `wp performant-quantity list` lists your calculators. `wp performant-quantity calc <id> length=40 height=8` works out a live calculator's list. `wp performant-quantity check` runs the product check and prints the problems found.

= What happens to a page with a calculator when the plugin is deactivated? =

The shortcode's text shows on the page until you remove it or turn the plugin on again.

== Changelog ==

= 0.1.0 =
* In development.
* Without WooCommerce 11.2 or newer active, the plugin says so on the Plugins screen and does nothing else.
* The "Quantity calculator" block and the `[performant_quantity_calculator id="123"]` shortcode print a live calculator's form.
* Uninstalling removes the calculators and the plugin's options on every site, unless "Keep data" is on; products are never touched.
* "Copy diagnostics" at the foot of the Quantity Calculators screen and in Site Health → Info: counts, ids, problem codes and versions for support, with no formula, product name, typed value or price.
* A privacy-policy suggestion: the plugin stores nothing about shoppers.
