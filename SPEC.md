# SPEC: Performant Quantity Calculator for WooCommerce

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-quantity-calculator-for-woocommerce` (free on WordPress.org when checked 2026-12-06; recheck before submission). The repository is `performant-quantity-calculator` |
| Status | draft |
| Category | store-operations |
| Last updated | 2026-12-25 |
| Minimum versions | WordPress 6.8, PHP 8.0, WooCommerce: the current release and the one before it (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-quantity-calculator.md` (figures of 2026-12-06), rechecked in §4 and §16 |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfqty_` (options, hooks, post type, meta); REST `performant-quantity/v1`; namespace `Performant\QuantityCalculator`; CLI `wp performant-quantity` |

## 1. One-liner

Shoppers enter their measurements and get a materials list with the working shown. One click adds every item to the WooCommerce cart.

(133 characters.)

## 2. The problem and who has it

A store that sells building products (blocks, flooring, decking, fencing, cladding) hears one question for every project: "how much do I need?" A wall, a deck or a floor takes several products, in quantities that follow from a few measurements. Today the shopper works it out by hand, phones the store, or uses a calculator that isn't connected to the shop, and then finds each product and types each quantity. A mistake costs a second delivery or a return.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Store owner or manufacturer selling building products | Turn the estimating rules they already use into a calculator on their own shop that fills the cart | A calculator set up without code; its quantities match their own spreadsheet; the prices are the shop's prices |
| Shopper (a homeowner or a contractor) | Find out what to buy for a project, and how much of each | Type the measurements, see every item, how many, why, and what it costs; add it all to the cart in one click |
| Agency or developer | Add it to a client's store without slowing the site or breaking the cart | Nothing loads on pages without a calculator; it works with the cart and checkout blocks, the classic cart, and a page cache |

## 3. Evidence: the pains we fix

From 47 one- and two-star reviews of the catalog's three plugins, keyword-tagged (factory research, 2026-12-06), and from the plugin pages, support forums and documentation read on the dates in §16.

| # | Pain | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | The basic job is paid. A review of the WooCommerce measurement plugin is titled "Basic usage locked on PRO version": shoppers typing their own sizes is a PRO feature there, and so are variations. Two calculator builders list their WooCommerce integration as a paid feature | [review, 2023-04-12](https://wordpress.org/support/topic/basic-usage-locked-on-pro-version/); [Flexible Quantity](https://wordpress.org/plugins/flexible-quantity-measurement-price-calculator-for-woocommerce/); [Cost Calculator Builder](https://wordpress.org/plugins/cost-calculator-builder/); [Stylish Cost Calculator](https://wordpress.org/plugins/stylish-cost-calculator/) | Calculators, shopper-typed measurements, variations and the cart are all in this plugin, with no account, key or card (F1 to F5) |
| P2 | A calculator answers "how much", and the shopper still has to fill the cart by hand. A store owner asked a quantity plugin's forum for boxes worked out from square metres and was told "out-of-the-box, unfortunately no". Manufacturers' own estimators give a list of materials and no way to order it | [thread, 2021-09-07](https://wordpress.org/support/topic/functionality-to-calculate-number-of-boxes-required-for-amount-of-square-meters/); [Nudura estimator](https://www.nudura.com/resources/nudura-estimator-tool); [Alleguard ICF Quick Estimator](https://alleguard.com/resource-library/icf-quick-estimator) | The list is made of the shop's own products, and one button adds every row to the cart (F4, F5) |
| P3 | The cart ends up with the wrong quantity or stock. The measurement plugin's forum has "Customers Can Order More Than Available Stock" (2026-04) and "Cart line silently disappears when adding the same product a second time" (2026-09); its changelog lists fixes for quantities and units changed in the request | [support forum](https://wordpress.org/support/plugin/flexible-quantity-measurement-price-calculator-for-woocommerce/); [changelog on the plugin page](https://wordpress.org/plugins/flexible-quantity-measurement-price-calculator-for-woocommerce/) | The store works out every quantity itself from the saved calculator; the browser sends only the measurements. Items go into the cart through WooCommerce's own add-to-cart, so its stock rules apply, and no price is ever changed (Must never 3 and 5, F5) |
| P4 | Crashes and "not working" (55% of the low-star reviews are crash or performance reports) | [review, 2025-04-07](https://wordpress.org/support/topic/bugs-identifes/); [review, 2020-04-13](https://wordpress.org/support/topic/its-not-working-121/) | A requirement check instead of a fatal error when WooCommerce is missing; the lifecycle and debug-log tests of the org pain suite; every formula is checked when it is saved, and a failure on the site is recorded and shown with its fix (F1, F6) |
| P5 | Billing, licensing and support complaints (57% and 38% of the low-star reviews) | [review, 2020-02-24](https://wordpress.org/support/topic/paid-version-is-as-just-simple/); [review, 2020-06-26](https://wordpress.org/support/topic/beware-of-customer-support/) | No account, no card, no key of ours; nothing in the plugin stops working (STANDARDS N6, N11). Copy diagnostics for support (F7) |

## 4. Competitors and our angle

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Cost Calculator Builder](https://wordpress.org/plugins/cost-calculator-builder/) | 20,000+ | 2026-11-09 (API, 12-06); "1 month ago" on the page copy of 2026-12-18; version 4.0.21 | 4.5/5 (393: 320 five-star, 20, 14, 6, 33 one-star; 10% are 1–2★) | A drag-and-drop builder for quote forms: unlimited forms, formulas with + − × ÷, 100+ templates, all in the free version | Its description lists WooCommerce integration among the Pro features; its documentation says that integration works with simple products only |
| [Flexible Quantity](https://wordpress.org/plugins/flexible-quantity-measurement-price-calculator-for-woocommerce/) | 2,000+ | 2026-12-02 (API, 12-06); version 2.4.1 on the page copy of 2026-11-24 | 4.3/5 (9: 7, 0, 1, 0, 1) | Sells one product by weight, length, area or volume, with many units, limits and increments, in the free version | Dimensions typed by the shopper, custom units such as box or pallet, and variations are listed under PRO. It prices one product by its measurement; it does not build a list of several products |
| [Stylish Cost Calculator](https://wordpress.org/plugins/stylish-cost-calculator/) | 1,000+ | 2026-11-25 (API, 12-06); version 8.6.9 on the page copy of 2026-12-01 | 4.8/5 (175: 159, 7, 2, 2, 5; 4% are 1–2★) | Quote forms with many field types and real-time totals | WooCommerce integration and PDF are labelled premium |
| [Measurement Price Calculator](https://woocommerce.com/products/measurement-price-calculator/) (WooCommerce Marketplace) | 6K+ | version 3.24.2; no date on the page | 3.7/5 (45 reviews) | A quantity mode: the shopper enters measurements and gets the number of boxes that meets or exceeds them. Works with the cart and checkout blocks | Paid only: $149 a year. Runs on the single product page, one product at a time, and not with product shortcodes |
| [Flooring Calculator for WooCommerce](https://wordpress.org/plugins/flooring-calculator/) | 10+ | "2 months ago" on the page copy of 2026-12-02; version 1.0.7 | no reviews | The closest free plugin in what it does: area to whole packs, always rounded up, with waste, variations, block cart and checkout, HPOS, and no paid version | One product at a time, with seven fixed quantity types; the owner cannot write a formula |

Two more free plugins do the one-product job and had fewer than 10 installs each when read on 2026-12-19: [SmartWidget Flooring Box Calculator](https://wordpress.org/plugins/smartwidget-flooring-box-calculator/) (simple products only) and [Layout Foundry Quantities](https://wordpress.org/plugins/layout-foundry-quantities/) (which shows its working as text).

**Our angle in one sentence:** the calculator for a whole project, not for one product: the store owner's own formulas turn a few measurements into a list of several products, with the working shown, added to the cart at the shop's own prices.

"How many boxes of this one product" is already done well and for free by the plugins above. We do not compete there: one calculator of ours with one line does that job, and the product page of a single item is not where we start.

**Parity with the closest free plugins.** Two tables, because no free plugin does this job: Flexible Quantity is the established WooCommerce plugin in this group, and Flooring Calculator for WooCommerce is the closest in what it does. Descriptions only (page copies of 2026-11-24 and 2026-12-02); neither plugin was installed.

Flexible Quantity, free version:

| Their free version | Ours | Where |
| --- | --- | --- |
| Price worked out by weight, dimension, area or volume | not doing: no price is ever changed | Must never 3 |
| A unit of measure per product, from lists for weight, length, area and volume | v0.1: each input carries a unit label the owner types; values are not converted between units | F1 |
| Minimum and maximum quantity, decimal increments | v0.1 for what the shopper types: smallest and largest value per input, and "whole numbers only"; cart quantities are always whole numbers; "sold in multiples of" per line | F1, F2 |
| New units and prices added to products | not doing: prices stay WooCommerce's | Must never 3 |
| Inventory per unit, quantity limit per product, sold individually | v0.1: WooCommerce's own stock, sold-individually and add-to-cart rules apply to every row | F4, F5 |
| Measurement setting templates | later: copying a calculator | §7 |
| Dashboard | v0.1: one screen | F6 |
| Units shown on its author's PDF invoices | not doing: the cart holds ordinary WooCommerce items, which any invoice plugin prints | — |
| *Listed under PRO:* dimensions typed by the shopper, with limits; the price shown before purchase; variations | v0.1 | F1, F4 |
| *Listed under PRO:* pricing tables, shipping class by quantity, custom units | not doing: pricing and shipping stay WooCommerce's | Must never 3 |

Flooring Calculator for WooCommerce (no paid version):

| Their free version | Ours | Where |
| --- | --- | --- |
| Area to packs, rolls, panels, pieces or containers, always rounded up; seven fixed quantity types | v0.1, by the owner's own formula for each line instead of fixed types | F2 |
| The total shown while the shopper types, with no calculate button | v0.1: the list and its estimated total update by themselves 0.4 seconds after typing stops; a Calculate button is there too | F4 |
| Two-way calculation (packs to area); plus and minus buttons that step by one pack | not doing: a list of several products has no single quantity to step | — |
| A hint such as "1 pack = 1.74 m²", and a line showing the area and packs with waste | v0.1: the working under every row | F2, F4 |
| A waste tick box per product, shop-wide waste defaults | v0.1: one waste allowance per calculator, switched on or off per line | F1 |
| A room calculator: length × width, perimeter, adhesive by area | v0.1: any inputs and formulas | F1, F2 |
| Live total including tax; the regular total and the saving on sale items | v0.1: line totals and an estimated total, shown the way the shop shows prices (with or without tax); the saving on sale items later | F4 |
| Notices for minimum quantities and for stock below the amount asked for | v0.1 | F4, F5 |
| A price suffix per variation; a note for goods sold by the metre | not doing: single-product displays | — |
| Remembers the entered area during the visit | later | §7 |
| A one-column mobile layout with large touch targets | v0.1 | F3 |
| The delivered area on each line in the cart, checkout, order, emails and invoices | later: recording the measurements on the order | §7 |
| Works in the classic and block cart and checkout; HPOS | v0.1 | §11 |
| Stock shown in m² | not doing | — |
| Respects minimum and maximum quantities and stock limits set by WooCommerce or other plugins | v0.1 | F5 |
| Settings per product in the product data panel; a product list column and filter; quick and bulk edit | not doing: settings live on the calculator, never on products | F1 |
| A settings page (waste defaults, on and off switches) | not doing: there is nothing shop-wide to set | F6 |
| Developer filters; no template overrides | v0.1: the hooks in §9 | §9 |
| Uninstalling removes its settings and leaves product data | v0.1: uninstalling removes the calculators unless "Keep data" is ticked; products are never touched | §14 |
| Translation ready, German included | v0.1: translation ready, no bundled translations | §11 |
| No external requests, no tracking, no personal data stored | v0.1 | §13 |

**Parity, v0.2.** The v0.1 tables above are not edited. These rows say what v0.2 does with the ones marked **later**, and with the unit rows:

| Their free version | Ours | Where |
| --- | --- | --- |
| Measurement setting templates | v0.2: copy a calculator, as a draft | F8 |
| The saving on sale items (Flooring Calculator) | v0.2: each row's regular total and saving, and the list's saving | F9 |
| A unit of measure per product, from lists (Flexible Quantity) | v0.2: the owner lists other units for an input and says how many of the input's own unit each one equals; the shopper switches; the store converts. No conversion table ships | F11 |
| Dimensions typed by the shopper (listed under PRO by Flexible Quantity) | v0.2: also feet and inches in one field | F11 |

**Parity, v0.3.** The v0.1 and v0.2 tables above are not edited. This row says what v0.3 does with the one row still marked **later** in the v0.1 table:

| Their free version | Ours | Where |
| --- | --- | --- |
| Remembers the entered area during the visit | v0.3: the values typed are kept in the shopper's own tab only, until it closes, and filled back in when the calculator is drawn again in that tab. Nothing is stored on the site or sent anywhere new. Not across tabs or visits | F13 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | Quantity Calculator for WooCommerce |
| Tags (up to 5) | quantity calculator, materials calculator, building materials, measurement calculator, woocommerce |
| Other phrases for the readme | building materials calculator for WooCommerce; materials list calculator; ICF block calculator; concrete block calculator; decking, fencing and cladding calculator; how much do I need |

How these were chosen: the plugins in §4 are named "calculator" and end "for WooCommerce"; "quantity calculator" says what this one works out and was free as a slug (factory research). `woocommerce` names a product we work with (NAMING rule 4). Search volumes were not measured (factory `research/METHOD.md`, known limits).

## 6. Must never

On top of STANDARDS §1. Checked against §4: rule 5 means the list comes from one request to the store instead of from the browser. The list still updates by itself while the shopper types (F4), as the closest free plugin's does, so the product is not worse.

1. **Round a quantity down.** A row's quantity is never less than the amount its formula gives (plus waste), and never less than a whole multiple of the line's "sold in multiples of". The one tolerance: an amount that, counted in multiples, is less than half a millionth above a whole number counts as that whole number, so that binary arithmetic cannot turn an exact 3 into 4 (F2, step 3).
2. **Show a quantity without its working.** Every row shows how its quantity was reached, in plain sight and not behind a click (F2, F4).
3. **Change a price.** The plugin stores no price, sets none and overrides none. A cart item it adds is an ordinary WooCommerce item at WooCommerce's price, identical to the same product added from its own page.
4. **Run a formula as code.** No `eval`, no PHP or JavaScript from a formula. The parser accepts numbers, input keys, `+ - * /`, brackets and the eight names listed in F2, and nothing else.
5. **Trust a product or a quantity sent by the browser.** A request carries the calculator's id and the typed values only. The store works out the products and quantities from the saved definition, for the list and again for the cart.
6. **Touch the cart unasked.** Items are added only when the shopper presses the button. Nothing already in the cart is removed or reduced.
7. **Contact another host.** The plugin makes no HTTP request of its own, from the server or from the browser, and loads nothing from a third party.
8. **Keep anything about a shopper.** No IP address, user id, cookie or session of ours, and no record of what was typed, with two exceptions: the latest calculation that failed, per calculator (the numbers typed and the time; F6), and the values typed, kept only in the shopper's own browser tab (`sessionStorage`) until it is closed, never sent anywhere else (F13).
9. **Do unbounded work** (STANDARDS N8). Calculators, inputs, lines and formula length are capped (§9), a request works through at most 20 lines, and the product check runs in batches.

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| Calculators: up to 50, each with up to 12 inputs and 20 lines, a waste allowance and a note | yes |
| The owner's own formulas, checked when saved, with a test panel | yes |
| Lines that point at simple products and at single variations of variable products | yes |
| The materials list: quantity, working, WooCommerce's price, line total, estimated total, stock state | yes |
| Add every row to the cart in one click; classic and block cart, checkout and mini-cart | yes |
| A block and a shortcode; works on pages served from a page cache | yes |
| Status header, daily product check, WP-CLI, Copy diagnostics, Site Health info | yes |

The plugin does the whole job for one store, and all of it is free: no account, no card, no key of ours.

**Not doing (v1), and why:**
- **Prices by measurement** (a price per square metre, pricing tables). That is a different job, done by the measurement plugins in §4, and it would break Must never 3.
- **Saving, emailing or printing a list.** It means storing what a shopper typed, and sending email. v0.1 keeps nothing about shoppers (Must never 8).
- **Recording the measurements on the order.** Later: it adds data to orders, which upgrade and uninstall would then have to look after.
- **A unit switch for the shopper (feet or metres), and feet and inches in one field.** Later. In v0.1 the owner chooses the unit of each input; feet and inches are two inputs.
- **Choice inputs (a dropdown) and lines that appear only for some answers.** Later. In v0.1 a line whose formula gives zero or less is left out of the list, which covers optional items.
- **Ready-made calculators.** The store owner knows their products; the formulas are theirs to write and check.
- **Automatic placement on product pages.** The shortcode goes in a product's description instead.
- **Grouped, external, subscription and bundle products as lines; decimal cart quantities.** A line is one simple product or one variation, in whole units.
- **Working out the list in the browser, and a version for browsers without JavaScript.** One implementation of the maths, on the server (Must never 5).
- **A calculator for sites without WooCommerce** (a quote or lead form). Quote-form builders do that.

**v0.2 scope** (written 2026-12-25 from the "Later" items above; the v0.1 table and list are not edited). It needs no outside connection, no new dependency and no new data about shoppers.

| Capability | In v0.2 |
| --- | --- |
| Copy a calculator (F8) | yes |
| The saving on sale items (F9) | yes |
| Choice inputs (a dropdown), and lines that appear only for some answers (F10); this does what the "Later" bullet above names | yes |
| A unit switch for the shopper, and feet and inches in one field (F11); this does what the "Later" bullet above names | yes |
| Sample orders: a line can offer a sample, an ordinary product with its own price, with a limit per order (F12) | yes |

A sample's price and shipping class are its product's own, set in WooCommerce: the plugin moves no money and sets no price (Must never 3). A sample is offered by a calculator's line, not by a product page: settings live on the calculator, never on products.

**v0.3 scope** (written 2026-12-31 from the one **later** row of the v0.1 parity table, decided in issue #162). It needs no outside connection, no new dependency and no new data kept about shoppers.

| Capability | In v0.3 |
| --- | --- |
| Remembers the values typed during the visit, in the shopper's tab only (F13) | yes |

**Not in v0.3:** remembering across tabs or visits (`localStorage`, a cookie), and remembering on the server.

**Not in v0.2:** a limit per customer on samples. It means reading a shopper's past orders, which would change the privacy statement (§13).

## 8. User flows and acceptance criteria

Each flow says where its code lives (namespace `Performant\QuantityCalculator`, under `src/`; scripts and styles under `assets/`), its empty and error states, and what it leaves out. Capability for every admin screen, route and action, unless a flow says otherwise: `manage_woocommerce` (filter `perfqty_capability`). v0.1 is done when every box is ticked.

**Build order.** Milestone 1: `Lifecycle` with the WooCommerce requirement check and feature declarations, `CalculatorType`, `Definition`, `Formula\Parser`, `Formula\Evaluator`, `Formula\Working`, `Inputs`, `Calculation`, the calculators fixture and the formula vectors (§12): the maths with no screen (F1's data, F2). Milestone 2: `ProductCheck`, `Problems` (reading and writing the problems, the check time and the failure, with the one-hour rule, so that a save and milestone 3's routes can call it), `Rest` with `POST /preview`, the editor with its test panel, and the screen with its list, its trash view, "Keep data" and four status lines: the two grey ones, the green one and the cap's amber one (F1, F6). The test panel's answer is the same JSON as F4's, and it is drawn by the list-drawing module that `calculator.js` also uses (one source file, `assets/src/list.js`, built into both scripts); that module is built here. Milestone 3: the block, the shortcode, `GET /calculators`, `POST /calculate` and the list on a page (F3, F4). Milestone 4: `POST /cart` and the cart (F5). Milestone 5: the product check job with "Check now", the red line and the other three amber lines of the status header, WP-CLI, diagnostics and the multisite suite (F6, F7). Open question 1 (§15) is settled in the first issue of milestone 3, question 3 in milestone 2, question 2 in milestone 4.

**Words used below.** A *calculator* is a post of type `perfqty_calc`. Its *definition* is the saved set of inputs, lines, waste allowance and note. An *input* is a number the shopper types; formulas know it by its *key*. A *line* is one product, or one variation, with the formula for how much of it is needed. *The amount* is what a line's formula gives, plus waste; *the quantity* is the whole number of units put in the cart. *The list* is the result of one calculation: one *row* for each line whose quantity is more than zero. *The working* is the text that shows how a row's quantity was reached. A calculator is *live* when its post status is `publish` and it has a valid definition; only live calculators appear on the site. *The form's version* is a short hash of the definition's inputs (F1): it tells the server whether the fields a page shows are still the calculator's.

**F1 Calculators and their definition.** Code: `CalculatorType` (post type, meta, the cap), `Definition` (the rules below, the version), `Admin\Editor`, `assets/editor.js`. A calculator is a post of type `perfqty_calc`: not public, not queryable on the front end, no archive, `show_ui` on, `show_in_menu` off, `show_in_rest` off (so the edit screen is the classic one with our meta box), supports the title only, no revisions; every post capability maps to `manage_woocommerce`. The list, the trash and the row actions are on our screen (F6); the add and edit screens are WordPress's own. WordPress's own list for the post type (`edit.php?post_type=perfqty_calc`) is not used: a request for it is redirected to our screen, which is also where WordPress lands after "Move to Trash" on the edit screen. So there is no Quick Edit or bulk edit. A calculator saved without a title is named "Calculator <id>".

The definition is one JSON object in the post meta `_perfqty_definition`:

| Field | Rules | Default |
| --- | --- | --- |
| `waste` | a percentage from 0 to 50, 2 decimal places at most | 0 |
| `note` | plain text, 300 characters at most, shown under every list | empty, which shows the default note (F4) |
| `inputs` | 1 to 12, in the order shown to the shopper | — |
| `inputs[].key` | 1 to 20 characters: a lower-case letter, then lower-case letters, digits or underscores; unique in the calculator; not `ceil`, `floor`, `round`, `abs`, `sqrt`, `min`, `max` or `pi` | suggested from the label by `editor.js` |
| `inputs[].label` | plain text, 1 to 80 characters | — |
| `inputs[].unit` | plain text, 20 characters at most, shown after the field ("ft", "m", "sq ft") | empty |
| `inputs[].min`, `inputs[].max` | numbers from −1,000,000,000 to 1,000,000,000; `min` is less than `max` | 0 and 100,000 |
| `inputs[].whole` | true or false: only whole numbers are accepted | false |
| `inputs[].default` | empty, or a number from `min` to `max` (whole when `whole` is true): the field starts with it | empty |
| `inputs[].help` | plain text, 200 characters at most, shown under the field | empty |
| `lines` | 1 to 20, in the order shown in the list | — |
| `lines[].product_id` | the id of a published simple product, or of one variation whose every attribute has a value (no "Any") | — |
| `lines[].label` | plain text, 80 characters at most | empty, which shows the product's name as WooCommerce gives it |
| `lines[].formula` | 1 to 500 characters, valid by F2, using only this calculator's input keys | — |
| `lines[].waste` | true or false: add the calculator's waste allowance to this line | true |
| `lines[].multiple` | a whole number from 1 to 10,000: "sold in multiples of" | 1 |
| `lines[].explain` | plain text, 200 characters at most, shown above the row's working | empty |

The meta `_perfqty_version` holds the form's version: the first 12 characters of the MD5 of the stored `inputs` JSON. It changes only when a save changes an input (its key, label, unit, limits, `whole`, default, help, or the order). A change to lines, formulas, the waste allowance or the note leaves it alone.

*The editor* is one meta box, "Calculator", on the edit screen: a table of inputs and a table of lines (add, remove, move up, move down, all by buttons that work from the keyboard), the waste allowance, the note, the shortcode to copy once the calculator is live, and the test panel. The product of a line is chosen with WooCommerce's own product search field (§15, question 3).

*Saving.* On `save_post_perfqty_calc`, after the meta box's nonce and the capability are checked, `Definition` checks what was typed, in the order of the table above.
- Valid: `_perfqty_definition` and `_perfqty_version` are stored, `_perfqty_draft` and `_perfqty_failure` are deleted, and the product check runs for this calculator (F6).
- Not valid: what was typed is stored as text in `_perfqty_draft`, and the stored definition stays as it was, so a live calculator keeps working while its owner fixes an edit. The editor then shows the draft, each error beside its field and all of them listed at the top, under "These changes are not live yet. Fix the errors and save." with a "Discard changes" link that deletes the draft. A calculator that has never had a valid definition cannot be published: whatever status is asked for, on any save and by any route, it is stored as a draft. Pending, private and scheduled calculators are not live; a password set on a calculator is ignored.

| Error | Text |
| --- | --- |
| no inputs, or no lines | "Add at least one input." / "Add at least one item." |
| a 13th input or a 21st line | "A calculator can have 12 inputs." / "A calculator can have 20 items." |
| a key that breaks its rule | "Use a lower-case letter, then letters, digits or underscores, 20 at most." |
| a key used twice | "Two inputs use the key "<key>"." |
| a reserved key | ""<key>" is a reserved word. Choose another key." |
| an empty label | "Enter a label." |
| `min` not less than `max` | "The smallest value must be less than the largest." |
| a default outside its range | "The default must be between the smallest and largest values." |
| a product that is missing, not published, or not a simple product or a variation | "Choose a simple product or one variation." |
| a variation with an attribute left as "Any" | "This variation leaves an attribute open. Choose a variation with every attribute set." |
| a formula error | the text from F2's table |
| `multiple` out of range | "Enter a whole number from 1 to 10,000." |
| `waste` out of range | "Enter a percentage from 0 to 50." |
| text over its limit | "<n> characters at most." |

*The test panel* has a field for each input and a Test button. It sends what is in the editor at that moment, saved or not, with the test values to `POST /preview`, and shows the list as a shopper would see it, or the errors. A test never records a failure (F6).

*The cap.* It is checked where a calculator is added or restored. A save is never refused by it, so a count over the cap can exist (two add screens opened at 49) until a calculator is trashed. With 50 calculators or more (every status except trash and auto-draft), "Add calculator" is disabled, the add screen shows the cap message with its fix (the `perfqty_max_calculators` filter) instead of the editor, and restoring a trashed calculator from our screen's trash view leaves it in the trash, with that message at the top of our screen.
- [ ] Given the Wall calculator of the fixture (§12) typed into the editor and saved, then `_perfqty_definition` holds 4 inputs and 4 lines, `_perfqty_version` is 12 characters, and the calculator can be published.
- [ ] Given a live calculator, when it is saved with a line's formula changed to `length *`, then the stored definition and version are unchanged, `_perfqty_draft` holds the edit, the editor shows "These changes are not live yet. Fix the errors and save." with the formula's error beside the field, and `POST /calculate` still answers with the old formula.
- [ ] Given that draft, when "Discard changes" is pressed, then `_perfqty_draft` is gone and the editor shows the stored definition.
- [ ] Given a new calculator with two inputs whose key is `length`, when Publish is pressed, then it is saved as a draft, not published, with "Two inputs use the key "length"."
- [ ] Given a line pointing at a variable product itself, a grouped product or a draft product, then the save is not valid, with "Choose a simple product or one variation."
- [ ] Given the test panel with length 40, height 8, openings 21 and corners 4 and nothing saved yet, then the panel shows the four rows of F2's worked example.
- [ ] Given 50 calculators, when the add screen is opened, then no editor is shown, only the cap message with the fix.
- [ ] Empty state (no calculators): our screen says "No calculators yet. Add one to turn measurements into a materials list." with the Add calculator button.

**F2 Formulas, amounts and quantities.** Code: `Formula\Parser` (text to a tree, or an error), `Formula\Evaluator` (a tree and input values to a number, or an error), `Formula\Working` (a tree and input values to the working), `Calculation` (the steps below).

*The language.* A formula is made of:
- numbers: digits with an optional decimal point and more digits (`5`, `5.33`, `0.5`); no exponent, no thousands separator, 15 characters at most;
- this calculator's input keys, and `pi` (3.141592653589793);
- `+`, `-`, `*`, `/`, a minus sign in front of a value, and brackets, with the usual order: brackets, then the leading minus, then `*` and `/`, then `+` and `-`, left to right. One minus sign may stand in front of any value, also after an operator (`length * -2`, `2 - -3`); two in a row (`--2`) and a plus sign in front of a value (`+2`) are not in the language;
- functions: `ceil(x)`, `floor(x)`, `round(x)` (to the nearest whole number, halves away from zero), `abs(x)`, `sqrt(x)`, and `min(…)` and `max(…)` with 2 to 10 values separated by commas;
- spaces, which are ignored. Names are lower case. There is no power operator in v0.1: write `x * x`.

Arithmetic is PHP's floating point (64-bit). Limits: 500 characters, 200 tokens, brackets and functions nested 20 deep.

| Stored slug | When | Text shown |
| --- | --- | --- |
| `empty` | nothing but spaces | "Enter a formula." |
| `too_long` | more than 500 characters or 200 tokens | "The formula is too long (500 characters at most)." |
| `bad_character` | a character the language doesn't have | "Unexpected "<character>" at position <n>." |
| `bad_syntax` | anything else the parser cannot read (a missing bracket, two operators together, two values together, a function name without brackets) | "The formula is incomplete or has a symbol out of place at position <n>." |
| `too_deep` | nesting over 20 | "The formula has too many brackets inside each other." |
| `wrong_count` | a function given the wrong number of values | ""<function>" takes <expected> value(s)." |
| `unknown_name` | a name that is not an input key, `pi` or a function | ""<name>" is not an input of this calculator." |

Those seven are found when a definition is checked, so a live calculator never has one. A formula gets one error: the checks run in the table's order, except that `bad_syntax`, `too_deep` and `wrong_count` are one pass that reports whichever it meets first, reading left to right. So `system('ls')` is `bad_character` (the quote), `1e3` is `bad_syntax` (a number followed by a name), `--2` and `+2` are `bad_syntax`, a number of 16 characters is `bad_syntax`, `width * 2` in a calculator with no `width` input is `unknown_name`, and so is `foo(2)` (a name followed by brackets is read as a function, and `foo` is not one). Three more can only happen with real numbers:

| Stored slug | When | Text in the failure record and the test panel |
| --- | --- | --- |
| `division_by_zero` | a divisor is zero | "A division by zero." |
| `sqrt_negative` | the square root of a negative number | "A square root of a negative number." |
| `too_large` | a value that is not finite, or a quantity over 1,000,000 | "A result that is too large." |

*From typed values to rows* (`Calculation`), for each line in order:
1. `value` = the formula with the typed values. An error from the second table stops the whole calculation (F4).
2. `amount` = `value × (1 + waste ÷ 100)` when the line's `waste` is true and the calculator's `waste` is more than 0; otherwise `amount` = `value`.
3. `t` = `amount ÷ multiple`, rounded to 6 decimal places (halves up).
4. When `t` is zero or less, the line gives no row.
5. `quantity` = `t` rounded up to the next whole number, times `multiple`. Over 1,000,000 is the `too_large` error.

*The working* (`Formula\Working`) is one line of text in up to three parts, joined with "; ":
1. the formula as written, with each key replaced by the typed value, `*` shown as ×, `/` as ÷ and `-` as −, then "= " and `value`;
2. when waste was added: "+ <waste>% waste = <amount>";
3. when `t` (step 3 of the list above) is not a whole number: "rounded up to <quantity>", or with a `multiple` above 1: "rounded up to a multiple of <multiple> = <quantity>".

The first part is written from the tree, not copied from the owner's text: one space on each side of `+`, `−`, `×` and `÷`; no space after a function's name, inside brackets or before a comma, and one after it; brackets wherever the owner wrote them, redundant ones included; a leading minus directly before its value; `pi` shown as "pi". Numbers in the working, typed values included, are shown with at most 4 decimal places, trailing zeros removed, through WordPress's `number_format_i18n()` (the site's locale, thousands separator included: 3179 is "3,179" in English).

*Worked example*, used in the tests: the Wall calculator (§12) has waste 10 and four lines. With length 40, height 8, openings 21 and corners 4:

| Line | Formula | Waste | Multiple | Working | Quantity |
| --- | --- | --- | --- | --- | --- |
| Standard block | `(length * height - openings) / 5.33` | yes | 1 | (40 × 8 − 21) ÷ 5.33 = 56.0976; + 10% waste = 61.7073; rounded up to 62 | 62 |
| Corner block | `corners * ceil(height / 1.33)` | no | 1 | 4 × ceil(8 ÷ 1.33) = 28 | 28 |
| Rebar | `length * 3 / 20` | yes | 10 | 40 × 3 ÷ 20 = 6; + 10% waste = 6.6; rounded up to a multiple of 10 = 10 | 10 |
| Adhesive | `(length * height - openings) / 750` | no | 1 | (40 × 8 − 21) ÷ 750 = 0.3987; rounded up to 1 | 1 |

- [ ] Given the worked example's values, then the four quantities are 62, 28, 10 and 1 and the four workings are exactly as in the table (English, default number format).
- [ ] Given every row of the formula vectors file (§12), then the parser and evaluator give the listed value or the listed error slug.
- [ ] Given the formula `(0.1 + 0.2) * 10` with no waste and multiple 1, then the quantity is 3, not 4.
- [ ] Given a formula whose value is 3.000001, then the quantity is 4.
- [ ] Given a formula whose value is 0, or −5, then the line gives no row.
- [ ] Given the formula `length / (height - 8)` and height 8, then the calculation stops with `division_by_zero`.
- [ ] Given the formulas `system('ls')`, `$x`, `length ^ 2`, `1e3` and `width * 2` (the calculator has no `width`), then each is refused when saved, with `bad_character`, `bad_character`, `bad_character`, `bad_syntax` and `unknown_name`, and nothing is executed.

**F3 Putting a calculator on a page.** Code: `Front\Embed` (with `assets/block.js`, the block's editor script), `assets/calculator.js`, `assets/calculator.css`. The block `performant/quantity-calculator` (rendered by the server; one attribute, `id`) and the shortcode `[performant_quantity_calculator id="123"]`. In the block editor, the block shows a list of the live calculators to choose from, fetched from `GET /calculators` when the block is inserted or selected, and then the calculator's name; the form itself is not drawn in the editor. A block that is already in the content when the editor opens, and has not been selected, shows "Quantity calculator #<id>" and makes no request.

For a live calculator the server prints: a form with one number field per input (its label, unit, help text and default; `inputmode="decimal"`), a Calculate button, an empty results region with `aria-live="polite"`, and an "Add to cart" button that is disabled until a list is shown. The form carries the calculator's id, the form's version and each input's `min`, `max` and `whole` as data attributes. The script uses those three only to set each field's `min`, `max` and `step` (`1` when `whole` is true, `any` otherwise) as hints for the browser's keyboard and arrows; the form has `novalidate`, the script checks nothing but that every field has a value, and the server alone decides what is a valid number (F4). The note is not in the page: it arrives with each list (F4), so the fields are the only part of a calculator that a cached page can hold out of date, and F4 says how that mends itself. For a logged-in visitor it also carries a REST nonce; for a logged-out visitor it carries none, so the page can be cached. No product, price or formula is in the page. A `<noscript>` line says "This calculator needs JavaScript."

`calculator.js` and `calculator.css` are enqueued only on a request that renders the block or shortcode. The CSS is scoped to the calculator's container, uses the theme's fonts and colours, and puts the form and the list in one column under 600 pixels wide. Two calculators on one page, or the same one twice, work independently.

| Case | Shown |
| --- | --- |
| The id is missing, not a calculator, or not live, and the visitor can manage calculators | "This calculator is not published." with a link to edit it when it exists |
| The same, for any other visitor | nothing |
| WooCommerce is not active or too old (§11) | nothing: the shortcode and the block stay registered, so that no shortcode text shows on a public page, and both print an empty string |
| In the block editor, no calculator is live | "No calculators are published yet.", with a link to our screen for a user who can manage calculators |
| In the block editor, the block's saved `id` is not in the answer of `GET /calculators` | "This calculator is not published.", with the list of live calculators to choose another |

To show a calculator on a product's page, the owner puts the shortcode in the product's description (the readme says so).
- [ ] Given a page without the block or shortcode, then the page has no markup, style or script of ours and +0 queries.
- [ ] Given a page with the block, viewed logged out, then the HTML contains no nonce, no product id and no price, and loads no file from another host.
- [ ] Given the shortcode with the id of a draft calculator, then a shop manager sees "This calculator is not published." and a logged-out visitor sees nothing.
- [ ] Given the block in a block theme, the shortcode in Elementor's shortcode widget, in the classic editor and in a product's description, then the calculator renders and calculates in each.
- [ ] Given a 400-pixel-wide screen, then the fields, the list and the buttons are in one column and no part scrolls sideways.
- [x] Given the calculator's markup, then every field has a `<label for>`; a field with an error has `aria-invalid="true"` and an `aria-describedby` pointing at its error text; a new list is put inside the results region that has `aria-live="polite"`; the Tab key goes through the fields, Calculate and "Add to cart" in that order; and axe-core reports no serious or critical violation. (How it sounds in a screen reader is checked by hand at release, QUALITY.md §7.)

**F4 The list.** Code: `Rest` (`POST /calculate`), `Inputs`, `Calculation`, `ProductCheck`, `assets/calculator.js`.

*What starts it.* Pressing Calculate, pressing Enter in a field, or 0.4 seconds passing after the last change to a field while every field has a value. A new request replaces one still in flight, and an answer to a replaced request is ignored. Nothing is requested when the page loads, even when every input has a default.

*The request.* `POST /calculate` with `{ "calculator": <id>, "version": "<version>", "inputs": { "<key>": "<typed text>", … } }`, 4 KB at most, with the `X-WP-Nonce` header when the page carried a nonce. The server, in order:
1. finds the calculator; not live: 404 `perfqty_not_found`;
2. compares the version with the calculator's form version. Different means the fields on the page are out of date (the page came from a cache, or was open while an input was edited): 409 `perfqty_changed`, whose data carries `form`: the current version and, for each input in order, its `key`, `label`, `unit`, `help`, `default`, `min`, `max` and `whole`. Nothing else is compared: a change to lines, formulas, the waste allowance or the note needs nothing from the page, and the answer simply uses the calculator as it is now;
3. checks the typed values (`Inputs`): every key of the definition must be present; a value is digits with an optional leading minus and one optional decimal separator, `.` or `,`, with 6 decimal places and 15 characters at most; it must be from `min` to `max`, and whole when `whole` is true. Keys the definition doesn't have are ignored. Any failure: 400 `perfqty_bad_input` with a message per field;
4. runs F2's steps; an error there: 422 `perfqty_formula_failed`, whose data carries `code` (the F2 slug) and `line` (the line's number), and the failure is recorded (F6). `POST /cart` and `POST /preview` give the same data. The shopper's page ignores both fields and shows the fixed text below; the test panel shows the slug's text and the line;
5. when the visitor is logged in, or the request carries a WooCommerce session cookie (one whose name starts with `wp_woocommerce_session_`), loads that shopper's session (`wc_load_cart()`; §15, question 1), so that the prices are that shopper's. For any other visitor it loads no session and sets no cookie, and the prices are those a new visitor to the shop sees. Then it loads each row's product once and gives the row its state (`ProductCheck`, below) and its prices;
6. answers 200 with `Cache-Control: no-store`: `{ "version", "rows": [ { "line", "label", "url", "quantity", "explain", "working", "state", "state_text", "price_html", "total_html" } ], "addable": <number of rows that are ok>, "total_html", "note" }`.

*A row's state*, the first matching line:

| Stored slug | When | Text shown in the row | Added to the cart |
| --- | --- | --- | --- |
| `unavailable` | the product is missing, not published, or not purchasable (`is_purchasable()`), or it is a variation whose parent is missing or not published | "Not available online" | no |
| `out_of_stock` | `is_in_stock()` is false | "Out of stock" | no |
| `short` | `has_enough_stock( quantity )` is false | "Only <stock quantity> in stock" | no |
| `limited` | the product is sold individually and the quantity is more than 1 | "Limited to 1 per order" | no |
| `ok` | otherwise | — | yes |

A row's `label` is the line's label; when that is empty, the product's name; when the product no longer exists, "Item <line number>". Its `url` is the product's address, and is empty for an `unavailable` row, which is shown without a link.

*Prices.* `price_html` is `wc_price( wc_get_price_to_display( $product ) )` and `total_html` is the same with the row's quantity, so both follow the shop's setting for showing prices with or without tax, and any price a plugin gives that shopper. The list's `total_html` is the sum of the `ok` rows' totals, each first rounded to the shop's price decimals, so it always equals the sum of the amounts shown; when taxes are on it is followed by WooCommerce's own "incl. tax" or "excl. tax" wording for that setting. Rows that are not `ok` show their quantity and working but no price, and are not in the total.

*What the shopper sees.* A table with the columns Item, Quantity, Price and Total. Under each item's label (a link to the product when the row has a `url`), its `explain` text when there is one, then its working. Under the table: "Estimated total: <total>. Delivery, discounts and final taxes are worked out in the cart.", then the answer's `note`: the calculator's note, or the default note when it is empty: "These quantities are estimates. Check them against your plans before you order." A note is always shown.

| State | Shown in the results region |
| --- | --- |
| Before a calculation | nothing; "Add to cart" disabled |
| Waiting for the answer | "Working out your list…" |
| A field changed after a list was shown | the list stays, greyed, and "Add to cart" is disabled until the new list arrives |
| 400 `perfqty_bad_input` | beside each field named: "Enter a number.", "Enter a whole number." or "Enter a number from <min> to <max>."; no list |
| 200 with no rows | "Nothing is needed for these measurements." |
| 404 `perfqty_not_found` | "This calculator is no longer available." |
| 409 `perfqty_changed` | the script redraws the fields in place from `form`, keeps what was typed for every key that still exists, uses the new version from then on, clears any list, and shows "This calculator has been updated. Check your measurements, then press Calculate." There is no reload, and no new request until the shopper changes a field or presses Calculate |
| 422 `perfqty_formula_failed` | "This calculator can't work out a list for these numbers. Change them, or contact the store." |
| 403 `rest_cookie_invalid_nonce` (WordPress's answer to a logged-in visitor whose nonce has expired) | "Your session has expired. Reload the page and try again." with a Reload button |
| The request failed, or any other answer | "The calculator could not reach the store. Try again." with a Retry button |

- [ ] Given the Wall calculator on a page and the worked example's values typed, then exactly one `POST /calculate` is sent 0.4 seconds after the last keystroke, and the list shows 4 rows with the quantities 62, 28, 10 and 1, each with its working, and "Estimated total: $592.99" (fixture prices 4.50, 6.25, 12.00 and 18.99; taxes off).
- [ ] Given length 400 with the other values unchanged, then the rows are 657, 28, 70 and 5; the Rebar row (stock 40) says "Only 40 in stock" and has no price; `addable` is 3; and the estimated total is $3,226.45.
- [ ] Given openings typed as `21,5`, then it is read as 21.5; given `21.5.1`, `1e3` or an empty field sent directly to the route, then the answer is 400 with "Enter a number." for that field.
- [ ] Given corners (whole numbers only) typed as 2.5, then "Enter a whole number." is shown beside it and no list.
- [ ] Given a page copy served from a page cache to a logged-out visitor, then the calculation works, and the prices in the list are the products' prices at the time of the request, not at the time the page was cached.
- [ ] Given a page loaded, or held by the lab's page cache, before a line's formula and the note were changed, then the next calculation answers 200 with the new formula's quantities and the new note, with no message and no reload.
- [ ] Given the lab's page cache holding a copy of the Wall calculator's page, and a fifth input `depth` added to the calculator afterwards, then a logged-out shopper's first calculation redraws the form with five fields, the four typed values kept, and "This calculator has been updated. Check your measurements, then press Calculate."; once depth is typed the list is shown; and a new visit to the same cached copy goes the same way. The cache is never purged.
- [ ] Given a visitor with no cookies at all, then the answer to `POST /calculate` has no `Set-Cookie` header.
- [ ] Given the shop shows prices including tax, with a 10% tax, then each price and total in the list is the tax-inclusive amount WooCommerce shows on the product page, and the total is followed by WooCommerce's "incl. tax" wording.
- [ ] Given every line's formula gives zero, then "Nothing is needed for these measurements." is shown and "Add to cart" stays disabled.
- [ ] Given a request body with a `product_id` or `quantity` field, then those fields are ignored and the answer is the same as without them.

**F5 Adding the list to the cart.** Code: `Rest` (`POST /cart`), `CartAdder`, `assets/calculator.js`. The button reads "Add <n> items to cart" when every row is `ok`, and "Add <n> of <m> items to cart" when some are not; it is disabled when `addable` is 0. Pressing it sends `POST /cart` with the same body as the last `POST /calculate`. The button is disabled while its own request runs.

The server repeats steps 1 to 5 of F4 with the same answers for the same failures, except that it always loads the session and the cart (`wc_load_cart()`; §15, question 1), and then, when no row is `ok`, answers 409 `perfqty_nothing_to_add`. Otherwise, for each `ok` row in order:
1. applies WooCommerce's filter `woocommerce_add_to_cart_validation` (with `true`, the product id, the quantity, and for a variation its id and attributes), as WooCommerce's own add-to-cart does, so that other plugins' quantity rules hold;
2. when that passes, calls `WC()->cart->add_to_cart()` with the product id and the quantity; for a variation, with the parent's id, the quantity, the variation's id and its attributes. No cart item data of ours is passed, so the item is the same as one added from the product's page, and WooCommerce adds the quantity to a line the cart already has for that product;
3. when the filter refuses or `add_to_cart()` returns false, the row is *not added*, with the error notice WooCommerce or the other plugin raised, tags removed, as its reason ("This item could not be added." when there is none).

Error notices raised during those calls are taken out of the session once they are copied into the answer, so they do not appear again on the next page; notices that were there before are left alone. The answer is 200 with `{ "added": [ { "label", "quantity" } ], "not_added": [ { "label", "quantity", "reason" } ], "cart_url" }`. `not_added` holds every row of this calculation that did not go into the cart: the rows that were not `ok`, with their state's text as the reason, and the rows refused in step 3. So a row that was `ok` in the list the shopper saw and is short of stock a minute later is named, not dropped silently.

Above the list, which stays as it was, the results region then shows "Added to your cart:" with each added row as "<quantity> × <label>"; when there are any, "Not added:" with each of those and its reason; and a "View cart" link. The shopper stays on the page. The script then tells the page that the cart changed, so that a mini-cart on the page updates without a reload (§15, question 2). Pressing the button again adds the list again, as WooCommerce's own button does.

| State | Shown |
| --- | --- |
| 200, every row added | above the list: "Added to your cart:", the rows, "View cart" |
| 200, some or all rows not added | the same, with "Not added:" and each reason ("Added to your cart:" is left out when nothing was added) |
| 409 `perfqty_nothing_to_add` | "None of these items can be added to the cart." |
| Any failure listed in F4 | F4's text for it |

- [ ] Given the worked example's list and an empty cart, when the button is pressed, then exactly one `POST /cart` is sent and the cart holds 4 lines with the quantities 62, 28, 10 and 1, the Corner block as the right variation, each at its product's own price, with no extra cart item data.
- [ ] Given the cart page built with the Cart block, and again with the classic cart shortcode, then those 4 lines are shown with the same quantities and the cart's subtotal is $592.99.
- [ ] Given length 400 (Rebar is `short`), then the button reads "Add 3 of 4 items to cart", and after pressing it the cart holds 3 lines and no Rebar, and "Not added:" lists "70 × Rebar" with "Only 40 in stock".
- [ ] Given the cart already holds 35 of the Rebar product (stock 40) and the worked example's list (Rebar 10), then Rebar is listed under "Not added:" with WooCommerce's own not-enough-stock message, the other three rows are added, the cart still holds 35 Rebar, and the next page shows no leftover error notice.
- [ ] Given another plugin refuses the Standard block through `woocommerce_add_to_cart_validation` (the lab's stub, §12), then that row is not added, with the stub's message as the reason, and the others are.
- [ ] Given the cart already holds 5 Standard blocks, then after adding the worked example's list it holds one Standard block line with 67.
- [ ] Given a logged-out shopper on a cached page, when the list is added and the cart page is opened, then the cart holds the items (the guest's session was kept).
- [ ] Given a request to `POST /cart` whose body names another product and a quantity of 1,000, then only the calculator's own rows, at the store's own quantities, are added.
- [ ] Given a page with the Mini-Cart block, and a classic theme with the cart widget, then after adding the list the count shown is the cart's new count without a reload.
- [ ] Given an order placed from that cart with HPOS on, and again with HPOS off, then the order's items and quantities are the cart's, and the plugin has read and written no order.

**F6 The screen, the product check and the status.** Code: `Admin\Screen` (CORE C3), `Status`, `Problems`, `Jobs` (`CheckJob` on CORE C5). WooCommerce → Quantity Calculators, one screen, rendered by the server, with no script of its own: every control on it is a link or a form posted to `Admin\Screen` with a nonce, and works without JavaScript.

- **Status header** (`Status`), the first matching line:

| Colour | Condition | Text | Cleared when |
| --- | --- | --- | --- |
| red | a live calculator has a line whose product is `unavailable` (the stored problems, below) | "<n> calculators have an item that can't be bought: <names>. Choose another product for that line, or publish the product." (the first 3 names, each a link to its editor) | the product check no longer finds it |
| amber | the last product check could not finish (its result in `perfqty_state`) | "The last product check stopped on <date>: <the database error>. Press Check now to try again." with "Check now" | a check finishes |
| amber | a live calculator's `_perfqty_checked` is more than 2 days old (the daily check is not running) | "The daily product check has not run since <date>." (the oldest of those times) with "Check now" | a check finishes |
| amber | a live calculator has a failure recorded in the last 7 days (when several have one, the calculator with the most recent failure is shown) | "<name> could not work out a list on <date>: <the F2 text>, in line <n>. Open it and try these numbers in the test panel: <key> = <value>, …" | 7 days pass, or the calculator is saved with a valid definition |
| amber | 50 calculators exist | "50 calculators is the limit." with the fix | the count is under the cap |
| green | live calculators exist | "<n> calculators live. Products last checked <date>." (the oldest `_perfqty_checked` among them, in the site's time zone) | — |
| grey | calculators exist and none is live | "No calculator is live yet. Publish one to use it on your site." | — |
| grey | no calculators | F1's empty state | — |

- **The list:** every calculator that is not in the trash, in a table: name (a link to its editor), status, inputs, lines, the shortcode, problems; each row has the actions Edit and Trash. The status is "Live" for a live calculator, "Changes not live" (`changes`) for a live calculator that also has a `_perfqty_draft`, and "Draft" (`draft`) for every other calculator, whatever its post status and whether or not it has a draft edit. Buttons: Add calculator, Check now.
- **The trash view:** a "Trash (<n>)" link above the list shows the trashed calculators with the actions Restore and Delete permanently. These actions, and Trash, are links to our screen with a nonce, handled by `Admin\Screen`. Delete permanently first shows a page of our screen that asks "Delete "<name>" for good? This cannot be undone." with Delete and Cancel buttons. A restore refused by the cap shows the cap message at the top of our screen.
- **Foot of the screen:** a tick box, "Keep data when the plugin is deleted" (off), with a Save button, and Copy diagnostics (F7). There is no settings tab: nothing is shop-wide.

*The product check* (`CheckJob`) looks at every live calculator, 10 calculators or 20 seconds per batch: it loads each line's product and stores, in the calculator's meta `_perfqty_problems`, a list of `{ "line": <n>, "code": "unavailable" }` for the lines F4's table would call `unavailable` (empty when none), and the time in `_perfqty_checked` (UTC). Stock states are not problems: they are the shop working as usual. It runs:
- once a day, scheduled only while at least one calculator is live (when the last one is unpublished or trashed the schedule is removed, so an idle site does nothing);
- when "Check now" is pressed or `wp performant-quantity check` is run;
- 60 seconds after a product or a variation is trashed or deleted, when a calculator is live and no run is already waiting;
- for one calculator, at once and without the job, when that calculator is saved.

"Check now" is a button in a form: it starts the job and returns to the screen. One run at a time: while a run is in progress the screen is drawn with the button disabled and the line "Checking products: <n> of <m> calculators done. Reload this page to see the result."; a "Check now" posted during a run starts nothing and returns to the screen with "A check is already running." A run that finishes writes one entry to the event log (CORE C6) with the number of calculators checked and problems found; a run that cannot finish writes a failure with the database error. There is nothing to cancel: a run on 50 calculators is 5 batches.

*A failure* is a calculation that stopped in F4 step 4. `Problems` stores the latest one per calculator in the meta `_perfqty_failure`: `{ "code", "line", "inputs", "time" }` (the F2 slug, the line's number, the typed values, UTC). To keep a public request from writing often, it is written only when the calculator has no failure recorded in the last hour. It is deleted when the calculator is saved with a valid definition, and by nothing else. Only `POST /calculate` and `POST /cart` record failures: the test panel and WP-CLI never do.
- [ ] Given each line of the status-header table, then the header shows that colour and text, and the higher line wins when two apply.
- [ ] Given a live calculator and one of its products moved to the trash, when the check runs, then `_perfqty_problems` names that line, the header is red with the calculator's name, and a shopper's list shows that row as "Not available online".
- [ ] Given that product restored and "Check now" pressed, then once the run has finished and the screen is reloaded, the problem is gone and the header is green.
- [ ] Given JavaScript switched off, then Trash, Restore, Delete permanently with its question, "Check now" and "Keep data" all work.
- [ ] Given two failing calculations of one calculator within an hour, then `_perfqty_failure` holds the first and exactly one meta write was made.
- [ ] Given no live calculator, then no check is scheduled; given one is published, then one daily check is scheduled; given it is trashed, then none is.
- [ ] Given a trashed calculator, then it is not in the list, it is in the trash view, Restore brings it back with its definition, and Delete permanently removes the post and all its meta.
- [ ] Given a request for `edit.php?post_type=perfqty_calc`, then it is redirected to our screen.
- [ ] Given a network of 3 sites with the plugin network-activated and a live calculator on one of them, then only that site has a daily check scheduled; after network deactivation none has.
- [ ] Given a subscriber or a logged-out request, then the screen, the editor and every route except `POST /calculate` and `POST /cart` answer 403 or 401; `GET /calculators` also answers an author who can edit posts.

**F7 WP-CLI, diagnostics and Site Health.** Code: `Cli`, `Status`, `Diagnostics`. A person at the shell counts as the owner.
- `wp performant-quantity list [--format=table|json|csv]`: columns `id`, `name`, `status` (`live`, `draft`, `changes`), `inputs`, `lines`, `problems` (a count), `checked`.
- `wp performant-quantity calc <id> <key>=<value>… [--format=table|json]`: runs F4's steps 1 and 3 to 5 for a live calculator, without loading a session and without recording a failure, and prints the columns `line`, `label`, `quantity`, `state`, `working`.
- `wp performant-quantity check`: runs the product check to the end in the CLI process and prints the problems found.
- Exit codes: 0 when the command finished (`calc` with rows that are not `ok`, or with no rows, included; `check` with problems found included: they are printed); 1 when it stopped on an error (a `calc` that ended in a formula failure, a check the database refused, a `check` started while another check is running, which prints "A check is already running."); 2 for a value we check and refuse (an id that is not a live calculator, a missing or unknown key, a value F4 step 3 refuses, an unknown `--format`); WP-CLI's own argument errors exit 1 before our code runs.

Copy diagnostics (CORE C8), on our screen and in Site Health → Info: the number of calculators by status; for each, its id, the number of inputs and lines, its problem codes and its failure's slug and date; the time of the last product check; WooCommerce's version, whether HPOS is on, and whether the cart and checkout pages use blocks or shortcodes. No formulas, product names, typed values or prices.
- [ ] Given `wp performant-quantity calc <id> length=40 height=8 openings=21 corners=4` for the Wall calculator, then the four rows of the worked example are printed and the exit code is 0.
- [ ] Given `calc` with `height=abc`, with `corners` left out, or for a draft's id, then nothing is calculated and the exit code is 2.
- [ ] Given the diagnostics text, then it contains no formula, product name or typed value.

### v0.2: F8 to F12

*Written 2026-12-25. Everything above is v0.1 and is not edited; this part adds to it, and where it says "v0.1" it means the text above. A calculator or request that uses none of the v0.2 fields behaves exactly as v0.1 says. v0.2 is done when every box of F8 to F12 is ticked, and none of v0.1's boxes has stopped holding.*

**Build order, v0.2.** Milestone 6: `Savings` and the sale lines of the list (F9). Milestone 7: `Admin\Duplicator` and the Copy link (F8). Milestone 8: choice inputs and conditional lines (F10): `Conditions`, the new `Definition` rules, `Inputs`, `Calculation`, the working's leading parts, the editor's option and condition fields, the form's drop-down, the new `form` data of 409, and the fixture `tests/fixtures/calculators-v02` (§12) with the Floor calculator minus its units and samples. Milestone 9 (after 8): units and feet-and-inches (F11): `Units`, the `Definition` rules, `Inputs`, the working, the form's unit select, the `units` field of the request. Milestone 10 (after 6 and 8): sample orders (F12): `Samples`, the `Definition` rules, the product check of samples, `CartAdder`, the list's samples, the editor's sample fields, `wp performant-quantity calc --samples`, diagnostics. Open question 6 (§15) is settled in the first issue of milestone 9, question 7 in the first of milestone 10. Capability for every admin screen, route and action is as for v0.1 (`manage_woocommerce`, filter `perfqty_capability`), the two public routes stay public, and the REST routes are the same four: nothing new is added to the API except the fields named below.

**Words used below.** A *choice input* is an input of type `choice`: a drop-down whose options each have a number. A *condition* is a line's `show_if`. A *sample* is a second product a line offers: an ordinary WooCommerce product (or variation) with its own price and shipping class. A *tick* is the shopper choosing a sample in the list.

**F8 Copying a calculator.** Code: `Admin\Duplicator` (the copy), `Admin\Screen` (the action and its nonce), `Admin\ScreenView` (the link). Each row of our screen's list (F6) whose calculator has a stored `_perfqty_definition` gets a third action, "Copy", a link to our screen with a nonce; `Admin\Screen` checks the capability and the nonce and hands the work to `Duplicator`. A calculator that never had a valid definition has no Copy action.

The copy is a new post of type `perfqty_calc`, status `draft`, titled "Copy of <name>" ("Copy of Calculator <id>" when the source has no title), whose `_perfqty_definition` and `_perfqty_version` are the source's as stored. Not copied: `_perfqty_draft` (the copy starts from what is live), `_perfqty_problems`, `_perfqty_checked`, `_perfqty_failure` and the post status. The product check then runs for the copy at once, as after a valid save (F1). The browser goes to the copy's edit screen. The source is not changed. The cap (F1) is checked where a copy is made, as for "Add calculator". There is no script: Copy is a link and works without JavaScript.

| Case | Shown |
| --- | --- |
| The source has been deleted or trashed since the screen was drawn | our screen, with "That calculator is not there any more." |
| The source has no stored definition (a forged link) | our screen, with "That calculator can't be copied until it has a valid definition." |
| 50 calculators or more | our screen, with the cap message and its fix (F1); nothing is created |
| A missing or wrong nonce | WordPress's own "The link you followed has expired." page; nothing is created |
| A user without the capability, or a logged-out request | 403, or the login page; nothing is created |
- [x] Given the Wall calculator and Copy pressed, then there is a new draft "Copy of Wall" whose `_perfqty_definition` and `_perfqty_version` equal the Wall's, with no `_perfqty_draft`, `_perfqty_problems` or `_perfqty_failure` of the Wall's, the browser is on the copy's edit screen, and the Wall is as it was.
- [x] Given that copy published without a change, then `POST /calculate` for it gives the same four rows as the Wall for the worked example's values.
- [x] Given a live calculator that also has a `_perfqty_draft`, then its copy holds the stored definition and no draft.
- [x] Given 50 calculators, then Copy creates nothing and our screen shows the cap message with the fix.
- [x] Given a calculator that never had a valid definition, then the list has no Copy link for it, and a forged Copy request creates nothing and shows "That calculator can't be copied until it has a valid definition."
- [x] Given a request with a missing nonce, a subscriber, or no login, then nothing is created.
- [x] Given JavaScript switched off, then Copy works.

**F9 Sale savings.** Code: `Savings` (regular price, row saving, list saving), `ProductCheck` (calls it with the prices it has already loaded), `assets/src/list.js` (drawing). F4's rows and list carry three more fields, and nothing a v0.1 field says changes.

For an `ok` row (and, from F12, a ticked `ok` sample) whose product `is_on_sale()` and has a regular price, `regular_total_html` is `wc_price( wc_get_price_to_display( $product, [ 'price' => regular price, 'qty' => quantity ] ) )` and `saving_html` is the difference from the row's total, each amount first rounded to the shop's price decimals. For every other row both are empty. The list's `saving_html` is the sum of the rows' savings, empty when it is zero. So both follow the shop's setting for showing prices with or without tax, a scheduled sale starts and ends at the time of the request, and a variation uses its own prices. A saving is only shown: no quantity, price, total or cart item is changed by it (Must never 3).

What the shopper sees: in a row that has a saving, the total cell shows the regular total struck through (preceded by the visually hidden words "Regular total:") and then the total; under "Estimated total: …" comes "You save <saving>." A row without a saving, and a list without any, look as in v0.1 (no empty element). Rows that are not `ok` show no saving. Empty and error states: none of its own; permissions as F4.
- [x] Given Sale brick (regular 10.00, sale 7.50) in a row of 16, then the row shows the regular total $160.00 struck through, the total $120.00, and the list says "You save $40.00."
- [x] Given a list with no product on sale, then no regular total, no "You save" line and no empty element are in the page, and the answer's three fields are empty strings.
- [x] Given prices shown including a 10% tax, then each regular total, total and saving is a tax-inclusive amount, and the saving is the difference of the two amounts shown.
- [x] Given a sale that ends between two requests, or one that starts in the future, then the list has no saving.
- [x] Given a row that is not `ok` and on sale, then it shows no saving and adds nothing to the list's saving.
- [x] Given any list, then the estimated total, quantities and cart items are exactly what they are with the sale prices alone.

**F10 Choice inputs, and lines that appear only for some answers.** Code: `Definition` (the rules), `Inputs` (the typed choice), `Conditions` (whether a line is shown), `Calculation` (step 0), `Formula\Working` (the leading part), `Admin\EditorForm`, `Admin\EditorChoice` and `assets/src/editor.js`, `assets/src/editor-options.js`, `assets/src/editor-choice.js` (the fields), `Front\Embed` and `assets/calculator.js` (the drop-down).

*The definition.* New fields, all optional; a stored v0.1 definition has none of them and needs no migration:

| Field | Rules | Default |
| --- | --- | --- |
| `inputs[].type` | `number`, `choice` or `feet_inches` (F11) | `number` |
| `inputs[].options` | for `choice` only: 2 to 20 options, in the order shown | — |
| `inputs[].options[].key` | the same rule as an input key, but the reserved words are allowed; unique in the input | suggested from the label by `editor.js` |
| `inputs[].options[].label` | plain text, 1 to 80 characters | — |
| `inputs[].options[].value` | a number from −1,000,000,000 to 1,000,000,000, 6 decimal places at most: what a formula sees | — |
| `inputs[].default` (choice) | empty, or an option's key | empty |
| `lines[].show_if` | empty (the line is always shown), or `{ "input": "<key of a choice input>", "is": [ "<option key>", … ] }` with 1 option or more, each an option of that input | empty |

A choice input has no `min`, `max`, `whole` or `unit`; they are dropped when it is saved. The form's version hashes the stored `inputs`, so a changed option changes it; a changed `show_if` does not.

| Error | Text |
| --- | --- |
| a type that is not one of the three | "Choose a type." |
| fewer than 2 options, or more than 20 | "Add at least two options." / "A choice can have 20 options." |
| an option key that breaks the rule | F1's key text: "Use a lower-case letter, then letters, digits or underscores, 20 at most." |
| an option key used twice | "Two options use the key "<key>"." |
| an empty option label | "Enter a label." |
| an option value that is not a number in range | "Enter a number for this option." |
| a default that is not an option's key | "Choose one of the options as the default." |
| a `show_if` whose input is not a choice input of this calculator | "Choose a choice input for this condition." |
| a `show_if` with no answer, or an answer that is not an option of that input | "Choose at least one of the input's options." |

*Typed values (F4 step 3).* A choice input's typed text is an option's key; anything else, or nothing, is a bad input: "Choose an option." The formula sees the option's `value`. *The calculation (F2).* A new step 0 runs before step 1 for each line: when the line has a `show_if` and the typed key is not in `is`, the line gives no row, and its formula is not run: so it cannot cause an error. Line numbers stay those of the definition. *The working.* For each choice input whose key the line's formula uses, a leading part "<input label>: <option label> = <value>" comes before the formula part (in the order of the inputs; the numbers as in F2); F11 adds more leading parts of the same kind. *The product check (F6)* still looks at every line, shown or not.

*The page (F3).* A choice input is a `<select>` with its `<label for>`, the options in order, and, when there is no default, a first empty option "Choose…" that counts as no value. It has no `min`, `max` or `step` data. The 409 answer's `form` carries, for each input, `type` and, for a choice, `options` (each `key` and `label`; never the values), so a cached page's drop-down is redrawn in place like any field. *The editor.* An input's Type select; under a choice input a table of options (add, remove, move up, move down, by buttons that work from the keyboard); under each line "Show only when", with a select of the calculator's choice inputs and a check box for each of its options.

| State | Shown |
| --- | --- |
| A choice not yet made | beside the field: "Choose an option." (from `perfqty_bad_input`); no list |
| Every line hidden by the answers | "Nothing is needed for these measurements." |
| No choice input in the calculator | nothing changes from v0.1 |
- [ ] Given the Floor calculator of the v0.2 fixture (§12), length 10.5, width 13.12336 and layout Straight, then the rows are Tile 38 and Adhesive 2, with no Trim row, and the Tile's working is "Layout: Straight = 1; 10.5 × 13.1234 × 1 ÷ 4 = 34.4488; + 10% waste = 37.8937; rounded up to 38".
- [ ] Given the same with layout Diagonal, then the rows are Tile 44, Adhesive 2 and Trim 16, and the Trim's working is "(10.5 + 13.1234) × 2 ÷ 3 = 15.7489; rounded up to 16".
- [ ] Given Trim's formula changed to `length / (width - width)`, then Straight gives the two rows with no error, and Diagonal answers 422 `perfqty_formula_failed` with `code` `division_by_zero` and `line` 3.
- [ ] Given layout sent empty, or as a key that is not an option, then the answer is 400 with "Choose an option." for that field.
- [ ] Given each row of the F10 error table, then the save is not valid with that text beside the field.
- [x] Given a page held by the lab's cache, and an option added to the layout input afterwards, then the first calculation redraws the drop-down with the new option, keeps the typed values, and shows F4's "This calculator has been updated…" text.
- [x] Given a page with the Floor calculator, then the drop-down has a label tied to it with `for`, and sends only the option key: no option value, product id or price.
- [x] Given a page with the Floor calculator, then axe-core reports no serious or critical violation. (`a11y.spec.ts`.)
- [ ] Given every v0.1 criterion, then it still holds.

**F11 A unit switch, and feet and inches in one field.** Code: `Units` (conversion and the feet-and-inches reading), `Inputs`, `Definition`, `Formula\Working`, `Front\Embed`, `assets/calculator.js`, `assets/src/editor.js`. The plugin ships no conversion table: the owner types the factor.

*The definition.*

| Field | Rules | Default |
| --- | --- | --- |
| `inputs[].units` | for a `number` input: 0 to 3 other units | none |
| `inputs[].units[].unit` | plain text, 1 to 20 characters, different from the input's own `unit` and from the other units | — |
| `inputs[].units[].factor` | a number from 0.000001 to 1,000,000, 6 decimal places at most: how many of the input's own unit one of this unit is | — |
| `inputs[].type` = `feet_inches` | the value is in feet; the stored `unit` is "ft"; `min` is 0 or more; `whole` is false; no `units` | — |

| Error | Text |
| --- | --- |
| a 4th other unit | "A unit switch can have 3 other units." |
| an empty, over-long or repeated unit | "Enter a unit name (20 characters at most) that is different from the others." |
| a factor out of range | "Enter a factor from 0.000001 to 1,000,000." |
| `whole` with a unit switch | "Whole numbers can't be combined with a unit switch." |
| `feet_inches` with `whole`, a unit switch or a `min` below 0 | "Feet and inches can't be limited to whole numbers." / "Feet and inches can't have a unit switch." / "The smallest value must be 0 or more." |

*The request (F4).* An optional `units` object: `{ "<key>": <n> }` where `n` is 0 for the input's own unit, or 1 to 3 for the other units in order; an input left out is in its own unit. A key that has no units, or an `n` that is not one of its units, is a bad input: "Choose a unit." Keys the definition does not have are ignored. The unit is part of what the shopper typed, as the number is: no product, quantity, price or factor is sent. *Step 3 of F4 then reads a value in its chosen unit* (the same rules for digits, 6 decimals and 15 characters), multiplies it by the factor, and checks the product against `min` and `max` and the rest as in v0.1. A bad value beside a field with another unit than its own shows "Enter a number from <min> to <max>." with both limits divided by the factor and shown with at most 4 decimals, the smallest rounded up and the largest rounded down, so a number the text allows is always accepted.

*Feet and inches.* A `feet_inches` input reads the typed text (15 characters at most) as an optional feet part and an optional inches part, at least one, spaces allowed between pieces:
- feet: a number, then `'`, `′`, `’` or `ft` (any case); a number with no mark at all is feet, and is allowed only as the whole text (`10.5`, `10,5`);
- inches: a number from 0 up to less than 12, then `"`, `″`, `”` or `in` (any case);
- numbers are digits with an optional `.` or `,` and 6 decimals at most; with an inches part, the feet are a whole number; no minus sign and no exponent.
The value is feet + inches ÷ 12. `10 ft 6 in`, `10'6"`, `10' 6.0"` and `10.5` are all 10.5; `6in` is 0.5; `10 6`, `10'13"`, `5.5' 3"`, `-3'` and `1e3` are refused: "Enter feet and inches, such as 5 ft 6 in."

