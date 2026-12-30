import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';

const SLUG = 'performant-quantity-calculator-for-woocommerce';
const NEW_CALCULATOR = '/wp-admin/post-new.php?post_type=perfqty_calc';

type Input = [ label: string, key: string, unit: string, min: string, max: string, whole: boolean, fallback: string ];
const INPUTS: Input[] = [
	[ 'Wall length', 'length', 'ft', '1', '1000', false, '' ],
	[ 'Wall height', 'height', 'ft', '1', '40', false, '' ],
	[ 'Doors and windows', 'openings', 'sq ft', '0', '10000', false, '0' ],
	[ 'Corners', 'corners', '', '0', '100', true, '4' ],
];
// product search, label, formula, add waste, sold in multiples of
const LINES: [ string, string, string, string, boolean, string ][] = [
	[ 'Standard block', 'Standard block', '(length * height - openings) / 5.33', 'x', true, '1' ],
	[ 'Corner block', 'Corner block', 'corners * ceil(height / 1.33)', '90', false, '1' ],
	[ 'Rebar', 'Rebar', 'length * 3 / 20', 'x', true, '10' ],
	[ 'Adhesive', 'Adhesive', '(length * height - openings) / 750', 'x', false, '1' ],
];

async function fillInput( page: Page, i: number, [ label, key, unit, min, max, whole, fallback ]: Input ) {
	await page.locator( `#perfqty-f-inputs-${ i }-label` ).fill( label );
	await page.locator( `#perfqty-f-inputs-${ i }-key` ).fill( key );
	await page.locator( `#perfqty-f-inputs-${ i }-unit` ).fill( unit );
	await page.locator( `#perfqty-f-inputs-${ i }-min` ).fill( min );
	await page.locator( `#perfqty-f-inputs-${ i }-max` ).fill( max );
	if ( whole ) {
		await page.locator( `#perfqty-f-inputs-${ i }-whole` ).check();
	}
	await page.locator( `#perfqty-f-inputs-${ i }-default` ).fill( fallback );
}

async function fillLine( page: Page, i: number, [ search, label, formula, pick, waste, multiple ]: ( typeof LINES )[ number ] ) {
	await page.locator( `#perfqty-f-lines-${ i }-product_id + .select2-container` ).click();
	await page.locator( '.select2-search__field' ).fill( search );
	const options = page.locator( '.select2-results__option', { hasText: pick === 'x' ? search : pick } );
	await options.first().click();
	await page.locator( `#perfqty-f-lines-${ i }-label` ).fill( label );
	await page.locator( `#perfqty-f-lines-${ i }-formula` ).fill( formula );
	if ( ! waste ) {
		await page.locator( `#perfqty-f-lines-${ i }-waste` ).uncheck();
	}
	await page.locator( `#perfqty-f-lines-${ i }-multiple` ).fill( multiple );
}

