import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { test, expect, request as pwRequest } from '@playwright/test';
import { submitLoginForm } from './utils/login';

// SPEC §15, question 1: the cart inside a REST request. (a) a logged-in customer's prices are
// those of their own tax location; (b) a guest's session started in a REST request is still
// there on the next page; (c) POST /calculate for a visitor with no cookies sets no cookie.

const SLUG = 'performant-quantity-calculator-for-woocommerce';
const wp = ( ...args: string[] ) => execFileSync( 'wp', args ).toString().trim();
const PROBE = path.join( __dirname, 'fixtures/session-probe.php' );
const HOME = 'http://localhost:8888';

test.describe( 'The cart inside a REST request (§15, question 1)', () => {
	let calculator = 0;
	let version = '';
	let productUrl = '';
	let comingSoon = 'no';

	test.beforeAll( async () => {
		wp( 'plugin', 'activate', SLUG );
		wp( 'eval-file', path.join( __dirname, 'fixtures/seed-calculators.php' ) );
		calculator = Number( wp( 'post', 'list', '--post_type=perfqty_calc', '--post_status=publish', '--title=Wall', '--field=ID' ).split( '\n' )[ 0 ] );
		version = wp( 'post', 'meta', 'get', String( calculator ), '_perfqty_version' );
		productUrl = wp( 'eval', `$d = \\Performant\\QuantityCalculator\\Definition::load( ${ calculator } ); echo get_permalink( $d['lines'][0]['product_id'] );` );
		// Guests and customers see the shop's "coming soon" page unless the site is open.
		comingSoon = wp( 'option', 'get', 'woocommerce_coming_soon' );
		wp( 'option', 'update', 'woocommerce_coming_soon', 'no' );
		wp( 'option', 'update', 'woocommerce_calc_taxes', 'yes' );
		wp( 'option', 'update', 'woocommerce_prices_include_tax', 'no' );
		wp( 'option', 'update', 'woocommerce_tax_display_shop', 'incl' );
		wp( 'option', 'update', 'woocommerce_default_country', 'US:CA' );
		wp( 'eval', "global $wpdb; $wpdb->query( \"DELETE FROM {$wpdb->prefix}woocommerce_tax_rates\" ); WC_Tax::_insert_tax_rate( array( 'tax_rate_country' => 'DE', 'tax_rate' => '19', 'tax_rate_name' => 'VAT', 'tax_rate_priority' => 1, 'tax_rate_class' => '' ) );" );
		wp( 'eval', `copy( '${ PROBE }', WPMU_PLUGIN_DIR . '/perfqty-session-probe.php' );` );
		wp( 'user', 'create', 'perfqty-de', 'perfqty-de@example.com', '--role=customer', '--user_pass=perfqty-pass' );
		wp( 'user', 'meta', 'update', 'perfqty-de', 'billing_country', 'DE' );
	} );

	test.afterAll( async () => {
		wp( 'eval', "@unlink( WPMU_PLUGIN_DIR . '/perfqty-session-probe.php' );" );
		wp( 'option', 'update', 'woocommerce_coming_soon', comingSoon );
		wp( 'user', 'delete', 'perfqty-de', '--yes' );
		wp( 'option', 'update', 'woocommerce_calc_taxes', 'no' );
		wp( 'option', 'delete', 'woocommerce_tax_display_shop' );
	} );

	const body = () => ( {
		data: { calculator, version, inputs: { length: '40', height: '8', openings: '21', corners: '4' } },
	} );

	test( '(c) a visitor with no cookies gets no cookie', async () => {
		const context = await pwRequest.newContext( { baseURL: HOME, storageState: { cookies: [], origins: [] } } );
		const response = await context.post( '/wp-json/performant-quantity/v1/calculate', body() );
		expect( response.status() ).toBe( 200 );
		expect( response.headersArray().filter( ( h ) => h.name.toLowerCase() === 'set-cookie' ) ).toHaveLength( 0 );
		await context.dispose();
	} );

	test( '(a) a logged-in customer sees their own tax location prices', async ( { browser } ) => {
		const context = await browser.newContext( { baseURL: HOME, storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await submitLoginForm( page, 'perfqty-de', 'perfqty-pass' );
		await page.goto( productUrl, { waitUntil: 'domcontentloaded' } );
		const shown = ( await page.locator( '.woocommerce-Price-amount, .wc-block-components-product-price' ).first().innerText() ).replace( /\s+/g, ' ' ).trim();
		const nonce = await page.evaluate( async () => ( await ( await fetch( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text() ) );
		const response = await context.request.post( '/wp-json/performant-quantity/v1/calculate', { ...body(), headers: { 'X-WP-Nonce': nonce } } );
		expect( response.status() ).toBe( 200 );
		const rows = ( await response.json() ).rows;
		const html = rows[ 0 ].price_html.replace( /<[^>]+>/g, '' ).replace( /&nbsp;/g, ' ' ).replace( /&#36;/g, '$' ).replace( /\s+/g, ' ' ).trim();
		expect( shown ).toContain( html );
		expect( html ).toContain( '5.36' ); // 4.50 with 19% VAT.
		await context.close();
	} );

	test( '(b) a guest session started in a REST request is there on the next page', async ( { browser } ) => {
		const context = await browser.newContext( { baseURL: HOME, storageState: { cookies: [], origins: [] } } );
		const response = await context.request.post( '/wp-json/perfqty-test/v1/session' );
		expect( response.status() ).toBe( 200 );
		const page = await context.newPage();
		await page.goto( '/cart/', { waitUntil: 'domcontentloaded' } );
		await expect( page.locator( 'body' ) ).toContainText( 'Standard block', { timeout: 20000 } );
		await context.close();
	} );
} );