*The working (F2).* Leading parts, before the formula part, for each input the formula uses, in the order of the inputs (choice parts of F10 included): for an input typed in another unit, "<typed> <unit> = <value> <own unit>"; for a feet-and-inches input typed with an inches part, "<feet> ft <inches> in = <value> ft" (for example "10 ft 6 in = 10.5 ft"). The numbers are shown as in F2.

*The page.* An input with units has a `<select>` after its field, named "Unit for <label>", listing its own unit first. With another unit chosen the script drops that field's `min` and `max` hints and sets `step` to `any`. A feet-and-inches field is a text field with the owner's help text. The 409 `form` carries, for each input, `units` (the unit names in order; never the factors). Changing a unit counts as a change to a field (F4).
- [x] Given the Floor calculator, length `10 ft 6 in`, width 4 with the unit "m" chosen (factor 3.28084) and layout Straight, then the Tile row is 38 with the working "10 ft 6 in = 10.5 ft; 4 m = 13.1234 ft; Layout: Straight = 1; 10.5 × 13.1234 × 1 ÷ 4 = 34.4488; + 10% waste = 37.8937; rounded up to 38" and the Adhesive row is 2 with the working "10 ft 6 in = 10.5 ft; 4 m = 13.1234 ft; 10.5 × 13.1234 ÷ 100 = 1.378; rounded up to 2".
- [x] Given length `10'6"`, `10 ft 6.0 in` and `10.5`, then the three answers are the same.
- [x] Given length `10'13"`, `10 6` or `5.5' 3"`, then the answer is 400 with "Enter feet and inches, such as 5 ft 6 in."
- [x] Given `units` naming 2 for width (it has one other unit), or a unit for a key with none, then the answer is 400 with "Choose a unit."
- [x] Given width typed as the smallest number the range text gives, in metres, then it is accepted; given a number just under it, then it is refused with that same text.
- [x] Given a width of 4 in metres and the same width as 13.12336 in feet, then the two lists are identical, apart from the working's leading part.
- [x] Given each row of the F11 error table, then the save is not valid with that text.
- [x] Given the unit-switch vectors file (§12), then each typed text gives the listed value or the listed error.
- [x] Given a page with the Floor calculator, then the select has an accessible name, one column at 400 pixels, and axe-core reports no serious or critical violation.

