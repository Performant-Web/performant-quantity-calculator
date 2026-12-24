import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// SPEC §12 P1: on a site with only WooCommerce and the fixture's products, a calculator with a variation
// line is created, used and added to the cart; nothing asks for an account, a key or a card.

const SLUG = 'performant-quantity-calculator-for-woocommerce';
const wp = ( ...args: string[] ) => execFileSync( 'wp', args ).toString().trim();
const ASKS = /licen[sc]e|api key|your email|credit card|card number|sign in to|create an account/i;

test.describe( 'A fresh install', () => {
	test.beforeAll( () => {
		wp( 'plugin', 'activate', SLUG );
		wp( 'eval-file', path.join( __dirname, 'fixtures/seed-products.php' ) );
		wp( 'eval', 'foreach ( get_posts( array( "post_type" => "perfqty_calc", "post_status" => "any", "numberposts" => -1, "fields" => "ids" ) ) as $i ) { wp_delete_post( $i, true ); }' );
		wp( 'option', 'update', 'woocommerce_coming_soon', 'no' );
		wp( 'eval', 'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}woocommerce_sessions" );' );
	} );

	test( 'create, publish, calculate and add to the cart without an account, a key or a card', async ( { page, requestUtils, browser } ) => {
		await requestUtils.rest( { method: 'PUT', path: `/wp/v2/plugins/${ SLUG }/${ SLUG }`, data: { status: 'active' } } );

		await page.goto( '/wp-admin/post-new.php?post_type=perfqty_calc' );
		await page.locator( '#title' ).fill( 'Corner estimate' );
		await page.getByRole( 'button', { name: 'Add input' } ).click();
		await page.locator( '#perfqty-f-inputs-0-label' ).fill( 'Corners' );
		await page.locator( '#perfqty-f-inputs-0-key' ).fill( 'corners' );
		await page.locator( '#perfqty-f-inputs-0-min' ).fill( '0' );
		await page.locator( '#perfqty-f-inputs-0-max' ).fill( '100' );
		await page.locator( '#perfqty-f-inputs-0-whole' ).check();
		await page.locator( '#perfqty-f-inputs-0-default' ).fill( '4' );
		await page.locator( '#perfqty-f-lines-0-product_id + .select2-container' ).click();
		await page.locator( '.select2-search__field' ).fill( 'Corner block' );
		await page.locator( '.select2-results__option', { hasText: '90' } ).first().click();
		await page.locator( '#perfqty-f-lines-0-formula' ).fill( 'corners' );
		await expect( page.locator( 'body' ) ).not.toContainText( ASKS );
		await page.locator( '#publish' ).click();
		await expect( page.locator( '#perfqty-shortcode' ) ).toBeVisible();
		await expect( page.locator( 'body' ) ).not.toContainText( ASKS );

		const id = wp( 'post', 'list', '--post_type=perfqty_calc', '--post_status=publish', '--field=ID' ).split( '\n' )[ 0 ];
		const created = await requestUtils.createPage( { title: 'Corner estimate page', content: `[performant_quantity_calculator id="${ id }"]`, status: 'publish' } );

		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const shopper = await context.newPage();
		await shopper.goto( created.link );
		await expect( shopper.locator( 'body' ) ).not.toContainText( ASKS );
		await shopper.getByLabel( 'Corners' ).fill( '6' );
		await expect( shopper.locator( '.perfqty-list tbody tr' ) ).toHaveCount( 1 );
		await shopper.getByRole( 'button', { name: /^Add (1 items? )?to cart$/ } ).click();
		await expect( shopper.getByText( 'Added to your cart:' ) ).toBeVisible();
		await expect( shopper.locator( '.perfqty-added' ) ).toContainText( '7 × Corner block' );
		await expect( shopper.locator( '.perfqty-added' ) ).toContainText( '90°' );
		await context.close();
	} );
} );
