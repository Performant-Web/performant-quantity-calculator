import { execFileSync } from 'node:child_process';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { APIRequestContext, Browser } from '@playwright/test';
import { securityProbe } from '../utils/debug-log';
import { submitLoginForm } from '../utils/login';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. The PR that adds an entry point
// (a REST route, an admin-ajax or admin-post action) lists it here and adds its refusals: anonymous, a
// subscriber with their own valid nonce, and the administrator with a missing or wrong one.
// tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's own nonce for an
// action (`nonce_for`).
//
// /calculate and /cart are public on purpose (SPEC §9, REST: a shopper needs no capability to see a list or to
// fill their own cart), so they are listed but have no refusal of that kind; what they refuse is in
// calculator.spec.ts and cart.spec.ts.
const PUBLIC_REST = [ '/performant-quantity/v1/calculate', '/performant-quantity/v1/cart' ];
const REST = [ '/performant-quantity/v1', ...PUBLIC_REST, '/performant-quantity/v1/calculators', '/performant-quantity/v1/preview' ];
const AJAX: string[] = [];
const ADMIN_POST = [ 'admin_post_perfqty_discard_draft' ];

const wp = ( ...args: string[] ) => execFileSync( 'wp', args ).toString().trim();
const REST_BASE = '/wp-json/performant-quantity/v1';
const PROBE = '/wp-admin/admin-ajax.php?action=e2e_security_probe';
const DRAFT = '{"keep":"me"}';

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

async function probe( request: APIRequestContext, nonceFor = '' ): Promise< Probe > {
	const response = await request.get( nonceFor ? `${ PROBE }&nonce_for=${ nonceFor }` : PROBE );
	expect( response.status(), 'the security probe answers' ).toBe( 200 );
	return ( await response.json() ) as Probe;
}

/** A page logged in as the subscriber, in a fresh context. */
async function subscriber( browser: Browser ) {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	const page = await context.newPage();
	await submitLoginForm( page, 'perfqty-sub', 'perfqty-pass' );
	return { context, request: page.request };
}

const refused = ( status: number ) => [ 401, 403 ].includes( status );

test.describe( 'Org pain suite: our entry points', () => {
	let calculator = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
		wp( 'user', 'create', 'perfqty-sub', 'perfqty-sub@example.com', '--role=subscriber', '--user_pass=perfqty-pass' );
		calculator = Number( wp( 'post', 'create', '--post_type=perfqty_calc', '--post_status=draft', '--post_title=Security', '--porcelain' ) );
		wp( 'post', 'meta', 'update', String( calculator ), '_perfqty_draft', DRAFT );
	} );

	test.afterAll( () => {
		securityProbe( 'off' );
		wp( 'post', 'delete', String( calculator ), '--force' );
		wp( 'user', 'delete', 'perfqty-sub', '--yes' );
	} );

	const draftKept = () => expect( wp( 'post', 'meta', 'get', String( calculator ), '_perfqty_draft' ), 'the draft is still there' ).toBe( DRAFT );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const found = await probe( page.request );
		expect( [ ...found.rest ].sort(), 'REST routes of ours (add them to this spec)' ).toEqual( [ ...REST ].sort() );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );

	test( 'the routes that need a capability refuse anonymous users', async ( { playwright } ) => {
		const anonymous = await playwright.request.newContext( { baseURL: 'http://localhost:8888', storageState: { cookies: [], origins: [] } } );
		const list = await anonymous.get( `${ REST_BASE }/calculators` );
		expect( refused( list.status() ), `GET /calculators answered ${ list.status() }` ).toBe( true );
		const preview = await anonymous.post( `${ REST_BASE }/preview`, { data: { definition: {}, inputs: {} } } );
		expect( refused( preview.status() ), `POST /preview answered ${ preview.status() }` ).toBe( true );
		await anonymous.dispose();
	} );

	test( 'the routes that need a capability refuse a subscriber with their own valid nonce', async ( { browser } ) => {
		const { context, request } = await subscriber( browser );
		const { nonce } = await probe( request, 'wp_rest' );
		expect( nonce, 'the subscriber has a nonce' ).not.toBe( '' );
		const headers = { 'X-WP-Nonce': nonce };
		const list = await request.get( `${ REST_BASE }/calculators`, { headers } );
		expect( list.status(), 'GET /calculators' ).toBe( 403 );
		const preview = await request.post( `${ REST_BASE }/preview`, { headers, data: { definition: {}, inputs: {} } } );
		expect( preview.status(), 'POST /preview' ).toBe( 403 );
		await context.close();
	} );

	test( 'the routes that need a capability refuse the administrator without a nonce', async ( { page } ) => {
		const list = await page.request.get( `${ REST_BASE }/calculators` );
		expect( refused( list.status() ), `GET /calculators with no nonce answered ${ list.status() }` ).toBe( true );
		const preview = await page.request.post( `${ REST_BASE }/preview`, { data: { definition: {}, inputs: {} } } );
		expect( refused( preview.status() ), `POST /preview with no nonce answered ${ preview.status() }` ).toBe( true );
	} );

	test( 'the routes that need a capability refuse the administrator with a wrong nonce', async ( { page } ) => {
		const headers = { 'X-WP-Nonce': 'wrong' };
		const list = await page.request.get( `${ REST_BASE }/calculators`, { headers } );
		expect( refused( list.status() ), `GET /calculators with a wrong nonce answered ${ list.status() }` ).toBe( true );
		const preview = await page.request.post( `${ REST_BASE }/preview`, { headers, data: { definition: {}, inputs: {} } } );
		expect( refused( preview.status() ), `POST /preview with a wrong nonce answered ${ preview.status() }` ).toBe( true );
	} );

	const discardUrl = ( nonce: string ) => `/wp-admin/admin-post.php?action=perfqty_discard_draft&post=${ calculator }${ nonce ? `&_wpnonce=${ nonce }` : '' }`;

	test( 'discard draft refuses anonymous users', async ( { playwright } ) => {
		const anonymous = await playwright.request.newContext( { baseURL: 'http://localhost:8888', storageState: { cookies: [], origins: [] } } );
		const first = await anonymous.get( discardUrl( '' ), { maxRedirects: 0 } );
		// admin-post.php answers 400 to a logged-out request when no admin_post_nopriv_ hook exists for the action.
		// Core answers this, so it cannot fail on its own; it guards against a nopriv hook being added.
		expect( first.status(), 'anonymous' ).toBe( 400 );
		await anonymous.dispose();
	} );

	test( 'discard draft refuses a subscriber with their own valid nonce', async ( { browser } ) => {
		const { context, request } = await subscriber( browser );
		const own = ( await probe( request, `perfqty_discard_${ calculator }` ) ).nonce;
		const sub = await request.get( discardUrl( own ), { maxRedirects: 0 } );
		expect( sub.status(), 'a subscriber with their own valid nonce' ).toBe( 403 );
		await context.close();
		draftKept();
	} );

	test( 'discard draft refuses the administrator without a nonce', async ( { page } ) => {
		const admin = await page.request.get( discardUrl( '' ), { maxRedirects: 0 } );
		expect( admin.status(), 'the administrator with no nonce' ).toBe( 403 );
		draftKept();
	} );

	test( 'discard draft refuses the administrator with a wrong nonce', async ( { page } ) => {
		const admin = await page.request.get( discardUrl( 'wrong' ), { maxRedirects: 0 } );
		expect( admin.status(), 'the administrator with a wrong nonce' ).toBe( 403 );
		draftKept();
	} );
} );