**F12 Sample orders.** Code: `Samples` (what a line offers, and each sample's state), `Definition`, `ProductCheck`, `CartAdder`, `Rest`, `assets/src/list.js`, `assets/calculator.js`, `Admin\EditorForm`, `assets/src/editor.js`. A sample is an ordinary product the owner makes in WooCommerce (a swatch of flooring, a tile, a piece of fabric) with its own price and shipping class. The plugin sets and stores no price and no shipping class (Must never 3), and the cart line is as if the product had been added from its own page.

*The definition.* A line may have `sample`:

| Field | Rules | Default |
| --- | --- | --- |
| `lines[].sample` | empty (no sample), or an object with the fields below | empty |
| `sample.product_id` | the id of a published simple product, or of one variation whose every attribute has a value; not the line's own product | — |
| `sample.label` | plain text, 80 characters at most | empty, which shows the product's name |
| `sample.max_per_order` | a whole number from 1 to 10: the most of this sample one cart may hold | 1 |

| Error | Text |
| --- | --- |
| a product that is missing, not published, or not a simple product or a variation | "Choose a simple product or one variation." |
| a variation with an attribute left as "Any" | F1's text |
| the line's own product | "Choose a different product for the sample." |
| `max_per_order` out of range | "Enter a whole number from 1 to 10." |
| a label over 80 characters | "<n> characters at most." |

*The editor* has, under each line, an "Offer a sample" part with the product search field, the label and the limit per order. Once the calculator is saved, the part shows the sample's price and shipping class as WooCommerce has them, read-only, with a link to edit the product ("No shipping class" when it has none).

*The request and the list (F4).* `POST /calculate` and `POST /cart` take an optional `samples`: an array of up to 20 line numbers, the samples the shopper has ticked. A number whose line has no sample, or gave no row, is ignored; the product is always the definition's. The answer gains `samples`: one entry for each line that gave a row and offers a sample that is not `unavailable`, in line order: `{ "line", "label", "url", "price_html", "state", "state_text", "selected" }` (`selected` is whether it was ticked), and the list gains `addable_samples` (the ticked samples that are `ok`). A sample's state is F4's table for a quantity of 1 (`unavailable`, `out_of_stock`, `short`, `limited`: the last also when the cart already holds a sold-individually sample), then two more:

| Stored slug | When | Text shown | Added to the cart |
| --- | --- | --- | --- |
| `order_limit` | the cart already holds `max_per_order` of this product | "Limit of <n> per order reached" | no |

*The page.* Under the table, when `samples` is not empty, a "Samples" group with one check box for each, "Add a sample of <label>" and its price; a sample that is not `ok` has its box disabled and its state text beside it. A tick is a change to a field (F4): the list is asked for again after 0.4 seconds. A ticked, `ok` sample counts in the list's `total_html` and in F9's saving, and in the button's count ("Add 3 items to cart").

*The cart (F5).* After the rows, each ticked sample that is still `ok` goes through the same steps 1 to 3 as a row, with quantity 1, and appears in `added` or `not_added` (each entry gains `"sample": true`; the reason of a refusal is its state text, or WooCommerce's notice). `perfqty_added_to_cart` receives them in `$added`. The cart is never reduced (Must never 6). The 409 `perfqty_nothing_to_add` is answered when no row and no ticked sample is `ok`. Pressing the button again adds another sample until the limit per order holds.

*The product check (F6)* also loads each line's sample product, and records an `unavailable` one as `{ "line": <n>, "code": "unavailable", "part": "sample" }`; the red line of the status header counts it. *Diagnostics (F7)* gain the number of lines that offer a sample. `wp performant-quantity calc` gains `--samples=<line>,…`: it prints the samples as further rows (columns as before) and reads no orders.

| State | Shown |
| --- | --- |
| A line with no sample, or that gave no row | no sample |
| The sample's product is missing or not purchasable | not offered; the check records it |
| Not ticked | the box, unticked, with its price |
| Ticked and `ok` | counted in the total and the button |
| Ticked and not `ok` | the state's text beside the box; not added |
- [x] Given the Floor calculator with length 10.5, width 13.12336 and layout Straight and nothing ticked, then the list shows Tile 38 and Adhesive 2, an unticked "Add a sample of Tile sample" at $1.00, and "Estimated total: $159.58".
- [x] Given that sample ticked, then one request is sent 0.4 seconds later, the total is $160.58 and the button reads "Add 3 items to cart".
- [x] Given the button pressed, then the cart holds Tile 38, Adhesive 2 and Tile sample 1, each at its product's own price, with no cart item data of ours, and the sample's line has the product's own shipping class (`small-parcel`).
- [ ] Given the cart already holds 2 of the Tile sample (the limit per order), then the sample's state is `order_limit` with "Limit of 2 per order reached", its box is disabled, and ticked in a request to `POST /cart` it is listed under "Not added:" with that reason while the other rows are added and nothing in the cart is reduced.
- [ ] Given the sample product moved to the trash and the check run, then the sample is not offered, `_perfqty_problems` names the line with `"part": "sample"`, and the status header is red.
- [ ] Given a sample that is out of stock, then it is offered with a disabled box and "Out of stock".
- [ ] Given layout Straight, where Trim is hidden (F10), then Trim offers no sample.
- [ ] Given a request whose `samples` names a line that has no sample, line 99, and carries a `product_id` and a `quantity`, then those are ignored and the answer is the same as without them.
- [ ] Given a sample priced 0.00, then it goes into the cart as an ordinary line at $0.00.
- [x] Given each row of the F12 error table, then the save is not valid with that text.
- [ ] Given an order placed from that cart with HPOS on, and again with HPOS off, then the order holds the sample as a line, and the plugin has written no order.
- [x] Given a page with the Floor calculator, then before any interaction there is no sample, product id or price in the page, and no request is made.

**F13 Remembering the typed values during the visit (v0.3).** Code: `assets/calculator.js` (the store and the restore), `Front\Embed` (the calculator's id in the markup, already there). Each calculator on a page keeps the values typed into its fields in the tab's `sessionStorage`, under a key made from the calculator's id, and written each time a field changes. A calculator drawn again in the same tab (another page, the back button, a reload) fills its fields from that entry, and then works out its list once, as if the values had been typed. A stored value for an input the calculator no longer has is dropped; a stored value that is no longer valid shows the usual error beside its field. A tab that is new starts empty. Nothing new is sent: the values go only in the `POST /calculate` request the form already makes. Storage that is unavailable or full is ignored, and the calculator works as in v0.2. No cookie, no `localStorage`, no server record. The values are the typed text only, as in §6 Must never 5: nothing in the store decides a product or a quantity.

- [ ] Given the Wall calculator on a page with values typed, when the shopper goes to the cart and comes back, then the fields hold the same values and the list is shown, from one request.
- [ ] Given values typed in one tab, when a new tab opens the same page, then the fields are empty and no list is shown.
- [ ] Given a stored value for an input the calculator no longer has (after an owner's edit, F1), then that value is dropped and the calculator shows its current inputs.
- [ ] Given `sessionStorage` unavailable (blocked by the browser), then the calculator works as in v0.2 and no error is shown.
- [ ] Given the values stored, then the browser holds no value of ours in `localStorage` or in a cookie, and the page's markup holds none.

Tests: Playwright `calculator.spec.ts` (the first, second and fourth rows above; the third with the fixture's definition changed).

## 9. Design

- **Components** (24, one job each; CORE excluded): `CalculatorType` (post type, meta registration, the cap), `Definition` (the F1 rules, normalising, the version), `Formula\Parser` (text to a tree or an error), `Formula\Evaluator` (a tree and values to a number or an error), `Formula\Working` (a tree and values to the working), `Inputs` (typed text to numbers, with the per-field errors), `Calculation` (F2's steps: values to rows), `ProductCheck` (a product and a quantity to a state and prices), `CartAdder` (rows into the cart through WooCommerce, and the notices), `Problems` (the stored problems and failures: read, write, the one-hour rule), `Front\Embed` (the block with its editor script `assets/block.js`, the shortcode, the markup, the assets), `assets/calculator.js` with `calculator.css` (requests, the list, every F4 and F5 state), `Admin\Editor` (saving, the draft, the publishing guard), `Admin\EditorForm` (the meta box's form), `Admin\EditorChoice` (F10: the options table, the default and "Show only when", drawn and read; split from `Admin\EditorForm` by job), `Admin\EditorUnits` (F11: the "Other units" table, drawn and read), `Admin\EditorSample` (F12: a line's "Offer a sample" part, drawn and read), `assets/editor.css` (the meta box's layout: the two tables fit the column at 1280 px and stack at 782 px and below), `assets/src/editor-options.js` (F10: the options table), `assets/src/editor-units.js` (F11: the "Other units" table), `assets/src/editor-choice.js` (F10: the Type select, "Show only when", the test panel's select for a choice), `assets/src/editor.js` (rows, key suggestions, the test panel; built into `assets/editor.js` with `assets/src/list.js`, the list-drawing module that `calculator.js` also uses), `Admin\Screen` (the menu entry, the redirect of WordPress's list, the nonce-checked actions), `Admin\ScreenView` (drawing the list, the trash view, the delete question and "Keep data"), `Admin\RowActions` (the links under a calculator's name: Edit, Copy, Trash; Restore, Delete permanently), `Status` (header; hands Site Health and the diagnostics to `Diagnostics`), `Diagnostics` (the diagnostics text and the Site Health section), `Jobs` (`CheckJob` and its scheduling rules, on CORE C5), `Rest` (the routes), `Cli`, `Lifecycle` (activation, migrations, uninstall, privacy text).
- **Build:** `bin/build` writes `assets/editor.js` and `assets/calculator.js` from `assets/src/` (each is `list.js` then its own source, in one function; the editor's is `list.js`, `editor-options.js`, `editor-units.js`, `editor-choice.js`, then `editor.js`); `bin/build --verify` and the gzip size check run in `bin/check`.
- **CORE:** C1 (with the WooCommerce requirement check and the HPOS and block-checkout declarations), C3, C4, C5, C6, C8, C12, C13. C2 (settings) and C7 (HTTP) are not used: the plugin has no settings and makes no outside call. No third-party library is bundled.
- **The maths has one home.** `Formula\*` and `Calculation` run on the server only; the browser never works out a quantity. The editor's test panel, the list, the cart and WP-CLI all go through `Calculation`.
- **Data.**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Calculators | posts of type `perfqty_calc` | none | yes unless "Keep data" |
| Definition and the form's version | post meta `_perfqty_definition` (JSON), `_perfqty_version` | none | with the post |
| An edit that is not valid yet | post meta `_perfqty_draft` (JSON of the typed text) | none | with the post |
| Product problems and the time of the check | post meta `_perfqty_problems` (JSON), `_perfqty_checked` (UTC date and time) | none | with the post |
| The latest failed calculation | post meta `_perfqty_failure` (JSON) | none | with the post |
| Schema version | option `perfqty_db_version` (autoload on; CORE C12) | set on activation | yes unless "Keep data", so that kept calculators are migrated after a reinstall |
| Run state (the last check's time and result) | option `perfqty_state` (autoload off) | empty | yes |
| Keep data on uninstall | option `perfqty_keep_data` (autoload off) | off | yes |
| Job progress and the daily schedule | CORE C5 | none | yes |
| Event log | CORE C6, 30 days, cap 1,000 rows (oldest dropped) | empty | yes unless "Keep data" |

There is no custom table, no transient, no uploads folder and no user meta. Caps: 50 calculators (filter `perfqty_max_calculators`, which may raise it to 500 at most); 12 inputs and 20 lines per calculator and 500 characters per formula (fixed in v0.1). The screen's list and the check find calculators with one `WP_Query` on the post type, which the posts table's own `type_status_date` index serves; no query filters or sorts on our meta.

- **REST**, under `performant-quantity/v1`. Errors use CORE C4's shape. The screen and the editor are rendered by the server; the routes are for the calculator on the page, the block and the test panel. "Check now", "Keep data" and the trash actions are not routes: they are forms and links handled by `Admin\Screen` (F6).

| Method and path | Who | Does | Refuses with |
| --- | --- | --- | --- |
| `POST /calculate` | anyone | F4 | 404 `perfqty_not_found`; 409 `perfqty_changed` (with the current form); 400 `perfqty_bad_input`; 422 `perfqty_formula_failed`; 413 `perfqty_too_large` (a body over 4 KB) |
| `POST /cart` | anyone | F5 | the same, and 409 `perfqty_nothing_to_add` |
| `GET /calculators` | a user who can `edit_posts`, with the REST nonce | the id and name of every live calculator, for the block | 401, 403 |
| `POST /preview` (a definition as the editor holds it, and test values) | admin, with the REST nonce | the test panel: F1's check, then F4 steps 3 to 6 | 400 `perfqty_bad_definition` with F1's errors; 400 `perfqty_bad_input`; 422 `perfqty_formula_failed` |

"Admin" is a user with `manage_woocommerce`. The two public routes are a stated exception to the capability rule of STANDARDS §3.1: a shopper needs no capability to see a list or to fill their own cart, as with WooCommerce's own add-to-cart. Their permission callback is not `__return_true`: it answers only while WooCommerce is active. A logged-in visitor's request carries the REST nonce, because without one WordPress treats the request as logged out (§16) and the items would go to a guest cart.

- **Hooks for developers** (public API, STANDARDS N7). Filters: `perfqty_capability`; `perfqty_max_calculators`; `perfqty_labels( array $labels )` (every front-end string); `perfqty_note( string $note, int $calculator_id )`. Action: `perfqty_added_to_cart( int $calculator_id, array $added, array $inputs )`, after F5 added at least one row. No hook can change a quantity or a price.
- **Admin UI.** One submenu, WooCommerce → Quantity Calculators (STANDARDS N2); the post type has no menu of its own. No dashboard widget, no admin-bar item, no notice outside our screen and the calculator's edit screen. `block.js` is the one file of ours that loads outside our screens: the block editor loads it, as it does for any block, and it makes no request until the block is inserted or selected.
- **Component → flows map.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/CalculatorType.php`, `src/Definition.php` | F1, F3, F4 | shop manager |
| `src/Formula/*`, `src/Inputs.php`, `src/Calculation.php` | F2, F4, F5, F1 (test panel), F7 | shop manager, logged-out shopper, shell user |
| `src/ProductCheck.php` | F4, F5, F6 | logged-out shopper, customer, shop manager |
| `src/CartAdder.php` | F5 | logged-out shopper, customer |
| `src/Problems.php`, `src/Jobs.php` | F6, F1 (a save), F4 and F5 (a failure) | shop manager, logged-out shopper |
| `src/Front/Embed.php`, `assets/block.js` | F3 | logged-out shopper, customer, editor, shop manager |
| `assets/calculator.js`, `assets/calculator.css` | F3, F4, F5 | logged-out shopper, customer |
| `src/Admin/Editor.php`, `src/Admin/EditorForm.php`, `assets/src/editor.js`, `assets/editor.css` | F1 | shop manager, subscriber (refused) |
| `assets/src/list.js` | F1 (the test panel), F4 | shop manager, logged-out shopper |
| `src/Admin/Screen.php`, `src/Status.php` | F6, F7 | shop manager, subscriber (refused) |
| `src/Definition/LineRules.php` | F1, F12 | shop manager |
| `src/RestRequest.php`, `src/Rest.php` | F1, F3, F4, F5 | shop manager, editor, logged-out shopper, subscriber (refused on admin routes) |
| `src/Cli.php` | F7 | shell user |
| `src/Lifecycle.php` | §14 | administrator, network administrator |

- **v0.2 components** (6 more, one job each): `Admin\RowActions` (split from `Admin\ScreenView` in F8's issue), `Admin\Duplicator` (F8: a stored definition to a new draft), `Savings` (F9: regular prices and the saving), `Conditions` (F10: whether a line is shown for the typed answers), `Units` (F11: other units, and feet and inches, to a number in the input's own unit), `Samples` (F12: what a line offers and each sample's state). The v0.1 components grow: `Definition` (the F10, F11 and F12 rules), `Inputs` (choice, units, feet and inches), `Calculation` (step 0), `Formula\Working` (leading parts), `ProductCheck` (sample products, prices for `Savings`), `CartAdder` (samples), `Admin\Screen` and `Admin\ScreenView` (Copy), `Admin\EditorForm`, `assets/src/editor.js`, `assets/src/list.js`, `assets/calculator.js`, `Front\Embed` and `Cli`. When a file would pass about 300 lines (AGENTS.md), the issue that grows it splits it by job and says so: that is a refactor, not a change of this spec. Done for F10: the input rules (`inputs()`, `key()`, `limits()` and the new choice rules) moved from `Definition` into `Definition\InputRules`.
- **v0.2 data.** Nothing new is stored. `_perfqty_definition` gains the optional fields of F10 to F12 and `_perfqty_problems` gains `"part": "sample"`; both read as v0.1 when the fields are absent, so there is no migration and `perfqty_db_version` does not change. No custom table, option, transient, cookie or user meta is added; uninstall (§14) already removes everything.
- **v0.2 REST.** The four routes are the same. `POST /calculate`, `POST /cart` and `POST /preview` accept two more optional fields, `units` (F11) and `samples` (F12), and their answers gain the fields named in F9, F10 and F12; the 409 `form` gains `type`, `options` and `units`. The 4 KB body limit and every refusal are as before. A request is still the calculator's id, the form's version and what the shopper typed and chose: a number or a key for each input, a unit for each input, and the sample boxes ticked, as line numbers. The browser still sends no product, price, formula or quantity.
- **v0.2 hooks.** None new. `perfqty_added_to_cart` receives samples in `$added` (each marked `sample`). No hook can change a quantity or a price.
- **v0.2 admin UI.** One more action on our screen's list, Copy (F8); the editor's new fields (F10 to F12). No new screen, menu entry, notice or setting.
- **v0.2 component → flows map.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Admin/Duplicator.php` | F8 | shop manager, subscriber (refused) |
| `src/Savings.php` | F9, F4, F12 | logged-out shopper, customer |
| `src/Conditions.php` | F10, F2, F12 | shop manager, logged-out shopper, shell user |
| `src/Units.php` | F11, F4 | shop manager, logged-out shopper, shell user |
| `src/Samples.php` | F12, F5 | logged-out shopper, customer |

## 10. Performance budget

**What counts as a query of ours.** The perf mu-plugin turns on `SAVEQUERIES`, which records each query's call stack. A query is ours when that stack has a function or method of `Performant\QuantityCalculator` in it, wherever the SQL itself is written: reading or writing our posts and meta through WordPress's functions, `WP_Query` and `get_option` all count. One exception: queries made inside `wc_get_product()`, `wc_load_cart()` and the methods of `WC_Cart` are not counted, because how many those take is WooCommerce's business; for them the tests count our calls instead. The numbers below are with no persistent object cache.

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page without a calculator (active vs inactive) | +0 queries, and no script, style or markup of ours (PR gate); time judged nightly | QUALITY.md §5, and the org pain suite's front-end check |
| A page with a calculator, before any interaction | +3 queries or fewer in total against the same page with the block removed; `calculator.js` 8 KB or less and `calculator.css` 3.5 KB or less, gzipped; no product loaded; no request of any kind | a test on the fixture's two pages, alike but for the block; the build's size check |
| `POST /calculate`, the Wall calculator on the small fixture | 3 queries of ours or fewer (the calculator and its meta), and 3 more when a failure is recorded; our code calls `wc_get_product()` exactly once per distinct product or variation in the list and once per distinct parent of a variation; `wc_load_cart()` at most once, and not at all for a visitor without a session | a test on that request |
| `POST /calculate`, a calculator with 20 lines on the large fixture | under 300 ms server time (nightly) | large calculators fixture |
| `POST /cart` | as `POST /calculate`, with exactly one `wc_load_cart()` call and exactly one `add_to_cart()` call per `ok` row; time judged nightly | a test on that request |
| Saving a calculator (a valid save of the Wall calculator) | 16 queries of ours or fewer, for six meta values written or deleted; one `wc_get_product()` call of ours per line and per parent; no HTTP request | a test on the save request |
| Our screen with 50 calculators | 10 queries of ours or fewer (one query for the posts, one for all their meta, the options, the job's state); no product loaded; under 300 ms (nightly) | large calculators fixture |
| The block editor | `block.js` 3 KB or less, gzipped; +0 queries until the block is inserted or selected | the build's size check; a test on the editor's load |
| `CheckJob` | 10 calculators or 20 seconds per batch | job runner test |
| Autoloaded options | `perfqty_db_version` only: under 100 bytes | autoload test (STANDARDS §4.3) |

**v0.2 budget.** Everything above holds for a calculator that uses no v0.2 field. For one that does:

| Context | Budget | How measured |
| --- | --- | --- |
| A page with a v0.2 calculator (the Floor calculator), before any interaction | +3 queries or fewer against the same page without the block; no product loaded; no request of any kind; `calculator.js` 8 KB or less and `calculator.css` 3.5 KB or less, gzipped. From the first v0.2 release these two sizes replace the v0.1 ones for the script and the style; a page without a calculator is still +0 and loads nothing | a test on the v0.2 fixture's pages; the build's size check |
| `POST /calculate`, the Floor calculator with a sample ticked | the v0.1 budget, plus one `wc_get_product()` per distinct sample product and per distinct parent of a sample variation; `Savings` makes no query and no product load of its own; `wc_get_orders()` is not called | a test on that request |
| `POST /cart` with samples | as `POST /calculate`, with exactly one `wc_load_cart()` call and exactly one `add_to_cart()` call per `ok` row and per ticked `ok` sample | a test on that request |
| Copying a calculator | 12 queries of ours or fewer; one `wc_get_product()` call of ours per line, per sample and per parent (the product check); no HTTP request | a test on the copy request |
| Saving a calculator with samples | the v0.1 budget, plus one `wc_get_product()` call of ours per sample and per parent | a test on the save request |
| Our screen with 50 calculators | unchanged: the Copy link adds no query | large calculators fixture |
| `CheckJob` | unchanged: 10 calculators or 20 seconds per batch, with each line's sample product loaded in the same batch | job runner test |
| Caps | 3 other units per input, 20 options per choice, 20 ticked samples per request, in addition to §9's | the caps test at 50 calculators |

## 11. Compatibility

- Versions: the `PRODUCTION_PROFILE.md` floors and matrix, with WooCommerce's current release and the one before it. When WooCommerce is not active or is older than that, the plugin says so on the Plugins screen (CORE C1's requirement check) and does nothing else, except keep its shortcode and block registered, printing nothing (F3); it never causes a fatal error.
- **HPOS:** declared compatible (`custom_order_tables`) through `FeaturesUtil::declare_compatibility` on `before_woocommerce_init`. The plugin never reads or writes an order. Tested with HPOS on and off (F5).
- **Cart and checkout blocks:** declared compatible (`cart_checkout_blocks`) the same way. The plugin adds ordinary cart items and puts nothing into the cart or checkout pages. Tested with the Cart, Checkout and Mini-Cart blocks, and with the classic cart and checkout shortcodes and the cart widget.
- **Products:** simple products and single variations. Other types are refused when a line is saved.
- **Taxes and rounding:** prices in the list follow the shop's display setting (F4); tested with taxes off, with prices shown excluding tax, and with prices shown including tax. Quantities are whole numbers, always rounded up (F2).
- **Page caches:** tested with the calculator's page served from a cache to logged-out visitors (the lab's stand-in, §12, and LiteSpeed Cache with page caching on in the nightly conflict run). Calculations and cart requests are POST requests and are never cached. A cached copy of the page never has to be purged: products, prices, formulas and the note come with each answer, and fields that are out of date are redrawn in place (F4).
- Runs alongside the factory conflict set for WooCommerce products. A plugin that limits quantities through `woocommerce_add_to_cart_validation` is respected (F5). Prices come from WooCommerce's own functions at the time of the request, so a plugin that changes prices through WooCommerce's price filters is reflected; none is tested in v0.1.
- Themes and builders: a block theme, a classic theme (Storefront), Elementor (shortcode widget), and Oxygen (shortcode; checked by hand at release, QUALITY.md §7, not in CI).
- Multisite: supported, each site with its own calculators. There is no table to create, so a new site, or one that existed before network activation, needs nothing: `Lifecycle` sets `perfqty_db_version` the first time our screen is opened or a WP-CLI command of ours runs there. Network activation schedules nothing: a site's daily check is scheduled when a calculator becomes live there, or the first time our screen is opened or a WP-CLI command of ours runs there while a calculator is live and no check is scheduled. Network deactivation and uninstall walk the sites 100 at a time.
- Editors: the block in the block editor; the shortcode in the classic editor, builders and product descriptions.
- Translations: every string translatable; RTL-safe CSS (STANDARDS §7.5).

- **v0.2.** Orders are never read or written, so the statement above that the plugin never reads an order holds for v0.2 too. A sample is any product that §11 allows as a line. Savings (F9) are tested under the three tax settings. A cached page's out-of-date fields, drop-downs and unit selects are redrawn in place by the 409 (F10, F11); samples and savings come with each answer, so a cached page never holds them. Multisite, themes and builders are as v0.1.

## 12. Tests that prove it

**The calculators lab.** The plugin makes no outside call, so the lab stands in for the shop's surroundings, not for a network. A dev-only mu-plugin provides: a page-cache stand-in that stores the first logged-out response for a calculator's page and serves that copy to every later logged-out request, never expiring or purging it; a stub that refuses one named product through `woocommerce_add_to_cart_validation` with the message "Stub: not allowed"; and a request log of every host the browser and the site contact (expected: none but the site). The product fixture `tests/fixtures/calculators` creates:
- products: Standard block (simple, 4.50), Corner block (variable, with the variations "90°" at 6.25 and "45°" at 6.75), Rebar (simple, 12.00, stock managed, 40 in stock, no backorders), Adhesive (simple, 18.99), Lintel (simple, out of stock), Gauge (simple, sold individually), and one draft product;
- the **Wall** calculator, live: waste 10; inputs `length` (ft, 1 to 1,000), `height` (ft, 1 to 40), `openings` (sq ft, 0 to 10,000, default 0), `corners` (whole, 0 to 100, default 4); the four lines of F2's worked example, the Corner block line pointing at the "90°" variation;
- a second live calculator, **States**, with four lines: Standard block (`ok`), Lintel (`out_of_stock`), Rebar with a formula that gives 50 (`short`) and Gauge with a formula that gives 2 (`limited`). No fixture calculator has an `unavailable` line, because a definition cannot be saved with one: a test that needs one trashes a product first, as F6's criterion does. And a draft calculator;
- two pages with the same content, one of them with the Wall calculator's block, and a third page with the shortcode;
- for the large runs, 50 calculators of 20 lines each over the large fixture's products.

The formula vectors file `tests/fixtures/formulas.json` lists formulas with input values and the expected value or error slug: at least one row for each operator, function, limit and slug in F2.

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1 | `fresh-install.spec`; the build's readiness check | a calculator with a variation line is created, used and added to the cart on a fresh install; nothing asks for an account, a key or a card; no licence code is in the build |
| P2, F4, F5 | Playwright `calculator.spec`, `cart.spec` | every F4 and F5 criterion |
| P3, Must never 3, 5, 6 | PHPUnit `CartAdderTest`, `RestTest`; Playwright `cart.spec` | cart items carry the product's own price and no item data of ours; request fields other than the calculator, version and inputs change nothing; no cart line is removed or reduced; the stock cases of F5 |
| P4 | the org pain suite (`lifecycle.spec`); PHPUnit `LifecycleTest` | no notice, warning or fatal from our files; activating without WooCommerce gives the Plugins-screen message, not an error |
| P5 | the org pain suite | one submenu, no notices, no promotion, no licence code |
| Must never 1, F2 | PHPUnit `Formula/ParserTest`, `EvaluatorTest`, `WorkingTest`, `CalculationTest` with the vectors file | every vector; for 1,000 seeded random inputs to the Wall calculator, each quantity is a whole multiple of the line's `multiple` and is at least the amount minus 0.000001 × `multiple` |
| Must never 2 | Playwright `calculator.spec` | every row in every list has a visible, non-empty working |
| Must never 4 | PHPUnit `Formula/ParserTest`; a source scan in `bin/check` | the hostile formulas of F2 are refused; `eval`, `create_function` and `assert` with a string do not appear in `src/` |
| Must never 7 | the request log; the org pain suite (`no-outbound.spec`) | no request to another host in any suite |
| Must never 8 | PHPUnit `ProblemsTest`; a database scan after `calculator.spec` | after 20 calculations and 2 carts, the only new rows of ours are at most one `_perfqty_failure` per calculator; nothing holds an IP address or a user id |
| Must never 9 | large calculators fixture, nightly | every budget of §10 at 50 calculators of 20 lines; the caps hold |
| F1 | PHPUnit `DefinitionTest`, `CalculatorTypeTest`; Playwright `editor.spec` | every F1 criterion and each row of the error table |
| F3 | Playwright `embed.spec`, `a11y.spec` | block, shortcode, two calculators on a page, the four placements, the narrow screen, axe-core clean |
| F6 | PHPUnit `StatusTest`, `ProblemsTest`, `JobsTest`; Playwright `screen.spec`, `permissions.spec` | the status-header table; the scheduling rules; the trash view; every control without JavaScript; 401 and 403 answers |
| F7 | PHPUnit `CliTest`, `StatusTest` | the columns and exit codes; the diagnostics content |
| §11 | the WooCommerce matrix; `cache.spec` with the lab's stand-in | HPOS on and off; block and classic cart; the three tax settings; a cached page |
| §14 | upgrade and uninstall suites (CORE C12, C14) | the leftover scan is empty after uninstall: no calculators, meta, options or scheduled jobs |

Edge cases to test, each with its expected result: the same product in two lines (two rows; the cart holds one line with the sum); a value typed with a comma (read as a decimal point); a value with 7 decimal places (400, "Enter a number."); `min` 0 and the value 0 (accepted); a waste of 0 with a line's waste ticked (no waste part in the working); an amount that is exactly a whole number (no "rounded up" part); a `multiple` of 12 and an amount of 61.7073 (72); a formula of exactly 500 characters (accepted) and of 501 (refused); a 13th input (refused); a variation whose parent is in the trash (`unavailable`); a managed-stock product with backorders allowed and less stock than the quantity (`ok`); a sold-individually product with quantity 1 (`ok`); a product with an empty price (`unavailable`); the shortcode with the id of a page (treated as not live); an input edited in another tab while a page is open (409 `perfqty_changed`, the form redrawn in place); a formula edited in another tab (the next list uses it, no message); two quick changes within 0.4 seconds (one request); a logged-in customer whose nonce is stale (the session message); the job runner on Action Scheduler and on plain WP-Cron; a 5 KB request body (413).

**v0.2 fixture and tests.** The v0.1 fixture is not changed, so every v0.1 count stays true. `tests/fixtures/calculators-v02` adds, on top of it: the products Tile (simple, 3.20), Tile sample (simple, 1.00, shipping class `small-parcel`) and Sale brick (simple, regular 10.00, sale 7.50); the **Floor** calculator, live, waste 10: inputs `length` (type `feet_inches`, 1 to 100), `width` (ft, 1 to 100, one other unit: "m", factor 3.28084) and `layout` (choice: Straight = 1, Diagonal = 1.15, default Straight); lines Tile (`length * width * layout / 4`, waste yes, a sample: Tile sample, 2 per order), Adhesive (`length * width / 100`, no waste; the v0.1 Adhesive product) and Trim (Sale brick, `(length + width) * 2 / 3`, no waste, shown only when layout is Diagonal); and two pages, with and without the Floor block. `tests/fixtures/units.json` lists feet-and-inches texts and unit conversions with the expected value or error, at least one row for each accepted form, each refusal and each limit in F11.

| Flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| F8 | PHPUnit `DuplicatorTest`; Playwright `screen.spec`, `permissions.spec` | every F8 criterion; Copy without JavaScript; the cap; 403 for a subscriber |
| F9 | PHPUnit `SavingsTest`; Playwright `calculator.spec` | every F9 criterion under the three tax settings |
| F10 | PHPUnit `DefinitionTest`, `InputsTest`, `ConditionsTest`, `CalculationTest`, `WorkingTest`; Playwright `editor.spec`, `calculator.spec`, `cache.spec`, `a11y.spec` | every F10 criterion and each row of its error table; a hidden line's formula never runs |
| F11 | PHPUnit `UnitsTest` with `units.json`, `InputsTest`, `WorkingTest`, `DefinitionTest`; Playwright `calculator.spec`, `a11y.spec` | every F11 criterion; for 1,000 seeded random inputs to the Floor calculator, in either unit, each quantity is a whole multiple of the line's `multiple` and at least the amount minus 0.000001 × `multiple` (Must never 1) |
| F12 | PHPUnit `SamplesTest`, `CartAdderTest`, `RestTest`; Playwright `cart.spec`, `permissions.spec`, `editor.spec` | every F12 criterion; no order read or written with HPOS on and off |
| F13 | Playwright `calculator.spec` (the cart round trip, a new tab, `sessionStorage` unavailable); no `localStorage`, cookie or markup value of ours after typing | every F13 criterion |
| Must never 5, 6 | PHPUnit `RestTest`, `CartAdderTest` | a body naming a product, a price or a quantity changes nothing; `samples` and `units` change only what F11 and F12 say; no cart line is removed or reduced |
| Must never 7, 8 | the request log; `no-outbound.spec`; a database scan after `calculator.spec` | no other host; after calculations with units, choices and samples, and two carts with samples, the only new rows of ours are those of the v0.1 test; no order meta, no user meta |
| §10 v0.2 | the budget tests; the build's size check | every line of the v0.2 budget |

Edge cases to test, each with its expected result: a choice input whose option is removed while a line's `show_if` names it (the save is not valid); every line hidden (the "Nothing is needed" state); an option value of 0 (accepted, and a line using it gives no row); a width in metres at the smallest accepted value (accepted); a factor of 0.000001 (accepted) and 0 (refused); 4 other units (refused); `10 ft` (10), `6 in` (0.5), `10'` (10), `10 ft 11.999999 in`, `0 ft` (value 0, and a line that gives zero gives no row); `10 ft 12 in` (refused); a feet-and-inches input with a unit label typed by the owner (replaced by "ft"); the same sample in two lines (two entries; the cart holds one line with the sum, and the limit per order counts the cart's total); a sample that is the line's own product (refused when saved); a sample with a variation whose parent is in the trash (not offered); a sample ticked twice in one request (once); 21 line numbers in `samples` (400, `perfqty_bad_input`); a copy made while its source is being edited in another tab (the copy holds what was last saved); copying a calculator whose lines point at a product that has since been trashed (the copy is made, and its check finds the problem).

## 13. Privacy, security and outside connections

- **External requests: none.** The plugin makes no HTTP request from the server and loads nothing from another host in the browser. The readme's "External services" section says so. Nothing is ever sent to us. No account with us, no card, no email address asked for.
- **Cookies:** none of ours. Adding items makes WooCommerce set its own cart and session cookies, as any add to cart does.
- **Personal data stored:** none. What a shopper types is used for the calculation and thrown away, except that from v0.3 the browser keeps it in that tab until the tab closes (F13). The one trace on the site is the latest failed calculation per calculator (F6): the numbers typed and the time, with no IP address, user or session. So no exporter or eraser is registered; `Lifecycle` adds a short privacy-policy suggestion (CORE C13) saying that the plugin stores nothing about shoppers.
- **Security beyond STANDARDS §3:** formulas can be written only by a user with `manage_woocommerce`, and are parsed, never executed (Must never 4). The two public routes accept only a calculator's id, its version and the typed values, in a body of 4 KB at most; they can add only that calculator's own products, at the store's own quantities and prices, to the sender's own cart, which is no more than WooCommerce's own add-to-cart links allow. Labels, units, help texts, notes and explanations are plain text, escaped when shown; the working is built from numbers and the formula's own symbols. Reasons copied from other plugins' notices have their tags removed and are escaped.

- **v0.3.** The typed values stay in the shopper's own browser tab (`sessionStorage`, F13) until it closes. They are not stored on the site, not in a cookie or `localStorage`, and not sent anywhere except in the `POST /calculate` request the form already makes. No exporter or eraser is needed. The privacy-policy text is unchanged.
- **v0.2.** Nothing new is stored (§9), nothing is sent anywhere, and no order is read or written. No exporter or eraser is needed, since nothing is kept. The new fields of the two public routes (`units`, `samples`) are checked as strictly as the others: a whole number, or a number in a list, for each; the body stays 4 KB at most. Option labels, unit names, sample labels and the "Copy of" title are plain text, escaped when shown. A formula still sees only numbers; an option's value reaches it as a number, never as text.

## 14. Install, upgrade, deactivate, uninstall

- **Activate:** sets `perfqty_db_version` and registers the post type. Creates no table, makes no request and shows no notice. When live calculators exist (a reinstall after "Keep data"), it schedules the daily check; on a network, as §11 says.
- **Upgrade:** versioned, idempotent migrations keyed on `perfqty_db_version` (CORE C12); v0.1 is the first version.
- **Deactivate:** removes the scheduled check and stops a running one. Keeps everything else. A page with the block shows nothing in its place; a page with the shortcode shows the shortcode's text, as WordPress does for any shortcode whose plugin is off (the readme says so).
- **Uninstall:** deletes the calculators (posts and meta), every option, the event log and the scheduled jobs. With "Keep data" ticked, the calculators, the event log and `perfqty_db_version` stay. Products, carts and orders are never touched.
- **Multisite:** as §11; network deactivation and uninstall walk the sites 100 at a time.

- **v0.2.** No migration: a definition without the new fields means what it did in v0.1, and `perfqty_db_version` is unchanged. Uninstall and deactivation are as above and need nothing new, since v0.2 stores nothing new. Going back from v0.2 to v0.1 is not supported once a calculator uses a v0.2 field.

## 15. Open questions

1. **The cart inside a REST request.** *Settled in milestone 3.* After `wc_load_cart()` in our routes: (a) a logged-in customer's prices are those of their own tax location; (b) a guest's new session and cart started inside a REST request are still there on the next page (the cookies go out with the REST answer); (c) `POST /calculate`, which calls it only for a visitor who already has a session (F4 step 5), sets no cookie for a visitor with none. Tests: `tests/e2e/rest-session.spec.ts` ("(a) a logged-in customer sees their own tax location prices", "(b) a guest session started in a REST request is there on the next page", "(c) a visitor with no cookies gets no cookie"; (b) uses the dev-only probe route `tests/e2e/fixtures/session-probe.php`, never shipped), and `RestTest::test_calculate_budget` for the session loading. The two public routes stay on the REST API.
2. **Telling a mini-cart that the cart changed.** **Settled in milestone 4.** After a 200 from `POST /cart` with at least one added row, `calculator.js` dispatches the DOM event `wc-blocks_added_to_cart` (`preserveCartData: false`) on `document.body`, which alone updates the Mini-Cart block, and, only when the page has jQuery, triggers `wc_fragment_refresh` on `document.body`, which alone updates the classic cart widget. Test: `tests/e2e/cart.spec.ts` ("the count changes without a reload"); reasons in `assets/src/README.md`. The widget was tested on the dev site's theme, not on Storefront, which the dev image lacks.
3. **The product search field in the editor.** WooCommerce's admin has a search field for products and variations that other extensions reuse. **Settled in milestone 2: reused.** The source of WooCommerce 11.4.1 has the class `wc-product-search` and the AJAX action `woocommerce_json_search_products_and_variations` (which returns variations as well as products); the line is a `<select>` of that class with the saved product as its selected option, and `wc-enhanced-select` and `woocommerce_admin_styles` load on our edit screens only. Confirmed by `tests/e2e/editor.spec.ts`, which finds the "90°" variation of Corner block through the search. *The fallback, a product id typed by hand, is not needed.*
4. **WooCommerce's version numbers** for the readme header ("WC requires at least", "WC tested up to"). **Settled in issue #81: "WC requires at least 11.2" (`Requirements::MIN_WC`, the version the plugin checks; it is not the release before the tested one) and "WC tested up to 11.3" (the version CI installs, `.github/workflows/ci.yml`; the main file's header says the same). Both move together with CI's pin.**

6. **Units (F11).** **Settled in milestone 9 (#124): no table of common unit pairs ships.** The owner types the factor, because a wrong factor in a shipped table would round a quantity wrongly (Must never 1) and we have no source to check one against.
7. **Cart quantities of a product and of a variation (F12).** **Settled in milestone 10 (#126): a cart quantity is counted under the exact product the sample names.** A cart item counts when its `variation_id` (or, for a simple product, its `product_id` with `variation_id` 0) equals the sample's `product_id`, summed over every cart line; so a variation sample counts only that variation, not its parent or sibling variations. This is WooCommerce's own rule in `WC_Cart::add_to_cart()`, which finds an existing line by the product and variation together. Test: `SamplesTest::test_a_variation_sample_is_counted_under_its_own_id`.

## 16. Sources

- Cost Calculator Builder: https://wordpress.org/plugins/cost-calculator-builder/ (version 4.0.21, installs, ratings by star, free features, the Pro list; page copy of 2026-12-18). Last-updated 2026-11-09 from factory `research/performant-quantity-calculator.md` (API, 2026-12-06). Its WooCommerce feature ("Pro Feature", simple products only): https://docs.stylemixthemes.com/cost-calculator-builder/pro-plugin-features/woo-products (read 2026-12-19).
- Flexible Quantity: https://wordpress.org/plugins/flexible-quantity-measurement-price-calculator-for-woocommerce/ (version 2.4.1, installs, ratings by star, free and PRO features, changelog; page copy of 2026-11-24). Last-updated 2026-12-02 from the factory research. Its support forum's thread titles and dates: https://wordpress.org/support/plugin/flexible-quantity-measurement-price-calculator-for-woocommerce/ (page copy of 2026-12-04).
- Stylish Cost Calculator: https://wordpress.org/plugins/stylish-cost-calculator/ (version 8.6.9, installs, ratings by star, features and those labelled premium; page copy of 2026-12-01). Last-updated 2026-11-25 from the factory research.
- Measurement Price Calculator: https://woocommerce.com/products/measurement-price-calculator/ (price, installs, rating, version; read 2026-12-19) and https://woocommerce.com/document/measurement-price-calculator/ (quantity mode, blocks compatibility, single product page only; read 2026-12-19).
- Flooring Calculator for WooCommerce: https://wordpress.org/plugins/flooring-calculator/ (version 1.0.7, installs, features; page copy of 2026-12-02).
- SmartWidget Flooring Box Calculator: https://wordpress.org/plugins/smartwidget-flooring-box-calculator/ and Layout Foundry Quantities: https://wordpress.org/plugins/layout-foundry-quantities/ (installs and features; read 2026-12-19).
- The reviews and the forum thread linked in §3 (each read 2026-12-19), and the low-star review themes: factory `research/performant-quantity-calculator.md` (47 reviews, 2026-12-06).
- Manufacturers' estimators that give a materials list: https://www.nudura.com/resources/nudura-estimator-tool and https://alleguard.com/resource-library/icf-quick-estimator (read 2026-12-19).
- WooCommerce, `WC_Cart::add_to_cart()` (returns the cart item key or false; raises an error notice when a product cannot be bought, is out of stock or short of stock; adds to an existing line for the same product; does not apply the validation filter itself): https://wp-kama.com/plugin/woocommerce/function/WC_Cart::add_to_cart (a copy of WooCommerce's source, read 2026-12-19).
- WooCommerce, the `woocommerce_add_to_cart_validation` filter as its own add-to-cart handler applies it: https://wp-kama.com/plugin/woocommerce/function/WC_Form_Handler::add_to_cart_handler_simple (read 2026-12-19).
- WooCommerce, `wc_load_cart()` (since 3.6.4; starts the session and the cart): https://wp-kama.com/plugin/woocommerce/function/wc_load_cart (read 2026-12-19).
- WooCommerce, `wc_get_price_to_display()` (follows the shop's tax display setting; takes a quantity): https://woocommerce.github.io/code-reference/files/woocommerce-includes-wc-product-functions.html (read 2026-12-19).
- WooCommerce, `FeaturesUtil::declare_compatibility()` (must run on `before_woocommerce_init`): https://woocommerce.github.io/code-reference/classes/Automattic-WooCommerce-Utilities-FeaturesUtil.html (read 2026-12-19).
- WooCommerce, cart and checkout block DOM events: https://developer.woocommerce.com/docs/block-development/extensible-blocks/cart-and-checkout-blocks/dom-events/ (page copy of 2026-12-15).
- WooCommerce, which pages and cookies a page cache must leave alone (cart, checkout, my account): https://developer.woocommerce.com/docs/best-practices/performance/configuring-caching-plugins (read 2026-12-19).
- WordPress REST API, cookie authentication (a request without a nonce is treated as logged out): https://developer.wordpress.org/rest-api/using-the-rest-api/authentication/ (read 2026-12-19).
