import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

const SLUG = 'performant-quantity-calculator-for-woocommerce';
const SCREEN = '/wp-admin/admin.php?page=perfqty-calculators';

test.describe( 'The screen, without JavaScript', () => {
	test.use( { javaScriptEnabled: false } );

	test.beforeAll( async () => {
		execFileSync( 'wp', [ 'eval-file', path.join( __dirname, 'fixtures/seed-calculators.php' ) ], { stdio: 'inherit' } );
	} );

	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'PUT', path: `/wp/v2/plugins/${ SLUG }/${ SLUG }`, data: { status: 'active' } } );
	} );

	// Runs even when an assertion fails, so a failed run cannot leave the option for later specs.
	test.afterAll( async () => {
		try {
			execFileSync( 'wp', [ 'option', 'delete', 'perfqty_keep_data' ] );
		} catch {
			// Absent when the first test failed before it saved the option.
		}
	} );

	test( 'lists, trashes, restores, deletes and keeps data', async ( { page } ) => {
		await page.goto( SCREEN );
		const wall = page.locator( 'tr', { hasText: 'Wall' } ).first();
		await expect( wall.locator( 'td' ).nth( 1 ) ).toHaveText( 'Live' );
		await expect( page.locator( 'tr', { hasText: 'States' } ).locator( 'td' ).nth( 1 ) ).toHaveText( 'Live' );
		await expect( page.locator( 'tr', { hasText: 'Draft calculator' } ).locator( 'td' ).nth( 1 ) ).toHaveText( 'Draft' );
		await expect( wall.locator( 'code' ) ).toContainText( '[performant_quantity_calculator id="' );

		await wall.getByRole( 'link', { name: 'Trash', exact: true } ).click();
		await expect( page.getByText( 'Calculator moved to the trash.' ) ).toBeVisible();
		await page.getByRole( 'link', { name: /^Trash \(1\)/ } ).click();

		await page.locator( 'tr', { hasText: 'Wall' } ).getByRole( 'link', { name: 'Restore' } ).click();
		await expect( page.getByText( 'Calculator restored as a draft.' ) ).toBeVisible();
		await expect( page.locator( 'tr', { hasText: 'Wall' } ).locator( 'td' ).nth( 1 ) ).toHaveText( 'Draft' );
		await expect( page.locator( 'tr', { hasText: 'Wall' } ).locator( 'td' ).nth( 2 ) ).not.toHaveText( '0' );

		await page.locator( 'tr', { hasText: 'Wall' } ).getByRole( 'link', { name: 'Trash', exact: true } ).click();
		await page.getByRole( 'link', { name: /^Trash \(1\)/ } ).click();
		await page.getByRole( 'link', { name: 'Delete permanently' } ).click();
		await expect( page.getByText( 'Delete "Wall" for good? This cannot be undone.' ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Delete', exact: true } ).click();
		await expect( page.getByText( 'Calculator deleted.' ) ).toBeVisible();

		await page.getByLabel( 'Keep data when the plugin is deleted' ).check();
		await page.getByRole( 'button', { name: 'Save' } ).click();
		await expect( page.getByText( 'Saved.' ) ).toBeVisible();
		expect( execFileSync( 'wp', [ 'option', 'get', 'perfqty_keep_data' ] ).toString().trim() ).toBe( '1' );
	} );

	test( 'Copy lands on the copy\'s edit screen', async ( { page } ) => {
		await page.goto( SCREEN );
		await page.locator( 'tr', { hasText: 'States' } ).first().getByRole( 'link', { name: 'Copy', exact: true } ).click();
		await expect( page ).toHaveURL( /post\.php\?post=\d+&action=edit/ );
		await expect( page.locator( '#title' ) ).toHaveValue( 'Copy of States' );
	} );

	test( 'Check now queues a run and the screen shows it done after the job ran', async ( { page } ) => {
		execFileSync( 'wp', [ 'eval-file', path.join( __dirname, 'fixtures/seed-calculators.php' ) ] );
		await page.goto( SCREEN );
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( page.getByText( 'Product check started.' ) ).toBeVisible();
		execFileSync( 'wp', [ 'cron', 'event', 'run', 'perfqty_job_check' ] );
		await page.goto( SCREEN );
		await expect( page.getByText( /Checking products:/ ) ).toHaveCount( 0 );
		await expect( page.getByRole( 'button', { name: 'Check now' } ) ).toBeEnabled();
		await expect( page.locator( '[data-perfqty-notice]' ).first() ).toHaveClass( /notice-success/ );
	} );
} );

