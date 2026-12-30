import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { pageCache, testsCli } from './utils/debug-log';

const wp = ( ...args: string[] ) => execFileSync( 'wp', args, { stdio: 'inherit' } );
const fixture = ( name: string ) => path.join( __dirname, 'fixtures', name );
const WIDGET = 'wp-content/mu-plugins/perfqty-cart-widget.php';

async function pageLink( requestUtils: any, title: string ): Promise<string> {
	const pages = ( await requestUtils.rest( { path: '/wp/v2/pages', params: { search: title, per_page: 20 } } ) ) as { title: { rendered: string }; link: string }[];
	return pages.find( ( p ) => p.title.rendered === title )!.link;
}

// The shopper's cart is their WooCommerce session row, keyed by the customer id in the session cookie.
async function sessionCart( page: Page ): Promise<any[]> {
	const cookie = ( await page.context().cookies() ).find( ( c ) => c.name.startsWith( 'wp_woocommerce_session_' ) )!;
	const customer = decodeURIComponent( cookie.value ).split( '|' )[ 0 ];
	const code = `global $wpdb; $row = $wpdb->get_var( $wpdb->prepare( "SELECT session_value FROM {$wpdb->prefix}woocommerce_sessions WHERE session_key = %s", ${ JSON.stringify( customer ) } ) ); $cart = maybe_unserialize( maybe_unserialize( $row )['cart'] ); $out = array(); foreach ( $cart as $item ) { $product = wc_get_product( $item['product_id'] ); $out[] = array( 'name' => $product->get_name(), 'quantity' => $item['quantity'], 'line_subtotal' => $item['line_subtotal'], 'shipping_class' => $product->get_shipping_class(), 'keys' => array_keys( $item ) ); } echo wp_json_encode( $out );`;
	return JSON.parse( execFileSync( 'wp', [ 'eval', code ], { encoding: 'utf8' } ) );
}

async function fillWall( page: Page, values: Record<string, string> ) {
	for ( const [ label, value ] of Object.entries( values ) ) {
		await page.getByLabel( label ).fill( value );
	}
}

const WORKED = { 'Wall length': '40', 'Wall height': '8', 'Doors and windows': '21', Corners: '4' };
const LINES = [ '62 × Standard block', '28 × Corner block', '10 × Rebar', '1 × Adhesive' ];

async function addWorked( page: Page, link: string ) {
	await page.goto( link );
	await fillWall( page, WORKED );
	await expect( page.locator( '.perfqty-list tbody tr' ) ).toHaveCount( 4 );
	await page.getByRole( 'button', { name: 'Add 4 items to cart' } ).click();
	await expect( page.getByText( 'Added to your cart:' ) ).toBeVisible();
}

