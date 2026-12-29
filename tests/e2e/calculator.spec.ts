import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { pageCache } from './utils/debug-log';

const wp = ( ...args: string[] ) => execFileSync( 'wp', args, { stdio: 'inherit' } );
const seed = () => wp( 'eval-file', path.join( __dirname, 'fixtures/seed-calculators.php' ) );

async function pageLink( requestUtils: any, title: string ): Promise<string> {
	const pages = ( await requestUtils.rest( { path: '/wp/v2/pages', params: { search: title, per_page: 20 } } ) ) as { title: { rendered: string }; link: string }[];
	return pages.find( ( p ) => p.title.rendered === title )!.link;
}

async function fillWall( page: Page, values: Record<string, string> ) {
	for ( const [ label, value ] of Object.entries( values ) ) {
		await page.getByLabel( label ).fill( value );
	}
}

const seedFloor = () => wp( 'eval-file', path.join( __dirname, 'fixtures/seed-floor.php' ) );
const seedSale = () => wp( 'eval-file', path.join( __dirname, 'fixtures/seed-sale.php' ) );

const WORKED = { 'Wall length': '40', 'Wall height': '8', 'Doors and windows': '21', Corners: '4' };

test.describe( 'The list on a page', () => {
	test.beforeAll( seed );
	// change-wall.php edits the Wall; put the fixture's Wall back for later specs and --repeat-each.
	test.afterAll( seed );

	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'PUT', path: '/wp/v2/plugins/performant-quantity-calculator-for-woocommerce/performant-quantity-calculator-for-woocommerce', data: { status: 'active' } } );
	} );

	test( 'nothing is sent on load; one request follows the last keystroke and shows the worked example', async ( { page, requestUtils } ) => {
		const requests: { url: string; body: unknown }[] = [];
		page.on( 'request', ( r ) => r.url().includes( 'performant-quantity/v1' ) && requests.push( { url: r.url(), body: r.postDataJSON() } ) );
		// The clock is paused so the 400 ms debounce only fires when this test advances it.
		await page.clock.install();
		await page.goto( await pageLink( requestUtils, 'Wall estimate shortcode' ) );
		await expect( page.getByLabel( 'Wall length' ) ).toBeVisible();
		await page.clock.pauseAt( new Date( Date.now() + 60_000 ) );
		await page.clock.runFor( 1000 );
		expect( requests ).toHaveLength( 0 );
		await fillWall( page, WORKED );
		await page.clock.runFor( 400 );
		const rows = page.locator( '.perfqty-list tbody tr' );
		await expect( rows ).toHaveCount( 4 );
		await page.clock.runFor( 1000 );
		const calculates = requests.filter( ( r ) => r.url.includes( 'calculate' ) );
		expect( calculates ).toHaveLength( 1 );
		expect( Object.keys( calculates[ 0 ].body as object ).sort() ).toEqual( [ 'calculator', 'inputs', 'version' ] );
		for ( const quantity of [ '62', '28', '10', '1' ] ) {
			await expect( page.locator( '.perfqty-list td:nth-child(2)', { hasText: new RegExp( `^${ quantity }$` ) } ) ).toHaveCount( 1 );
		}
		const workings = page.locator( '.perfqty-working' );
		for ( let i = 0; i < 4; i++ ) {
			await expect( workings.nth( i ) ).toBeVisible();
			await expect( workings.nth( i ) ).not.toBeEmpty();
		}
		await expect( page.locator( '.perfqty-total' ) ).toContainText( 'Estimated total: $592.99' );
	} );

	test( 'below 600 px each number carries its heading, with no sideways scroll', async ( { page, requestUtils } ) => {
		await page.setViewportSize( { width: 390, height: 800 } );
		await page.goto( await pageLink( requestUtils, 'Wall estimate shortcode' ) );
		await fillWall( page, WORKED );
		const cells = page.locator( '.perfqty-list tbody tr' ).first().locator( 'td' );
		await expect( cells ).toHaveCount( 4 );
		const headings = [ 'Quantity', 'Price', 'Total' ];
		for ( let i = 0; i < headings.length; i++ ) {
			const cell = cells.nth( i + 1 );
			await expect( cell ).toHaveAttribute( 'data-label', headings[ i ] );
			// innerText leaves out ::before, so the heading is read from what the browser draws there.
			const shown = await cell.evaluate( ( el: HTMLElement ) => getComputedStyle( el, '::before' ).content + el.innerText );
			expect( shown ).toMatch( new RegExp( `^"${ headings[ i ] } "\\S` ) );
		}
		expect( await page.evaluate( () => document.documentElement.scrollWidth <= document.documentElement.clientWidth ) ).toBe( true );

		await page.setViewportSize( { width: 1280, height: 800 } );
		await expect( page.locator( '.perfqty-list thead' ) ).toBeVisible();
	} );

	test( 'short stock, a bad input and an empty list', async ( { page, requestUtils } ) => {
		await page.goto( await pageLink( requestUtils, 'Wall estimate shortcode' ) );
		await fillWall( page, { ...WORKED, 'Wall length': '400' } );
		await expect( page.getByText( 'Only 40 in stock' ) ).toBeVisible();
		await expect( page.getByRole( 'button', { name: 'Add 3 of 4 items to cart' } ) ).toBeEnabled();
		await expect( page.locator( '.perfqty-total' ) ).toContainText( 'Estimated total: $3,226.45' );

		await page.getByLabel( 'Corners' ).fill( '2.5' );
		await page.getByRole( 'button', { name: 'Calculate' } ).click();
		await expect( page.getByText( 'Enter a whole number.' ) ).toBeVisible();
		await expect( page.locator( '.perfqty-list' ) ).toHaveCount( 0 );

		wp( 'eval-file', path.join( __dirname, 'fixtures/change-wall.php' ), 'zero' );
		await page.getByLabel( 'Corners' ).fill( '4' );
		await page.getByLabel( 'Wall length' ).fill( '41' );
		await page.getByRole( 'button', { name: 'Calculate' } ).click();
		await expect( page.getByText( 'Nothing is needed for these measurements.' ) ).toBeVisible();
		await expect( page.locator( '.perfqty-add' ) ).toBeDisabled();
	} );

	test.describe( 'behind a page cache', () => {
		test.use( { storageState: { cookies: [], origins: [] } } );

		test.beforeEach( () => {
			seed();
			seedFloor();
			pageCache( 'on' );
		} );
		// The test adds an option to the Floor calculator; reseed it so the next spec starts clean.
		test.afterEach( () => {
			pageCache( 'off' );
			seedFloor();
		} );

		test( 'a form cached before an input was added is redrawn in place', async ( { page, requestUtils } ) => {
			const link = await pageLink( requestUtils, 'Wall estimate shortcode' );
			await page.goto( link );
			await expect( page.getByLabel( 'Wall length' ) ).toBeVisible();
			wp( 'eval-file', path.join( __dirname, 'fixtures/change-wall.php' ), 'depth' );
			await page.goto( link );
			await expect( page.getByLabel( 'Wall depth' ) ).toHaveCount( 0 );
			await fillWall( page, WORKED );
			await expect( page.getByLabel( 'Wall depth' ) ).toBeVisible();
			await expect( page.getByText( 'This calculator has been updated. Check your measurements, then press Calculate.' ) ).toBeVisible();
			await expect( page.getByLabel( 'Wall length' ) ).toHaveValue( '40' );
			await expect( page.getByLabel( 'Corners' ) ).toHaveValue( '4' );
			await page.getByLabel( 'Wall depth' ).fill( '2' );
			await expect( page.locator( '.perfqty-list tbody tr' ) ).toHaveCount( 4 );
		} );

		test( 'a drop-down cached before an option was added is redrawn with it', async ( { page, requestUtils } ) => {
			const link = await pageLink( requestUtils, 'Floor estimate with calculator' );
			await page.goto( link );
			await expect( page.getByLabel( 'Layout' ) ).toBeVisible();
			wp( 'eval-file', path.join( __dirname, 'fixtures/change-floor.php' ) );
			await page.goto( link );
			await expect( page.getByLabel( 'Layout' ).locator( 'option' ) ).toHaveCount( 2 );
			await page.getByLabel( 'Length', { exact: true } ).fill( '10' );
			await page.getByLabel( 'Width', { exact: true } ).fill( '12' );
			await expect( page.getByLabel( 'Layout' ).locator( 'option' ) ).toHaveCount( 3 );
			await expect( page.getByText( 'This calculator has been updated. Check your measurements, then press Calculate.' ) ).toBeVisible();
			await expect( page.getByLabel( 'Length', { exact: true } ) ).toHaveValue( '10' );
			await expect( page.getByLabel( 'Width', { exact: true } ) ).toHaveValue( '12' );
			await expect( page.getByLabel( 'Layout' ) ).toHaveValue( 'straight' );
		} );

		test( 'a cached copy gets the new quantities and note with no message', async ( { page, requestUtils } ) => {
			const link = await pageLink( requestUtils, 'Wall estimate shortcode' );
			await page.goto( link );
			wp( 'eval-file', path.join( __dirname, 'fixtures/change-wall.php' ), 'formula' );
			await page.goto( link );
			await fillWall( page, WORKED );
			await expect( page.getByText( 'Updated note.' ) ).toBeVisible();
			await expect( page.getByText( 'This calculator has been updated' ) ).toHaveCount( 0 );
		} );
	} );
} );

