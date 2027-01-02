import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';

// axe-core on our two admin screens and the calculator on a page (SPEC F3, F10, F11; QUALITY §3).
// axe-core comes from the dev image's node_modules; any serious or critical violation fails.

const SLUG = 'performant-quantity-calculator-for-woocommerce';
const SCREEN = '/wp-admin/admin.php?page=perfqty-calculators';
const TAGS = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];
const wp = ( ...args: string[] ) => execFileSync( 'wp', args, { encoding: 'utf8' } );
const fixture = ( name: string ) => wp( 'eval-file', path.join( __dirname, '../fixtures', name ) );

type Violation = { id: string; impact: string | null; help: string; nodes: { target: unknown }[] };

// Checks one area of the page. Violations in WordPress core's or WooCommerce's markup would be excluded
// here by selector, with the upstream ticket in a comment; none has been needed so far.
async function expectNoSeriousViolation( page: Page, include: string, name: string, testInfo: { attach: ( n: string, o: { body: string; contentType: string } ) => Promise<void> } ) {
	await page.addScriptTag( { path: require.resolve( 'axe-core/axe.min.js' ) } );
	const violations = await page.evaluate(
		async ( { include: area, tags } ) => {
			// @ts-expect-error axe is injected above.
			const result = await window.axe.run( { include: [ [ area ] ] }, { runOnly: { type: 'tag', values: tags } } );
			return result.violations as Violation[];
		},
		{ include, tags: TAGS }
	);
	await testInfo.attach( `axe-${ name }.json`, { body: JSON.stringify( violations, null, 2 ), contentType: 'application/json' } );
	const bad = violations.filter( ( v ) => v.impact === 'serious' || v.impact === 'critical' );
	expect( bad.map( ( v ) => `${ v.id }: ${ v.help } (${ v.nodes.map( ( n ) => JSON.stringify( n.target ) ).join( ', ' ) })` ) ).toEqual( [] );
}

async function pageLink( requestUtils: any, title: string ): Promise<string> {
	const pages = ( await requestUtils.rest( { path: '/wp/v2/pages', params: { search: title, per_page: 20 } } ) ) as { title: { rendered: string }; link: string }[];
	return pages.find( ( p ) => p.title.rendered === title )!.link;
}

// By title: a draft has no slug to look up by.
const calculatorId = ( title: string ) => {
	const rows: { ID: number; post_title: string }[] = JSON.parse( wp( 'post', 'list', '--post_type=perfqty_calc', '--post_status=any', '--fields=ID,post_title', '--format=json' ) );
	const row = rows.find( ( r ) => r.post_title === title );
	if ( ! row ) {
		throw new Error( `The fixture has no calculator named "${ title }".` );
	}
	return String( row.ID );
};
const editUrl = ( title: string ) => `/wp-admin/post.php?post=${ calculatorId( title ) }&action=edit`;

test.beforeEach( async ( { requestUtils } ) => {
	await requestUtils.rest( { method: 'PUT', path: `/wp/v2/plugins/${ SLUG }/${ SLUG }`, data: { status: 'active' } } );
} );

test.describe( 'axe-core on the admin screens', () => {
	test.beforeAll( () => {
		fixture( 'seed-calculators.php' );
		fixture( 'seed-floor.php' );
	} );
	test.afterAll( () => {
		fixture( 'seed-calculators.php' );
		fixture( 'seed-floor.php' );
	} );

	test( 'the list of calculators', async ( { page }, testInfo ) => {
		await page.goto( SCREEN );
		await expect( page.locator( 'tbody tr' ).first() ).toBeVisible();
		await expectNoSeriousViolation( page, '#wpbody-content', 'list', testInfo );
	} );

	test( 'the trash view and the empty state', async ( { page }, testInfo ) => {
		const id = calculatorId( 'Draft calculator' );
		wp( 'post', 'delete', id );
		try {
			await page.goto( `${ SCREEN }&view=trash` );
			await expect( page.locator( 'tbody tr', { hasText: 'Draft calculator' } ).first() ).toBeVisible();
			await expectNoSeriousViolation( page, '#wpbody-content', 'trash', testInfo );
		} finally {
			wp( 'post', 'update', id, '--post_status=draft' );
		}

		const ids = wp( 'post', 'list', '--post_type=perfqty_calc', '--post_status=any', '--field=ID' ).trim().split( '\n' ).filter( Boolean );
		wp( 'post', 'delete', ...ids, '--force' );
		await page.goto( SCREEN );
		await expectNoSeriousViolation( page, '#wpbody-content', 'empty', testInfo );
	} );

	for ( const title of [ 'Wall', 'Floor' ] ) {
		test( `the ${ title } calculator's editor`, async ( { page }, testInfo ) => {
			await page.goto( editUrl( title ) );
			await expect( page.locator( '[data-perfqty-rows="lines"]' ) ).toBeVisible( { timeout: 10_000 } );
			await page.getByRole( 'button', { name: 'Add item' } ).click( { timeout: 10_000 } );
			const addOption = page.getByRole( 'button', { name: 'Add option' } );
			if ( await addOption.count() ) {
				await addOption.first().click( { timeout: 10_000 } );
			}
			await expectNoSeriousViolation( page, '#wpbody-content', `editor-${ title }`, testInfo );
		} );
	}

	test( 'the editor with a field error showing', async ( { page }, testInfo ) => {
		await page.goto( editUrl( 'Wall' ) );
		await page.locator( '#perfqty-f-lines-0-formula' ).fill( 'length *' );
		await page.locator( '#publish' ).click();
		await expect( page.locator( '#wpbody-content .notice' ).first() ).toBeVisible( { timeout: 10_000 } );
		await expectNoSeriousViolation( page, '#wpbody-content', 'editor-error', testInfo );
	} );
} );

