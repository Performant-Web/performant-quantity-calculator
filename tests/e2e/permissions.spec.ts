import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { test, expect, request as pwRequest, type APIRequestContext, type Browser } from '@playwright/test';
import { submitLoginForm } from './utils/login';

// SPEC §12 F6: who may reach the screen, the editor and each route. Logged out: 401 or the login page;
// a subscriber: 403; an author who can edit posts may list calculators but not preview; /calculate and /cart are open to shoppers.

const SLUG = 'performant-quantity-calculator-for-woocommerce';
const wp = ( ...args: string[] ) => execFileSync( 'wp', args ).toString().trim();
const HOME = 'http://localhost:8888';
const API = '/wp-json/performant-quantity/v1';
const SCREEN = '/wp-admin/admin.php?page=perfqty-calculators';
const EDIT = '/wp-admin/post-new.php?post_type=perfqty_calc';
const PASSWORD = 'perfqty-pass';

type Session = { api: APIRequestContext; nonce: string; page: import( '@playwright/test' ).Page; close: () => Promise< void > };

async function signIn( browser: Browser, login: string ): Promise< Session > {
	const context = await browser.newContext( { baseURL: HOME, storageState: { cookies: [], origins: [] } } );
	const page = await context.newPage();
	await submitLoginForm( page, login, PASSWORD );
	const nonce = ( await ( await context.request.get( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text() ).trim();
	return { api: context.request, nonce, page, close: () => context.close() };
}

test.describe( 'Permissions (F6)', () => {
	let calculator = 0;
	let version = '';

	test.beforeAll( () => {
		wp( 'plugin', 'activate', SLUG );
		wp( 'eval-file', path.join( __dirname, 'fixtures/seed-calculators.php' ) );
		calculator = Number( wp( 'post', 'list', '--post_type=perfqty_calc', '--post_status=publish', '--title=Wall', '--field=ID' ).split( '\n' )[ 0 ] );
		version = wp( 'post', 'meta', 'get', String( calculator ), '_perfqty_version' );
		// A run that died before afterAll leaves the users behind, and user create would then fail; clear them first.
		for ( const role of [ 'subscriber', 'author' ] ) {
			try {
				wp( 'user', 'delete', `perfqty-${ role }`, '--yes' );
			} catch {
				// Not there: the normal case.
			}
		}
		for ( const role of [ 'subscriber', 'author' ] ) {
			wp( 'user', 'create', `perfqty-${ role }`, `perfqty-${ role }@example.com`, `--role=${ role }`, `--user_pass=${ PASSWORD }` );
		}
	} );

	test.afterAll( () => {
		for ( const role of [ 'subscriber', 'author' ] ) {
			wp( 'user', 'delete', `perfqty-${ role }`, '--yes' );
		}
	} );

	const calc = () => ( { data: { calculator, version, inputs: { length: '40', height: '8', openings: '21', corners: '4' } } } );
	const preview = () => ( { data: { calculator, definition: {}, inputs: {} } } );

	test( 'logged out: the routes answer 401 and the screens send to the login page', async ( { browser } ) => {
		const context = await pwRequest.newContext( { baseURL: HOME, storageState: { cookies: [], origins: [] } } );
		expect( ( await context.get( `${ API }/calculators` ) ).status() ).toBe( 401 );
		expect( ( await context.post( `${ API }/preview`, preview() ) ).status() ).toBe( 401 );
		expect( ( await context.post( `${ API }/calculate`, calc() ) ).status() ).toBe( 200 );
		expect( ( await context.post( `${ API }/cart`, calc() ) ).status() ).toBe( 200 );
		await context.dispose();

		const page = await ( await browser.newContext( { storageState: { cookies: [], origins: [] } } ) ).newPage();
		for ( const url of [ SCREEN, EDIT ] ) {
			await page.goto( url );
			expect( page.url(), url ).toContain( 'wp-login.php' );
		}
	} );

	test( 'a subscriber: 403 on the screens and on every route except calculate and cart', async ( { browser } ) => {
		const s = await signIn( browser, 'perfqty-subscriber' );
		const headers = { 'X-WP-Nonce': s.nonce };
		for ( const url of [ SCREEN, EDIT ] ) {
			expect( ( await s.page.goto( url ) )?.status(), url ).toBe( 403 );
		}
		expect( ( await s.api.get( `${ API }/calculators`, { headers } ) ).status() ).toBe( 403 );
		expect( ( await s.api.post( `${ API }/preview`, { headers, ...preview() } ) ).status() ).toBe( 403 );
		expect( ( await s.api.post( `${ API }/calculate`, { headers, ...calc() } ) ).status() ).toBe( 200 );
		expect( ( await s.api.post( `${ API }/cart`, { headers, ...calc() } ) ).status() ).toBe( 200 );
		const before = wp( 'post', 'list', '--post_type=perfqty_calc', '--post_status=any', '--format=count' );
		const nonce = wp( 'eval', `echo wp_create_nonce( 'perfqty_copy_${ calculator }' );` ); // A forged link: even a valid nonce is not enough without the capability.
		expect( ( await s.page.goto( `${ SCREEN }&perfqty_action=copy&id=${ calculator }&_wpnonce=${ nonce }` ) )?.status(), 'copy' ).toBe( 403 );
		expect( wp( 'post', 'list', '--post_type=perfqty_calc', '--post_status=any', '--format=count' ) ).toBe( before );
		await s.close();
	} );

	test( 'an author may list calculators but not preview', async ( { browser } ) => {
		const s = await signIn( browser, 'perfqty-author' );
		const headers = { 'X-WP-Nonce': s.nonce };
		expect( ( await s.api.get( `${ API }/calculators`, { headers } ) ).status() ).toBe( 200 );
		expect( ( await s.api.post( `${ API }/preview`, { headers, ...preview() } ) ).status() ).toBe( 403 );
		expect( ( await s.page.goto( SCREEN ) )?.status(), 'screen' ).toBe( 403 );
		await s.close();
	} );
} );