test.describe( 'The saving on sale items', () => {
	test.beforeAll( seedSale );
	test.afterAll( seed );

	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'PUT', path: '/wp/v2/plugins/performant-quantity-calculator-for-woocommerce/performant-quantity-calculator-for-woocommerce', data: { status: 'active' } } );
	} );

	test( 'a row on sale shows the struck regular total and "You save"; a list without a sale shows neither', async ( { page, requestUtils } ) => {
		await page.goto( await pageLink( requestUtils, 'Sale estimate' ) );
		await page.getByLabel( 'Count', { exact: true } ).fill( '16' );
		await page.getByRole( 'button', { name: 'Calculate' } ).click();
		await expect( page.locator( '.perfqty-list del' ) ).toContainText( '$160.00' );
		await expect( page.locator( '.perfqty-list del' ) ).toContainText( 'Regular total:' );
		await expect( page.locator( '.perfqty-list td' ).filter( { hasText: '$120.00' } ) ).toHaveCount( 1 );
		await expect( page.locator( '.perfqty-saving' ) ).toHaveText( 'You save $40.00.' );

		await page.goto( await pageLink( requestUtils, 'Full price estimate' ) );
		await page.getByLabel( 'Count', { exact: true } ).fill( '16' );
		await page.getByRole( 'button', { name: 'Calculate' } ).click();
		await expect( page.locator( '.perfqty-list' ) ).toBeVisible();
		await expect( page.locator( '.perfqty-list del' ) ).toHaveCount( 0 );
		await expect( page.locator( '.perfqty-saving' ) ).toHaveCount( 0 );
	} );
} );

