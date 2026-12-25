# Release read: v0.1 against SPEC

Commit read: `79fdf7e` (main). Date: 2026-12-24. Dev site: WordPress 7.2, WooCommerce 11.4.1, the dev image's block theme.

## What was and was not read

Read line by line: `uninstall.php`, `src/Rest.php` (routes, permission callbacks, body cap), `src/Admin/Screen.php` (every action handler and `guard()`), `src/Admin/Editor.php` (save and discard handlers), `src/Lifecycle.php` (uninstall and privacy text), `src/CalculatorType.php` (the one direct `$wpdb` call), and a grep over `src/` and the main file for superglobals, `$wpdb`, `register_rest_route`, nonce and capability calls, `echo`, outbound-HTTP functions and `eval`.

Not read line by line in this pass: `src/Formula/*`, `Calculation`, `CartAdder`, `Definition`, `Inputs`, `Jobs`, `Core/*`, `Status`, `Diagnostics`, `ProductCheck`, `Problems`, `Cli`, `Front/Embed`, `ScreenView`, `EditorForm`, and `assets/`. For these the proof below is the named test, not a fresh read. A full read of them is still to do.

## Security look

| Entry point | Capability | Nonce | Input | Output / SQL |
| --- | --- | --- | --- | --- |
| `POST /calculate`, `POST /cart` (public by design, SPEC §13) | none; WooCommerce must be ready | REST cookie nonce handled by core | calculator id, version, typed values; body over 4,096 bytes gets 413 (`Rest.php`) | no SQL of ours |
| `GET /calculators` | `edit_posts` | core REST | none | read only |
| `POST /preview` | `manage_woocommerce` (`CalculatorType::capability()`) | core REST | definition checked by `Definition::check()` | no write |
| Screen: check now, keep data, trash, restore, delete | screen capability, and `delete_post` / `edit_post` on the calculator | `guard()` verifies a per-action, per-id nonce before acting | action `sanitize_key`, id `absint`, post type checked | redirects with `wp_safe_redirect`; no SQL |
| Delete: the question page, then POST | `delete_post` | `guard()` | as above | permanent delete only from the trash and only by POST |
| Editor save | `edit_post` | `perfqty_editor_<id>` | whole posted definition goes through `Definition::check()` | `$wpdb->update` with array arguments (prepared by core) |
| Editor discard draft | `edit_post` | `perfqty_discard_<id>` | `absint` | — |
| WP-CLI `list`, `calc`, `check` | shell access | n/a | values parsed by `Inputs` | no SQL |

Proof for refusals: `tests/e2e/org/security.spec.ts` (anonymous, subscriber with their own nonce, administrator with no nonce, administrator with a wrong nonce, for each route and for discard), `tests/e2e/permissions.spec.ts` ("logged out: the routes answer 401 ...", "a subscriber: 403 ...", "an author may list calculators but not preview"), `RestTest::test_permissions`.

Multisite: `LifecycleTest::test_uninstall_all_walks_every_site`, `test_network_activation_writes_the_version_on_the_main_site_only`, `test_daily_check_is_per_site_and_network_deactivation_clears_all`. Not tried by hand on a network in this pass.

Nothing found in this pass that needed a fix.

## "Must never" (SPEC §6)