test.describe( 'Add to cart', () => {
	test.beforeAll( () => {
		wp( 'eval-file', fixture( 'seed-calculators.php' ) );
		testsCli( `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-quantity-calculator-for-woocommerce/tests/e2e/fixtures/cart-widget.php ${ WIDGET }` );
		wp( 'eval-file', fixture( 'cart-pages.php' ) );
	} );
	test.afterAll( () => testsCli( `rm -f ${ WIDGET }` ) );

	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'PUT', path: '/wp/v2/plugins/performant-quantity-calculator-for-woocommerce/performant-quantity-calculator-for-woocommerce', data: { status: 'active' } } );
		wp( 'eval', 'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}woocommerce_sessions" ); delete_metadata( "user", 0, "_woocommerce_persistent_cart_1", "", true );' );
	} );

	test( 'the list goes into the block cart and the shortcode cart', async ( { page, requestUtils } ) => {
		const posts: string[] = [];
		page.on( 'request', ( r ) => r.method() === 'POST' && r.url().includes( '/cart' ) && posts.push( r.url() ) );
		await addWorked( page, await pageLink( requestUtils, 'Wall estimate shortcode' ) );
		expect( posts ).toHaveLength( 1 );
		const added = page.locator( '.perfqty-added' );
		for ( const line of LINES ) {
			await expect( added ).toContainText( line );
		}
		await expect( added.getByRole( 'link', { name: 'View cart' } ) ).toBeVisible();
		await expect( page.locator( '.perfqty-list tbody tr' ) ).toHaveCount( 4 );

		await added.getByRole( 'link', { name: 'View cart' } ).click();
		await expect( page.getByText( 'Standard block' ).first() ).toBeVisible();
		await expect( page.getByText( 'Corner block' ).first() ).toBeVisible();
		await expect( page.getByText( 'Rebar' ).first() ).toBeVisible();
		await expect( page.getByText( 'Adhesive' ).first() ).toBeVisible();
		await expect( page.getByText( '$592.99' ).first() ).toBeVisible();

		await page.goto( await pageLink( requestUtils, 'Cart shortcode test' ) );
		await expect( page.locator( '.cart_item' ) ).toHaveCount( 4 );
		await expect( page.locator( '.cart-subtotal' ) ).toContainText( '$592.99' );
	} );

	test( 'short stock adds what it can and names the rest', async ( { page, requestUtils } ) => {
		await page.goto( await pageLink( requestUtils, 'Wall estimate shortcode' ) );
		await fillWall( page, { ...WORKED, 'Wall length': '400' } );
		await page.getByRole( 'button', { name: 'Add 3 of 4 items to cart' } ).click();
		await expect( page.getByText( 'Not added:' ) ).toBeVisible();
		await expect( page.locator( '.perfqty-added' ) ).toContainText( '70 × Rebar' );
		await expect( page.locator( '.perfqty-added' ) ).toContainText( 'Only 40 in stock' );
		await page.goto( await pageLink( requestUtils, 'Cart shortcode test' ) );
		await expect( page.locator( '.cart_item' ) ).toHaveCount( 3 );
		await expect( page.locator( '.cart_item', { hasText: 'Rebar' } ) ).toHaveCount( 0 );
	} );

	test( 'an add whose answer arrives after the list changed is still reported', async ( { page, requestUtils } ) => {
		await page.goto( await pageLink( requestUtils, 'Wall estimate shortcode' ) );
		await fillWall( page, WORKED );
		await expect( page.locator( '.perfqty-list tbody tr' ) ).toHaveCount( 4 );

		let release = () => {};
		const held = new Promise< void >( ( resolve ) => ( release = resolve ) );
		await page.route( '**/*cart*', async ( route ) => {
			if ( route.request().method() !== 'POST' ) {
				return route.continue();
			}
			await held;
			await route.continue();
		} );
		await page.getByRole( 'button', { name: 'Add 4 items to cart' } ).click();
		const recalculated = page.waitForResponse( ( r ) => r.url().includes( '/calculate' ) && r.ok() );
		await fillWall( page, { Corners: '5' } );
		await recalculated;
		await expect( page.locator( '.perfqty-results' ) ).not.toHaveAttribute( 'aria-busy', 'true' );
		await expect( page.locator( '.perfqty-list tbody tr' ) ).toHaveCount( 4 );

		release();
		const added = page.locator( '.perfqty-added' );
		await expect( page.getByText( 'Added to your cart:' ) ).toBeVisible();
		for ( const line of LINES ) {
			await expect( added ).toContainText( line );
		}
		await expect( page.locator( '.perfqty-results > :first-child' ) ).toHaveClass( /perfqty-added/ );

		// A rejected recalculation shows its field error and must leave the box's heading and lines alone.
		const cornersName = await page.getByLabel( 'Corners' ).getAttribute( 'name' );
		await page.route( '**/*calculate*', ( route ) =>
			route.fulfill( {
				status: 400,
				contentType: 'application/json',
				body: JSON.stringify( {
					code: 'perfqty_bad_input',
					message: 'Bad input.',
					data: { status: 400, errors: { [ cornersName as string ]: 'Enter a whole number.' } },
				} ),
			} )
		);
		await fillWall( page, { Corners: '6' } );
		await expect( page.getByText( 'Enter a whole number.' ) ).toBeVisible();
		await expect( page.getByText( 'Added to your cart:' ) ).toBeVisible();
		for ( const line of LINES ) {
			await expect( added ).toContainText( line );
		}

		await added.getByRole( 'link', { name: 'View cart' } ).click();
		await expect( page.locator( '.wp-block-woocommerce-cart' ) ).toBeVisible();
		await expect( page.getByText( 'Standard block' ).first() ).toBeVisible();
		await expect( page.getByText( 'Rebar' ).first() ).toBeVisible();
	} );

	test.describe( 'behind a page cache', () => {
		test.use( { storageState: { cookies: [], origins: [] } } );
		test.beforeEach( () => pageCache( 'on' ) );
		test.afterEach( () => pageCache( 'off' ) );

		test( 'a logged-out shopper adds the list from a cached page', async ( { page, requestUtils } ) => {
			await addWorked( page, await pageLink( requestUtils, 'Wall estimate shortcode' ) );
			await page.goto( await pageLink( requestUtils, 'Cart shortcode test' ) );
			await expect( page.locator( '.cart_item' ) ).toHaveCount( 4 );
		} );
	} );

	for ( const [ title, count ] of [
		[ 'Mini-cart test', '.wc-block-mini-cart__badge' ],
		[ 'Cart widget test', '.widget_shopping_cart_content .cart_list .mini_cart_item' ],
	] ) {
		test( `${ title }: the count changes without a reload`, async ( { page, requestUtils } ) => {
			await page.goto( await pageLink( requestUtils, title ) );
			let loads = 0;
			page.on( 'load', () => loads++ );
			const shown = page.locator( count ).first();
			await fillWall( page, WORKED );
			await expect( page.locator( '.perfqty-list tbody tr' ) ).toHaveCount( 4 );
			await page.getByRole( 'button', { name: 'Add 4 items to cart' } ).click();
			await expect( page.getByText( 'Added to your cart:' ) ).toBeVisible();
			if ( title === 'Mini-cart test' ) {
				await expect( shown ).toHaveText( '101' );
			} else {
				await expect( page.locator( count ) ).toHaveCount( 4 );
			}
			expect( loads ).toBe( 0 );
		} );
	}
} );

