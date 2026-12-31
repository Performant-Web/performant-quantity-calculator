=== Performant Quantity Calculator for WooCommerce ===
Contributors: performantweb
Tags: quantity calculator, materials calculator, building materials, measurement calculator, woocommerce
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
WC requires at least: 11.2
WC tested up to: 11.3
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Shoppers enter their measurements and get a materials list with the working shown. One click adds every item to the WooCommerce cart.

== Description ==

Performant Quantity Calculator for WooCommerce is a building materials calculator for WooCommerce. The store owner writes the estimating rules once for each calculator, as a formula for each product, and each formula is checked when it is saved. The shopper types a few measurements and gets a materials list: every item, how many of each, the working behind each quantity and what it costs. One click adds the whole list to the cart.

Who it is for:

* Store owners and manufacturers selling building products, who turn the estimating rules they already use into a calculator on their own shop, with no code. The quantities match their own spreadsheet, and the prices are the shop's prices.
* Shoppers, homeowners and contractors, who want to know what to buy for a project and how much of each.
* Agencies and developers, who add it to a client's store without slowing the site or breaking the cart.

What it does in version 0.1:

* Up to 50 calculators, each with up to 12 inputs, up to 20 lines, a waste allowance and a note.
* The owner's own formulas, checked when saved, with a test panel.
* Lines that point at simple products and at single variations of variable products.
* A materials list with the quantity, the working, WooCommerce's price, the line total, an estimated total and the stock state.
* Add every row to the cart in one click, with the classic and block cart, checkout and mini-cart.
* A block and a shortcode. It works on pages served from a page cache.

All of it is free: no account, no card, no key.

== Frequently Asked Questions ==

= How do I show a calculator on a product page? =

Put the shortcode in the product's description, for example `[performant_quantity_calculator id="123"]`. The Calculators screen shows each calculator's shortcode. In the block editor you can also add the "Quantity calculator" block.

= How do I let shoppers type feet and inches? =

Set the input's Type to "Feet and inches". The shopper types one field, such as `10 ft 6 in`, `10'6"` or `10.5`, and the calculator reads it as feet. If it can't read the text, it says "Enter feet and inches, such as 5 ft 6 in." Add a help line to show an example.

= How do I let shoppers switch units? =

On a number input, add up to 3 "Other units" and type how many of the input's own unit one of them is (for example, 3.28084 feet in a metre). The shopper then sees a drop-down after the field. No conversion table ships, so check the factor yourself.

= How do I write a formula? =

Use the calculator's input keys, numbers, the operators `+`, `-`, `*` and `/`, brackets, and the names `ceil`, `floor`, `round`, `abs`, `sqrt`, `min`, `max` and `pi`. Names are lower case, and there is no power operator, so write `x * x`. A formula that cannot be read is refused when you save it, and the test panel shows what the formula works out for sample values.

= Why is a quantity higher than my formula? =

A quantity is rounded up to a whole unit, so 4.2 becomes 5. A line's waste allowance adds to the amount before that rounding, and a line marked "sold in multiples of" is rounded up to the next multiple. The working under each row shows every step.

= Does it change my prices? =

No. Every price and line total is WooCommerce's own price for that product or variation, shown the way your shop shows prices. The calculator never changes a price.

= Which products can a line use? =

A line points at a simple product or at one variation of a variable product, and its quantity is a whole number. Grouped, external, subscription and bundle products cannot be used as lines.

= Can a calculator ask the shopper to pick an option? =

Yes. A choice input is a drop-down, such as a floor layout. Each option has a number your formulas use, and a line can be shown only for some options. The shopper sees the option names, never the numbers.

= Does it work with the cart and checkout blocks and with page caches? =

Yes. Adding the list works with the classic cart and the block cart, checkout and mini-cart. The calculator works on pages served from a page cache.

= Can I use it from the command line? =

Yes. `wp performant-quantity list` lists your calculators. `wp performant-quantity calc <id> length=40 height=8` works out a live calculator's list. `wp performant-quantity check` runs the product check and prints the problems found.

= What happens to a page with a calculator when the plugin is deactivated? =

The shortcode's text shows on the page until you remove it or turn the plugin on again.

= This calculator can't work out a list for these numbers. Change them, or contact the store. =

The numbers give a result that cannot be worked out, such as a division by zero, a square root of a negative number, or a quantity over 1,000,000. Change the numbers. If they look right, contact the store: the store owner can see the reason in the calculator's test panel.

= This calculator has been updated. Check your measurements, then press Calculate. =

The store owner changed the calculator after the page was loaded, so the numbers you typed were checked against the old version. Look at your measurements again, then press Calculate to see the new list.

= Can a calculator offer a sample? =

Yes. Under each item in the editor, "Offer a sample" takes a product you made in WooCommerce (a swatch, a tile), an optional label and a limit per order from 1 to 10. On the page, the shopper ticks "Add a sample of ..." and it is added to the cart with the list, at the product's own price and shipping class. Once the cart holds the limit, the sample says "Limit of <n> per order reached".

== External services ==

This plugin makes no request to another site, neither from your server nor from your visitors' browsers, and it loads nothing from a third party. It sends nothing to us.

== Privacy ==

The values a shopper types stay in that browser tab (its `sessionStorage`) until the tab closes, so the calculator can fill them back in; they are not sent to the site except in the calculation request the form already makes.

Cookies: the plugin sets none of its own. Adding items makes WooCommerce set its own cart and session cookies, as any add to cart does.

Personal data: the plugin keeps none. What a shopper types is used for the calculation and then thrown away on the site, except the latest failed calculation for each calculator, which is kept as the numbers typed and the time, with nothing that identifies who typed them.

== Uninstall ==

Uninstalling deletes the calculators, the plugin's options, its event log and its scheduled jobs, on every site of a network. To keep the calculators and the event log for a later reinstall, tick "Keep data when the plugin is deleted" on the Calculators screen before you uninstall. Products, carts and orders are never touched.

== Changelog ==

= 0.1.0 =
* In development.
* A shopper can switch the unit of an input and type feet and inches in one field; the editor has an "Other units" table and a "Feet and inches" type.
* A choice input shows as a drop-down on the page; a page held by a cache redraws it when an option was added.
* Copy on the list makes a draft copy of a calculator with its saved definition, checks its products, and opens it for editing.
* A line can offer a sample, an ordinary product with its own price: the editor has an "Offer a sample" part, and the page shows a "Samples" group with a check box for each.
* A row on sale shows its regular total struck through, and a list with a saving says "You save" the amount; prices are never changed.
* The calculator editor's Inputs and Items tables fit the screen at 1280 px and on a phone, and the empty last item shows the product search.
* Without WooCommerce 11.2 or newer active, the plugin says so on the Plugins screen and does nothing else.
* The "Quantity calculator" block and the `[performant_quantity_calculator id="123"]` shortcode print a live calculator's form.
* Uninstalling removes the calculators and the plugin's options on every site, unless "Keep data" is on; products are never touched.
* "Copy diagnostics" at the foot of the Quantity Calculators screen and in Site Health → Info: counts, ids, problem codes and versions for support, with no formula, product name, typed value or price.
* A privacy-policy suggestion: the plugin stores nothing about shoppers.
* The values a shopper types are kept in that browser tab only and filled back in when the calculator is drawn again in the tab (another page, back button, reload).
* On screens under 600 px wide, each row of the list shows the Quantity, Price and Total headings next to their numbers.
