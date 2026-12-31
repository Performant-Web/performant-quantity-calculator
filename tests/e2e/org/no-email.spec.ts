import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { mailCalls, mailLogger, runDueCron, testsCli } from '../utils/debug-log';
import { mainFlow, OUR_SCREEN, setPluginStatus } from '../utils/main-flow';

// Org pain suite, no-email (QUALITY §3, SPEC §7): the plugin sends no mail. The test-only mu-plugin
// tests/e2e/fixtures/mail-logger.php short-circuits every wp_mail() and notes it. None of the flows
// below makes core send mail either, so any mail caught is a defect. The one mail the test sends itself
// (a probe, first in the test) proves the logger is loaded: the only call it may log is that probe.
const SLUG = 'performant-quantity-calculator-for-woocommerce';
const seed = () => testsCli( `wp eval-file wp-content/plugins/${ SLUG }/tests/e2e/fixtures/seed-calculators.php` );
const WORKED = { 'Wall length': '40', 'Wall height': '8', 'Doors and windows': '21', Corners: '4' };

test.describe( 'Org pain suite: no email', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => {
		seed();
		mailLogger( 'on' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		mailLogger( 'off' );
		await setPluginStatus( requestUtils, 'active' );
		testsCli( 'wp option delete perfqty_keep_data || true' );
		seed();
	} );

	test( 'activation, use, the product check, a shopper and the settings send no mail', async ( { browser, page, admin, editor, requestUtils } ) => {
		// Positive control: one deliberate mail through the logger, so a logger that isn't loaded fails here, not silently.
		testsCli( `wp eval 'wp_mail( "probe@example.invalid", "perfqty-probe", "probe" );'` );

		await setPluginStatus( requestUtils, 'inactive' );
		await setPluginStatus( requestUtils, 'active' );
		await mainFlow( { browser, page, admin, editor, requestUtils } );
		seed();

		const wall = testsCli( 'wp post list --post_type=perfqty_calc --post_status=any --name=wall --field=ID' ).trim().split( '\n' )[ 0 ];
		await page.goto( `/wp-admin/post.php?post=${ wall }&action=edit` );
		await page.locator( '#publish' ).click();
		await expect( page.locator( '#perfqty-shortcode' ) ).toBeVisible();

		await page.goto( OUR_SCREEN! );
		await page.getByRole( 'button', { name: 'Check now' } ).click();
		await expect( page.getByText( 'Product check started.' ) ).toBeVisible();
		await expect.poll( async () => {
			runDueCron();
			await page.goto( OUR_SCREEN! );
			return page.getByText( /Checking products:/ ).count();
		}, { timeout: 60_000 } ).toBe( 0 );

		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const shopper = await visitor.newPage();
		const pages = ( await requestUtils.rest( { path: '/wp/v2/pages', params: { search: 'Wall estimate shortcode', per_page: 20 } } ) ) as { title: { rendered: string }; link: string }[];
		await shopper.goto( pages.find( ( p ) => p.title.rendered === 'Wall estimate shortcode' )!.link );
		for ( const [ label, value ] of Object.entries( WORKED ) ) {
			await shopper.getByLabel( label ).fill( value );
		}
		await expect( shopper.locator( '.perfqty-list tbody tr' ) ).toHaveCount( 4 );
		await shopper.getByRole( 'button', { name: 'Add 4 items to cart' } ).click();
		await expect( shopper.getByText( 'Added to your cart:' ) ).toBeVisible();
		await visitor.close();

		await page.goto( OUR_SCREEN! );
		const keep = page.getByLabel( 'Keep data when the plugin is deleted' );
		await keep.check();
		await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect( page.getByText( 'Saved.' ) ).toBeVisible();
		await keep.uncheck();
		await page.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect( page.getByText( 'Saved.' ) ).toBeVisible();

		const calls = mailCalls();
		console.table( calls.map( ( call ) => ( { subject: call.subject, recipients: call.recipients, caller: call.callers.find( ( file ) => file.startsWith( 'plugins/' ) ) } ) ) );
		expect( calls.map( ( call ) => call.subject ), 'wp_mail() calls (SPEC §7: the plugin sends nothing; only the probe)' ).toEqual( [ 'perfqty-probe' ] );
	} );
} );