test.describe( 'axe-core on the calculator on a page', () => {
	test.beforeAll( () => {
		fixture( 'seed-calculators.php' );
		fixture( 'seed-floor.php' );
	} );
	test.afterAll( () => {
		fixture( 'seed-calculators.php' );
		fixture( 'seed-floor.php' );
	} );

	const WORKED = { 'Wall length': '40', 'Wall height': '8', 'Doors and windows': '21', Corners: '4' };
	const fill = async ( page: Page, values: Record<string, string> ) => {
		for ( const [ label, value ] of Object.entries( values ) ) {
			await page.getByLabel( label ).fill( value );
		}
	};

	test( 'the Wall calculator: empty, with the list, and with a field error', async ( { page, requestUtils }, testInfo ) => {
		await page.goto( await pageLink( requestUtils, 'Wall estimate shortcode' ) );
		await expect( page.getByLabel( 'Wall length' ) ).toBeVisible();
		await expectNoSeriousViolation( page, '.perfqty', 'wall-empty', testInfo );

		await fill( page, WORKED );
		await expect( page.locator( '.perfqty-list tbody tr' ) ).toHaveCount( 4 );
		await expectNoSeriousViolation( page, '.perfqty', 'wall-list', testInfo );

		await fill( page, { Corners: '2.5' } );
		const corners = page.getByLabel( 'Corners' );
		await expect( corners ).toHaveAttribute( 'aria-invalid', 'true' );
		const describedBy = await corners.getAttribute( 'aria-describedby' );
		expect( describedBy ).toBeTruthy();
		await expect( page.locator( `#${ describedBy!.split( ' ' ).join( ', #' ) }` ).first() ).toBeVisible();
		await expectNoSeriousViolation( page, '.perfqty', 'wall-error', testInfo );
	} );

	test( 'F3: every field has a label, the results region is live, Tab goes fields, Calculate, Add to cart', async ( { page, requestUtils } ) => {
		await page.goto( await pageLink( requestUtils, 'Wall estimate shortcode' ) );
		await fill( page, WORKED );
		await expect( page.locator( '.perfqty-list tbody tr' ) ).toHaveCount( 4 );

		const unlabelled = await page.locator( '.perfqty-form :is(input, select, textarea):not([type="hidden"])' ).evaluateAll( ( els ) =>
			els.filter( ( el ) => ! ( el.id && document.querySelector( `label[for="${ el.id }"]` ) ) && ! el.getAttribute( 'aria-label' ) ).map( ( el ) => el.outerHTML )
		);
		expect( unlabelled ).toEqual( [] );
		await expect( page.locator( '.perfqty-results' ) ).toHaveAttribute( 'aria-live', 'polite' );
		await expect( page.locator( '.perfqty-results .perfqty-list' ) ).toHaveCount( 1 );

		await page.getByLabel( 'Wall length' ).focus();
		const order: string[] = [];
		const describe = () => page.evaluate( () => {
			const el = document.activeElement as HTMLElement;
			return el.classList.contains( 'perfqty-calculate' ) ? 'calculate' : el.classList.contains( 'perfqty-add' ) ? 'add' : el.id || el.tagName;
		} );
		order.push( await describe() );
		// The product links inside the list sit between Calculate and Add to cart; they are not part of the order SPEC names.
		for ( let i = 0; i < 20 && order[ order.length - 1 ] !== 'add'; i++ ) {
			await page.keyboard.press( 'Tab' );
			const now = await describe();
			if ( now !== 'A' ) {
				order.push( now );
			}
		}
		const fieldIds = await page.locator( '.perfqty-field input' ).evaluateAll( ( els ) => els.map( ( el ) => el.id ) );
		expect( order ).toEqual( [ ...fieldIds, 'calculate', 'add' ] );
	} );

	test( 'the Floor calculator: Diagonal, width in metres, samples shown, one column at 400 px', async ( { page, requestUtils }, testInfo ) => {
		await page.setViewportSize( { width: 400, height: 900 } );
		await page.goto( await pageLink( requestUtils, 'Floor estimate with calculator' ) );
		await page.getByLabel( 'Length', { exact: true } ).fill( '10 ft 6 in' );
		await page.getByLabel( 'Width', { exact: true } ).fill( '4' );
		await page.getByLabel( 'Unit for Width' ).selectOption( { label: 'm' } );
		await page.getByLabel( 'Layout' ).selectOption( 'diagonal' );
		await expect( page.locator( '.perfqty-list tbody tr' ) ).toHaveCount( 3 );
		await expect( page.getByRole( 'group', { name: 'Samples' } ) ).toBeVisible();
		await expect( page.getByLabel( 'Layout' ) ).toHaveAccessibleName( /Layout/ );
		await expectNoSeriousViolation( page, '.perfqty', 'floor', testInfo );

		const tooWide = await page.locator( '.perfqty, .perfqty *' ).evaluateAll( ( els ) =>
			els.filter( ( el ) => el.getBoundingClientRect().right > window.innerWidth + 0.5 ).map( ( el ) => el.className || el.tagName )
		);
		expect( tooWide ).toEqual( [] );
	} );
} );