test.describe( 'A choice input on a page', () => {
	test.beforeAll( seedFloor );
	test.afterAll( seedFloor );

	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'PUT', path: '/wp/v2/plugins/performant-quantity-calculator-for-woocommerce/performant-quantity-calculator-for-woocommerce', data: { status: 'active' } } );
	} );

	test( 'choosing Diagonal after Straight adds the Trim row after one request', async ( { page, requestUtils } ) => {
		const requests: string[] = [];
		page.on( 'request', ( r ) => r.url().includes( 'performant-quantity/v1' ) && requests.push( r.url() ) );
		await page.goto( await pageLink( requestUtils, 'Floor estimate with calculator' ) );
		await page.getByLabel( 'Length', { exact: true } ).fill( '10' );
		await page.getByLabel( 'Width', { exact: true } ).fill( '12' );
		await expect( page.locator( '.perfqty-list tbody tr' ) ).toHaveCount( 2 );
		await expect( page.getByRole( 'cell', { name: 'Trim' } ) ).toHaveCount( 0 );
		requests.length = 0;
		await page.getByLabel( 'Layout' ).selectOption( 'diagonal' );
		await expect( page.locator( '.perfqty-list tbody tr' ) ).toHaveCount( 3 );
		await expect( page.getByRole( 'cell', { name: 'Trim' } ) ).toHaveCount( 1 );
		expect( requests ).toHaveLength( 1 );
	} );
} );

test.describe( 'Units and feet and inches on a page', () => {
	test.beforeAll( seedFloor );
	test.afterAll( seedFloor );

	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'PUT', path: '/wp/v2/plugins/performant-quantity-calculator-for-woocommerce/performant-quantity-calculator-for-woocommerce', data: { status: 'active' } } );
	} );

	test( 'length 10 ft 6 in and width 4 m give Tile 38 with the working, in one column at 400 px', async ( { page, requestUtils } ) => {
		await page.setViewportSize( { width: 400, height: 900 } );
		await page.goto( await pageLink( requestUtils, 'Floor estimate with calculator' ) );
		await page.getByLabel( 'Length', { exact: true } ).fill( '10 ft 6 in' );
		await page.getByLabel( 'Width', { exact: true } ).fill( '4' );
		await page.getByLabel( 'Unit for Width' ).selectOption( { label: 'm' } );
		const row = page.locator( '.perfqty-list tbody tr', { hasText: 'Tile' } );
		await expect( row ).toContainText( '38' );
		await expect( page.locator( '.perfqty-list' ) ).toContainText( '10 ft 6 in = 10.5 ft; 4 m = 13.1234 ft;' );
		const boxes = await page.locator( '.perfqty-field' ).evaluateAll( ( els ) => els.map( ( e ) => Math.round( e.getBoundingClientRect().left ) ) );
		expect( new Set( boxes ).size ).toBe( 1 );
	} );
} );