| # | Rule | What proves it |
| --- | --- | --- |
| 1 | Never round down | `CalculationTest::test_never_rounds_down`, `test_float_noise_and_just_over`, `test_multiple_waste_and_whole_amounts`; vectors in `tests/fixtures/formulas.json` via `EvaluatorTest`. Seen by hand: 30.0188 + 10% = 33.0206 shown as 34; Rebar 3.3 shown as 10 (multiple of 10). |
| 2 | Working with every row | Seen by hand at 1280 and 390 px: each of the four rows shows its working in plain sight. `calculator.spec.ts` checks every row. |
| 3 | Never change a price | `CartAdderTest::test_adds_to_an_existing_line_and_sums_duplicates`, `test_worked_example`; `cart.spec.ts`. Seen: prices in the list are the products' own ($4.50, $6.25, $12.00, $18.99). Grep: the plugin has no price hook. |
| 4 | Never run a formula as code | `ParserTest` (hostile formulas, `test_bad_character_positions`, `test_named_errors`); `check_no_eval` in `bin/check`. Grep over `src/` for `eval(` found nothing. |
| 5 | Never trust the browser's product or quantity | `RestCartTest::test_body_cannot_change_products_or_quantities`, `RestTest::test_calculate_refusals`; the routes read only calculator id, version and inputs (`Rest.php`). |
| 6 | Never touch the cart unasked | `CartAdderTest::test_not_enough_stock_with_cart_already_holding_rebar`, `RestCartTest::test_one_cart_load_and_one_add_per_row`; `cart.spec.ts`. Seen: nothing is added on load or on typing; the cart is changed only after the button. |
| 7 | Never contact another host | `tests/e2e/org/no-outbound.spec.ts` (both tests). Grep: no `wp_remote_*`, `curl` or `file_get_contents` in `src/`. Seen: the front-end page loaded no other host. In the admin, two requests failed with `ERR_NAME_NOT_RESOLVED` while logging in and on the editor; they come from core or WooCommerce, not from our files (the editor's request list holds only the site's own URLs, checked for the first 60 of 125). |
| 8 | Never keep anything about a shopper | `ProblemsTest::test_failure_shape_and_numbers_only`, `test_failure_one_hour_rule`; `RestTest::test_calculate_failure_is_recorded_once`; `LifecycleTest::test_privacy_text_is_registered`. |
| 9 | Never do unbounded work | `RestTest::test_calculate_budget`, `LargeTest`, `DefinitionTest`; body cap in `Rest.php`; batches in `ProductCheckTest`. |

## Parity table, v0.1 rows

| Row (Where) | What proves it |
| --- | --- |
| Unit label per input (F1) | `DefinitionTest`; seen in the editor and on the form ("ft", "sq ft"). |
| Smallest/largest value, whole numbers only, "sold in multiples of" (F1, F2) | `InputsTest`, `DefinitionTest`, `CalculationTest::test_multiple_waste_and_whole_amounts`. |
| WooCommerce's own stock, sold individually, add-to-cart rules (F4, F5) | `CartAdderTest::test_validation_filter_refuses_with_a_notice`, `test_states_calculator`; `cart.spec.ts` "short stock adds what it can and names the rest". |
| Dimensions typed by the shopper; price shown before purchase; variations (F1, F4) | `calculator.spec.ts`; seen by hand (variation line "Corner block - 90°"). |
| Dashboard: one screen (F6) | `ScreenTest`, `screen.spec.ts`. Seen by hand (see below). |
| Area to packs by the owner's formula (F2) | `CalculationTest::test_worked_example`. |
| List updates by itself, plus a Calculate button (F4) | `calculator.spec.ts` "nothing is sent on load; one request follows the last keystroke ...". Seen: the Calculate button and the list. |
| Working under every row (F2, F4) | as Must never 2. |
| Waste allowance per calculator, per line switch (F1) | `CalculationTest::test_multiple_waste_and_whole_amounts`; seen (Standard block and Rebar add 10%, Corner block and Adhesive do not). |
| Any inputs and formulas (F1, F2) | `ParserTest`, `EvaluatorTest`, `CalculatorsFixtureTest`. |
| Line totals and estimated total, shown as the shop shows prices (F4) | `RestTest::test_calculate_worked_example_and_stock`; seen: $466.99 equals 153 + 175 + 120 + 18.99. |
| Notices for minimum and for stock (F4, F5) | `calculator.spec.ts` "short stock, a bad input and an empty list"; `cart.spec.ts`. |
| One-column layout on a narrow screen (F3) | Seen at 390 px: one column, no sideways scroll (`scrollWidth` 390). See finding 1. `embed.spec.ts`. |
| Classic and block cart, HPOS (§11) | `cart.spec.ts` (block and shortcode cart); `RestCartTest::test_order_from_the_cart_and_no_order_queries`. Not tried by hand. |
| Respects limits set by WooCommerce or other plugins (F5) | `CartAdderTest::test_validation_filter_*`, `test_variation_filter_arguments`. |
| Hooks of §9 (§9) | `CartAdderTest`, `RestTest::test_note_filter`, `RestCartTest::test_action_fires_once_with_values`. |
| Uninstall removes calculators, keeps products (§14) | `LifecycleTest::test_uninstall_site_*`, `tests/e2e/org/lifecycle.spec.ts`. |
| Translation ready (§11) | text domain used in every string read in the files above; no bundled translations. Not run through a translation tool. |
| No outside requests, no tracking, no personal data (§13) | as Must never 7 and 8. |
| Status header, daily check, WP-CLI, diagnostics, Site Health (§7) | `StatusTest`, `JobsTest`, `ProductCheckTest`, `CliTest`; Site Health not opened by hand. |

