# assets/src

`list.js` draws a list (built into both scripts); `calculator.js` is the page script; `editor.js` is the editor's test panel. `bin/build` writes `assets/*.js` from them.

## Telling a mini-cart that the cart changed (SPEC §15, question 2)

After a 200 from `POST /cart` with at least one added row, `calculator.js` dispatches two events, and no
dependency is added:

- the DOM event `wc-blocks_added_to_cart` on `document.body` (`detail: { preserveCartData: false }`). This alone
  updates the Mini-Cart block's count (0 to 101 items, no reload).
- only when `window.jQuery` exists, the jQuery event `wc_fragment_refresh` on `document.body`. This is what WooCommerce's
  `cart-fragments.js` listens for to fetch the widget's fragments again; the classic cart widget (WC_Widget_Cart) updates with it alone.
  The script loads only when a cart widget is active in a sidebar, so the page has nothing to notify without it.

Not tried: jQuery's `added_to_cart` by itself. `cart-fragments.js` reads the fragments it carries and they are not ours to build.

Tested by `tests/e2e/cart.spec.ts` ("the count changes without a reload"). No classic theme (Storefront or other) is in the dev image,
so the widget runs on the dev site's theme through a dev-only shortcode (`tests/e2e/fixtures/cart-widget.php`).