test.describe( 'Samples on a page', () => {
	test.beforeAll( () => wp( 'eval-file', fixture( 'seed-floor.php' ) ) );
	test.afterAll( () => wp( 'eval-file', fixture( 'seed-floor.php' ) ) );

	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'PUT', path: '/wp/v2/plugins/performant-quantity-calculator-for-woocommerce/performant-quantity-calculator-for-woocommerce', data: { status: 'active' } } );
		wp( 'eval', 'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}woocommerce_sessions" ); delete_metadata( "user", 0, "_woocommerce_persistent_cart_1", "", true );' );
	} );

	test( 'ticking a sample adds it to the total and the button, and the cart holds all three', async ( { page, requestUtils } ) => {
		const calculates: string[] = [];
		page.on( 'request', ( r ) => r.method() === 'POST' && r.url().includes( '/calculate' ) && calculates.push( r.url() ) );
		await page.goto( await pageLink( requestUtils, 'Floor estimate with calculator' ) );
		await page.getByLabel( 'Length', { exact: true } ).fill( '10.5' );
		await page.getByLabel( 'Width', { exact: true } ).fill( '13.12336' );
		await page.getByLabel( 'Layout' ).selectOption( 'straight' );
		const sample = page.getByRole( 'group', { name: 'Samples' } ).getByLabel( /Add a sample of Tile sample/ );
		await expect( sample ).not.toBeChecked();
		await expect( page.locator( '.perfqty-samples' ) ).toContainText( '$1.00' );
		await expect( page.locator( '.perfqty-total' ) ).toContainText( 'Estimated total: $159.58' );
		calculates.length = 0;
		await sample.check();
		await expect( page.locator( '.perfqty-total' ) ).toContainText( '$160.58' );
		expect( calculates ).toHaveLength( 1 );
		await page.getByRole( 'button', { name: 'Add 3 items to cart' } ).click();
		await expect( page.getByText( 'Added to your cart:' ) ).toBeVisible();
		await expect( page.locator( '.perfqty-added' ) ).toContainText( '38 × Tile' );
		await expect( page.locator( '.perfqty-added' ) ).toContainText( '2 × Adhesive' );
		await expect( page.locator( '.perfqty-added' ) ).toContainText( '1 × Tile sample' );
		const lines = await sessionCart( page );
		const byName = Object.fromEntries( lines.map( ( l ) => [ l.name, l ] ) );
		expect( Object.keys( byName ).sort() ).toEqual( [ 'Adhesive', 'Tile', 'Tile sample' ] );
		const own: Record<string, [ number, number ]> = { Tile: [ 38, 3.2 ], Adhesive: [ 2, 18.99 ], 'Tile sample': [ 1, 1.0 ] };
		for ( const [ name, [ quantity, price ] ] of Object.entries( own ) ) {
			expect( byName[ name ].quantity ).toBe( quantity );
			expect( Number( byName[ name ].line_subtotal ) ).toBeCloseTo( quantity * price, 2 );
			expect( byName[ name ].keys.filter( ( k: string ) => k.startsWith( 'perfqty' ) ) ).toEqual( [] );
		}
		expect( byName[ 'Tile sample' ].shipping_class ).toBe( 'small-parcel' );
	} );
} );

