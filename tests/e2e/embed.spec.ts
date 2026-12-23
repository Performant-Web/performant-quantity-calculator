import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

const SLUG = 'performant-quantity-calculator-for-woocommerce';

test.describe( 'The embed', () => {
	test.beforeAll( async () => {
		execFileSync( 'wp', [ 'eval-file', path.join( __dirname, 'fixtures/seed-calculators.php' ) ], { stdio: 'inherit' } );
	} );

	test.beforeEach( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'PUT', path: `/wp/v2/plugins/${ SLUG }/${ SLUG }`, data: { status: 'active' } } );
	} );

	for ( const [ title, label ] of [ [ 'Wall estimate with calculator', 'block' ], [ 'Wall estimate shortcode', 'shortcode' ] ] ) {
		test( `the ${ label } page shows the Wall form`, async ( { page, requestUtils } ) => {
			const pages = await requestUtils.rest( { path: '/wp/v2/pages', params: { search: title, per_page: 20 } } ) as { title: { rendered: string }; link: string }[];
			const found = pages.find( ( p ) => p.title.rendered === title );
			await page.goto( found!.link );
			await expect( page.getByLabel( 'Wall length' ) ).toBeVisible();
			await expect( page.getByRole( 'button', { name: 'Calculate' } ) ).toBeVisible();
			await expect( page.getByRole( 'button', { name: 'Add to cart' } ) ).toBeDisabled();
		} );
	}

	test( 'at 400 px the form is one column with no horizontal scroll', async ( { page, requestUtils } ) => {
		const pages = await requestUtils.rest( { path: '/wp/v2/pages', params: { search: 'Wall estimate shortcode' } } ) as { link: string }[];
		await page.setViewportSize( { width: 400, height: 800 } );
		await page.goto( pages[ 0 ].link );
		const a = await page.getByLabel( 'Wall length' ).boundingBox();
		const b = await page.getByLabel( 'Wall height' ).boundingBox();
		expect( Math.abs( a!.x - b!.x ) ).toBeLessThan( 2 );
		expect( b!.y ).toBeGreaterThan( a!.y );
		const scrolls = await page.evaluate( () => document.documentElement.scrollWidth > document.documentElement.clientWidth );
		expect( scrolls ).toBe( false );
	} );

	test( 'the block editor lists the live calculators and shows the chosen name', async ( { page, admin, editor } ) => {
		await admin.createNewPost( { postType: 'page' } );
		await editor.insertBlock( { name: 'performant/quantity-calculator' } );
		const select = editor.canvas.getByRole( 'combobox', { name: 'Calculator' } );
		await expect( select ).toContainText( 'Wall' );
		await expect( select ).toContainText( 'States' );
		await select.selectOption( { label: 'Wall' } );
		await expect( editor.canvas.getByRole( 'paragraph' ).filter( { hasText: 'Wall' } ) ).toBeVisible();
	} );
} );