## Used by hand

Method: the dev site in Chrome through the browser tool (no Playwright script was written; it could not reach the site from the shell). The fixture's calculators (Wall, States, a draft) and products were seeded with `tests/e2e/fixtures/seed-calculators.php`.

| Flow | 1280 px | 390 px |
| --- | --- | --- |
| Open a page with the Wall block, type length 20 and height 8 | Four rows with working, quantities 34, 28, 10, 1, estimated total $466.99, estimate note, "Add 4 items to cart". Looks right. | Same content, one column, no sideways scroll. The three numbers of a row (quantity, price, total) sit under each other with no labels: finding 1. |
| Press "Add 4 items to cart" | Not screenshotted at this width. | A confirmation list "Added to your cart: 34 × Standard block, 28 × Corner block - 90°, 10 × Rebar, 1 × Adhesive" and a "View cart" link; the list stays. |
| Open the calculator in the editor, as administrator | Screenshot taken. Inputs and Items tables are cut off on the right, rows are tall with empty space, the blank last Items row shows a bare "Search" box: finding 2. | Seen. The page is 1893 px wide (`scrollWidth`), the Inputs and Items tables are cut off on the right and the page scrolls sideways; same rows tall and empty, same bare "Search" box. Finding 2 (comment added to #102). |
| Calculators screen, trash, restore, delete, Keep data, Check now | Seen with the fixture's three calculators plus a fourth with a 105-character name, and with none ("No calculators yet" and an Add calculator button). Check now: "Product check started. Reload this page to see the result.", then the green line shows the new check time. Trash: "Calculator moved to the trash.", "All (3) / Trash (1)", the trash list with Restore and Delete permanently (the long name wraps on four lines). Delete permanently shows the question with the full name, Delete and Cancel; Delete removed it. Keep data ticked and saved: "Saved." and the box stays ticked. Restore was not clicked by hand (covered by `screen.spec.ts`). | Keep data and the empty state look right (`scrollWidth` 390). The table shows its headings but each row shows only its name: status, inputs, lines, shortcode and problems cannot be reached. Finding 3, issue #105. |
| Shortcode page, cart page, checkout | Shortcode page: Wall 20 × 8 gives the same four rows, working and $466.99 as the block page. A height of 99 shows "Enter a number from 1 to 40." under the field, and the button stays off. Cart (block cart) after "Add 4 items to cart": 34, 28, 10 and 1 at the products' own prices, estimated total $466.99. Checkout (block checkout): the same four lines in the order summary, total $466.99. The dev site has no payment method, so Place Order shows "There are no payment methods available" and no order was placed (needs a payment gateway; not done). | Shortcode page: one column, no sideways scroll, the working under each row, the "Enter a number" error under the field. Cart and checkout: one column, `scrollWidth` 390, the cart's quantities and total match the list. The theme's floating search button sits over the Calculate button in a full-page screenshot only; it is the theme's, not ours. |
| Deactivate, uninstall | `wp plugin deactivate`: options and the 3 calculators stay; a page with the shortcode then shows the raw text `[performant_quantity_calculator id="21"]` to visitors, as WordPress does with any shortcode of a plugin that is off. `wp plugin uninstall --skip-delete` with Keep data ticked: the 3 calculators and `perfqty_db_version` and `perfqty_events` stay, `perfqty_state` and the Keep data setting go. A second uninstall: 0 calculators, no `perfqty_` options, all 7 products still there. The plugin was activated again afterwards. | Not applicable: WP-CLI, no screen. |

Nothing moved while loading on the pages seen; nothing was slow to a noticeable degree.

## Found

1. List at 390 px: quantity, price and total have no labels. Issue #101.
2. Editor at 1280 px: tables cut off, rows very tall. Issue #102. At 390 px the whole page is 1893 px wide.
3. Calculators screen at 390 px: headings show but each row shows only its name. Issue #105.

## Not checked

The files named as not read; Restore by hand; a payment and an order (the dev site has no gateway); a multisite network by hand; the page-cache and block-cart cases by hand; tax settings; a screen reader. Playwright was not run by hand-written script; the existing specs were not re-run here beyond `bin/check`.
