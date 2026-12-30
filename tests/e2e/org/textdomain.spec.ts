import { test, expect, type RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, readDebugLog, siteLanguage, testsCli } from '../utils/debug-log';
import { OUR_SCREEN } from '../utils/main-flow';

// Org pain suite, textdomain (QUALITY §3, SPEC §11 "every string translatable"): with the site in
// German and a test-only translation of two of our strings, the Dashboard, our screen, the Wall
// calculator's editor and, logged out, the Wall calculator's shortcode page load with our strings
// translated (so nothing of ours was translated before `init`) and no `_load_textdomain_just_in_time`
// notice for our text domain in debug.log.
const DOMAIN = 'performant-quantity-calculator-for-woocommerce';
const seed = () => testsCli( `wp eval-file wp-content/plugins/${ DOMAIN }/tests/e2e/fixtures/seed-calculators.php` );

async function pageLink( requestUtils: RequestUtils, title: string ): Promise< string > {
	const pages = ( await requestUtils.rest( { path: '/wp/v2/pages', params: { search: title, per_page: 20 } } ) ) as { title: { rendered: string }; link: string }[];
	return pages.find( ( p ) => p.title.rendered === title )!.link;
}

test.describe( 'Org pain suite: text domain', () => {
	test.describe.configure( { timeout: 180_000 } );

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'PUT', path: `/wp/v2/plugins/${ DOMAIN }/${ DOMAIN }`, data: { status: 'active' } } );
		seed();
		siteLanguage( 'de_DE' );
	} );

	test.afterAll( () => {
		siteLanguage( 'en_US' );
		seed();
	} );

	test( 'our strings are translated and our domain is never loaded early', async ( { page, browser, requestUtils } ) => {
		clearDebugLog();

		await page.goto( '/wp-admin/' );
		await expect( page.locator( '#wpadminbar' ) ).toBeAttached();

		await page.goto( OUR_SCREEN! );
		await expect( page.locator( 'h1' ).first() ).toHaveText( 'Mengenrechner' );

		const wall = testsCli( 'wp post list --post_type=perfqty_calc --post_status=any --name=wall --field=ID' ).trim().split( '\n' )[ 0 ];
		await page.goto( `/wp-admin/post.php?post=${ wall }&action=edit` );
		await expect( page.locator( '[data-perfqty-rows="lines"]' ) ).toBeVisible();

		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const shopper = await visitor.newPage();
		await shopper.goto( await pageLink( requestUtils, 'Wall estimate shortcode' ) );
		await expect( shopper.getByRole( 'button', { name: 'Berechnen' } ) ).toBeVisible();
		await visitor.close();

		const early = readDebugLog()
			.split( '\n' )
			.filter( ( line ) => line.includes( '_load_textdomain_just_in_time' ) && line.includes( `<code>${ DOMAIN }</code>` ) );
		expect( early, 'debug.log lines about our text domain loading too early' ).toEqual( [] );
	} );
} );