test.describe( 'The editor', () => {
	test.beforeAll( async () => {
		execFileSync( 'wp', [ 'eval-file', path.join( __dirname, 'fixtures/seed-products.php' ) ], { stdio: 'inherit' } );
	} );

	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'PUT', path: `/wp/v2/plugins/${ SLUG }/${ SLUG }`, data: { status: 'active' } } );
	} );

	test( 'tests an unsaved Wall calculator, then publishes it', async ( { page } ) => {
		await page.goto( NEW_CALCULATOR );
		for ( let i = 0; i < INPUTS.length; i++ ) {
			if ( i > 0 ) {
				await page.getByRole( 'button', { name: 'Add input' } ).click();
			}
			await fillInput( page, i, INPUTS[ i ] );
		}
		for ( let i = 0; i < LINES.length; i++ ) {
			if ( i > 0 ) {
				await page.getByRole( 'button', { name: 'Add item' } ).click();
			}
			await fillLine( page, i, LINES[ i ] );
		}
		await page.getByLabel( 'Wall length (ft)' ).fill( '40' );
		await page.getByLabel( 'Wall height (ft)' ).fill( '8' );
		await page.getByLabel( 'Doors and windows (sq ft)' ).fill( '21' );
		await page.getByLabel( 'Corners' ).last().fill( '4' );
		await page.locator( '[data-perfqty-test-panel]' ).getByRole( 'button', { name: 'Test' } ).click();

		const rows = page.locator( '[data-perfqty-test-panel] table.perfqty-list tbody tr' );
		await expect( rows ).toHaveCount( 4 );
		for ( const [ i, quantity ] of [ '62', '28', '10', '1' ].entries() ) {
			await expect( rows.nth( i ).locator( 'td' ).nth( 1 ) ).toHaveText( quantity );
			await expect( rows.nth( i ).locator( '.perfqty-working' ) ).not.toBeEmpty();
		}

		await page.locator( '#publish' ).click();
		await expect( page.locator( '#perfqty-shortcode' ) ).toBeVisible();
	} );

	test( 'builds a choice input and a line shown only for one answer, tests it, then publishes', async ( { page } ) => {
		await page.goto( NEW_CALCULATOR );
		await fillInput( page, 0, [ 'Length', 'length', 'ft', '1', '100', false, '' ] );
		await page.getByRole( 'button', { name: 'Add input' } ).click();
		await fillInput( page, 1, [ 'Width', 'width', 'ft', '1', '100', false, '' ] );
		await page.getByRole( 'button', { name: 'Add input' } ).click();
		await page.locator( '#perfqty-f-inputs-2-label' ).fill( 'Layout' );
		await page.locator( '#perfqty-f-inputs-2-key' ).fill( 'layout' );
		await page.locator( '#perfqty-f-inputs-2-type' ).selectOption( 'choice' );
		await expect( page.locator( '#perfqty-f-inputs-2-min' ) ).toBeHidden();

		// The first option fills the table's first row; the second is added with the keyboard.
		await page.locator( '#perfqty-f-inputs-2-options-0-label' ).fill( 'Straight' );
		await expect( page.locator( '#perfqty-f-inputs-2-options-0-key' ) ).toHaveValue( 'straight' );
		await page.locator( '#perfqty-f-inputs-2-options-0-value' ).fill( '1' );
		await page.getByRole( 'button', { name: 'Add option' } ).focus();
		await page.keyboard.press( 'Enter' );
		await expect( page.locator( '#perfqty-f-inputs-2-options-1-label' ) ).toBeFocused();
		await page.keyboard.type( 'Diagonal' );
		await page.locator( '#perfqty-f-inputs-2-options-1-value' ).fill( '1.15' );
		await expect( page.getByRole( 'button', { name: 'Move Straight down' } ) ).toBeVisible();
		await page.locator( '#perfqty-f-inputs-2-default-choice' ).selectOption( 'straight' );

		await fillLine( page, 0, [ 'Standard block', 'Standard block', 'length * width * layout / 5.33', 'x', true, '1' ] );
		await page.getByRole( 'button', { name: 'Add item' } ).click();
		await fillLine( page, 1, [ 'Corner block', 'Trim', '(length + width) * 2 / 3', '90', false, '1' ] );
		await page.locator( '#perfqty-f-lines-1-show_if-input' ).selectOption( 'layout' );
		await page.locator( '#perfqty-f-lines-1-show_if-input' ).locator( '..' ).getByLabel( 'Diagonal' ).check();

		const panel = page.locator( '[data-perfqty-test-panel]' );
		await panel.getByLabel( 'Length (ft)' ).fill( '12' );
		await panel.getByLabel( 'Width (ft)' ).fill( '11' );
		const rows = panel.locator( 'table.perfqty-list tbody tr' );
		await expect( panel.getByLabel( 'Layout' ) ).toHaveValue( 'straight' );
		await panel.getByRole( 'button', { name: 'Test' } ).click();
		await expect( rows ).toHaveCount( 1 );
		await expect( rows.first() ).toContainText( 'Standard block' );

		await panel.getByLabel( 'Layout' ).selectOption( 'diagonal' );
		await panel.getByRole( 'button', { name: 'Test' } ).click();
		await expect( rows ).toHaveCount( 2 );
		await expect( rows.nth( 1 ) ).toContainText( 'Trim' );
		await expect( rows.nth( 1 ).locator( 'td' ).nth( 1 ) ).toHaveText( '16' );

		await page.locator( '#publish' ).click();
		await expect( page.locator( '#perfqty-shortcode' ) ).toBeVisible();
		await expect( page.locator( '#perfqty-f-inputs-2-options-1-key' ) ).toHaveValue( 'diagonal' );
		await expect( page.locator( '#perfqty-f-lines-1-show_if-input' ) ).toHaveValue( 'layout' );
	} );

	test( 'moves a row by keyboard and suggests a key from the label', async ( { page } ) => {
		await page.goto( NEW_CALCULATOR );
		await fillInput( page, 0, INPUTS[ 0 ] );
		await page.getByRole( 'button', { name: 'Add input' } ).click();
		await page.locator( '#perfqty-f-inputs-1-label' ).fill( 'Wall length' );
		await expect( page.locator( '#perfqty-f-inputs-1-key' ) ).toHaveValue( 'wall_length' );

		const up = page.getByRole( 'button', { name: 'Move input 2 up' } );
		await up.focus();
		await page.keyboard.press( 'Enter' );
		await expect( page.locator( '#perfqty-f-inputs-0-key' ) ).toHaveValue( 'wall_length' );
		await expect( page.locator( '#perfqty-f-inputs-1-key' ) ).toHaveValue( 'length' );
		await expect( page.getByRole( 'button', { name: 'Move input 1 up' } ) ).toBeFocused();
	} );

	test( 'shows what to fix first and saves nothing', async ( { page } ) => {
		await page.goto( NEW_CALCULATOR );
		await fillInput( page, 0, INPUTS[ 0 ] );
		await page.locator( '#perfqty-f-lines-0-formula' ).fill( 'length *' );
		await page.locator( '[data-perfqty-test-panel]' ).getByRole( 'button', { name: 'Test' } ).click();
		await expect( page.locator( '[data-perfqty-test-panel]' ) ).toContainText( 'Fix these first:' );
		await expect( page.locator( '[data-perfqty-test-panel] li' ).first() ).toBeVisible();
		await expect( page.locator( '#perfqty-shortcode' ) ).toHaveCount( 0 );
	} );

	for ( const width of [ 1280, 390 ] ) {
		test( `fits the Wall edit screen into ${ width } px`, async ( { page } ) => {
			execFileSync( 'wp', [ 'eval-file', path.join( __dirname, 'fixtures/seed-calculators.php' ) ], { stdio: 'inherit' } );
			const id = execFileSync( 'wp', [ 'post', 'list', '--post_type=perfqty_calc', '--post_status=any', '--name=wall', '--field=ID' ] ).toString().trim().split( '\n' )[ 0 ];
			await page.setViewportSize( { width, height: 800 } );
			await page.goto( `/wp-admin/post.php?post=${ id }&action=edit` );
			await expect( page.locator( '[data-perfqty-rows="lines"]' ) ).toBeVisible();

			const fields = page.locator( '[data-perfqty-rows] :is(input:not([type="hidden"]), textarea, select.wc-product-search, .select2-container)' );
			const boxes = await fields.evaluateAll( ( nodes ) =>
				nodes.map( ( n ) => {
					const r = n.getBoundingClientRect();
					return { id: n.id || n.className, left: r.left, right: r.right, visible: r.width > 0 };
				} )
			);
			for ( const box of boxes.filter( ( b ) => b.visible ) ) {
				expect( box.left, box.id ).toBeGreaterThanOrEqual( 0 );
				expect( box.right, box.id ).toBeLessThanOrEqual( width );
			}
			const scroll = await page.evaluate( () => [ document.documentElement.scrollWidth, document.documentElement.clientWidth ] );
			expect( scroll[ 0 ] ).toBeLessThanOrEqual( scroll[ 1 ] );

			if ( width === 1280 ) {
				const rows = await page.locator( '[data-perfqty-rows="inputs"] > tbody > tr' ).evaluateAll( ( trs ) =>
					trs.map( ( tr ) => {
						const own = Array.from( tr.querySelectorAll( 'input:not([type="hidden"]), textarea' ) ).filter( ( f ) => ! f.closest( '.perfqty-units, .perfqty-choice' ) );
						const tallest = Math.max( ...own.map( ( f ) => f.getBoundingClientRect().height ) );
						// The "Other units" table (F11) and the options table (F10) are blocks of their own, a row grows by them on purpose (#141).
						const panels = Array.from( tr.querySelectorAll( '.perfqty-units, .perfqty-choice' ) ).reduce( ( sum, el ) => {
							const box = el.getBoundingClientRect();
							return box.height > 0 ? sum + box.height + parseFloat( getComputedStyle( el ).marginTop ) : sum;
						}, 0 );
						return [ tr.getBoundingClientRect().height - panels, tallest ];
					} )
				);
				for ( const [ row, tallest ] of rows ) {
					expect( row ).toBeLessThanOrEqual( tallest + 24 );
				}
			}
			const last = page.locator( '[data-perfqty-rows="lines"] tbody tr' ).last();
			// The line's own product search is the first; the sample's (F12, #155) comes after it.
			await expect( last.getByRole( 'combobox', { name: 'Search for a product' } ).first() ).toBeVisible();
			await expect( last ).toContainText( 'Search for a product' );
		} );
	}
} );