test.describe( 'The screen at 390 px', () => {
	test.beforeAll( async () => {
		execFileSync( 'wp', [ 'eval-file', path.join( __dirname, 'fixtures/seed-calculators.php' ) ], { stdio: 'inherit' } );
	} );

	test( 'the status, problems and shortcode are reachable from the row', async ( { page } ) => {
		await page.setViewportSize( { width: 390, height: 800 } );
		await page.goto( SCREEN );
		const row = page.locator( 'tbody tr', { hasText: 'Draft calculator' } ).first();
		await expect( row.locator( 'code' ) ).toBeHidden();
		await row.locator( '.toggle-row' ).click();
		await expect( row.locator( 'code' ) ).toBeVisible();
		await expect( row.locator( 'td.column-status' ) ).toBeVisible();
		await expect( row.locator( 'td.column-problems' ) ).toBeVisible();
		await expect( row.locator( 'td.column-shortcode' ) ).toHaveAttribute( 'data-colname', 'Shortcode' );
	} );

	test( 'the trashed row reveals its hidden cells in the trash view', async ( { page } ) => {
		const { id, status } = draftCalculator();
		execFileSync( 'wp', [ 'post', 'delete', id ] );
		try {
			await page.setViewportSize( { width: 390, height: 800 } );
			await page.goto( `${ SCREEN }&view=trash` );
			const row = page.locator( 'tbody tr', { hasText: 'Draft calculator' } ).first();
			await expect( row.locator( 'td.column-status' ) ).toBeHidden();
			await row.locator( '.toggle-row' ).click();
			await expect( row.locator( 'td.column-status' ) ).toBeVisible();
			await expect( row.locator( 'td.column-problems' ) ).toBeVisible();
		} finally {
			execFileSync( 'wp', [ 'post', 'update', id, `--post_status=${ status }` ] );
		}
	} );
} );

test.describe( 'The screen at 1280 px', () => {
	test.beforeAll( async () => {
		execFileSync( 'wp', [ 'eval-file', path.join( __dirname, 'fixtures/seed-calculators.php' ) ], { stdio: 'inherit' } );
	} );

	test( 'the status, problems and shortcode show in the row without a click', async ( { page } ) => {
		await page.setViewportSize( { width: 1280, height: 800 } );
		await page.goto( SCREEN );
		const row = page.locator( 'tbody tr', { hasText: 'Draft calculator' } ).first();
		await expect( row.locator( '.toggle-row' ) ).toBeHidden();
		await expect( row.locator( 'td.column-status' ) ).toBeVisible();
		await expect( row.locator( 'td.column-problems' ) ).toBeVisible();
		await expect( row.locator( 'td.column-shortcode' ) ).toBeVisible();
		await expect( row.locator( 'td.column-shortcode code' ) ).toBeVisible();
	} );
} );

/**
 * The fixture's "Draft calculator": its id and status, from WP-CLI's JSON.
 */
function draftCalculator(): { id: string; status: string } {
	const rows: { ID: number; post_status: string; post_title: string }[] = JSON.parse(
		execFileSync( 'wp', [ 'post', 'list', '--post_type=perfqty_calc', '--post_status=any', '--fields=ID,post_status,post_title', '--format=json' ] ).toString()
	);
	const row = rows.find( ( r ) => r.post_title === 'Draft calculator' );
	if ( ! row ) {
		throw new Error( 'The fixture has no calculator named "Draft calculator".' );
	}
	return { id: String( row.ID ), status: row.post_status };
}
