import { execFileSync } from 'node:child_process';

// wp-content/debug.log of the site under test, read and cleared through wp-env's tests-cli
// container, or directly when the tests run inside the site's own container (bin/check sets
// PERFQTY_WP_ROOT to the WordPress folder).
const PLUGIN_PATH = 'plugins/performant-quantity-calculator-for-woocommerce/';

export function testsCli( script: string ): string {
	const options = { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'ignore' ] } as const;
	const root = process.env.PERFQTY_WP_ROOT;
	if ( root ) {
		return execFileSync( 'sh', [ '-c', script ], { ...options, cwd: root } );
	}
	return execFileSync( 'npx', [ 'wp-env', 'run', 'tests-cli', 'sh', '-c', script ], options );
}

export function clearDebugLog(): void {
	testsCli( ': > wp-content/debug.log' );
}

/** Test-only switch: a deliberate PHP notice from our plugin's folder (tests/e2e/fixtures/deliberate-notice.php). */
export function deliberateNotice( on: boolean ): void {
	testsCli(
		on
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-quantity-calculator-for-woocommerce/tests/e2e/fixtures/deliberate-notice-loader.php wp-content/mu-plugins/perfqty-deliberate-notice.php'
			: 'rm -f wp-content/mu-plugins/perfqty-deliberate-notice.php'
	);
}

export function readDebugLog(): string {
	return testsCli( 'cat wp-content/debug.log 2>/dev/null || true' );
}

/**
 * Lines that are ours: anything mentioning our plugin's files, and any fatal error.
 * Core and other plugins may log deprecations on trunk or new PHP versions; those aren't ours to fix.
 */
export function ourLogLines( log: string ): string[] {
	return log
		.split( '\n' )
		.filter( ( line ) => line.includes( PLUGIN_PATH ) || /PHP Fatal error/.test( line ) );
}

/**
 * Test-only performance harness (tests/e2e/fixtures/perf-mu-plugin.php, QUALITY §5): `on` copies it into
 * the tests site's mu-plugins with an empty log, `off` removes it and its log.
 */
export function perfHarness( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-quantity-calculator-for-woocommerce/tests/e2e/fixtures/perf-mu-plugin.php wp-content/mu-plugins/perfqty-perf.php && rm -f wp-content/perfqty-perf.json'
			: 'rm -f wp-content/mu-plugins/perfqty-perf.php wp-content/perfqty-perf.json'
	);
}

/** The harness's samples so far, keyed by request URI, then emptied. */
export function perfSamples(): Record< string, { queries: number; query_ms: number; memory: number; total_ms: number }[] > {
	const json = testsCli( 'cat wp-content/perfqty-perf.json 2>/dev/null || true; rm -f wp-content/perfqty-perf.json' );
	return json.trim() ? JSON.parse( json ) : {};
}

/**
 * Test-only outbound request logger (tests/e2e/fixtures/outbound-logger.php, QUALITY §3): `on` copies it
 * into the tests site's mu-plugins with an empty log, `off` removes it and its log.
 */
export function outboundLogger( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-quantity-calculator-for-woocommerce/tests/e2e/fixtures/outbound-logger.php wp-content/mu-plugins/perfqty-outbound.php && rm -f wp-content/perfqty-outbound.jsonl'
			: 'rm -f wp-content/mu-plugins/perfqty-outbound.php wp-content/perfqty-outbound.jsonl'
	);
}

export type OutboundRequest = { url: string; loopback: boolean; callers: string[] };

/** The requests the logger has seen so far, then emptied. */
export function outboundRequests(): OutboundRequest[] {
	const lines = testsCli( 'cat wp-content/perfqty-outbound.jsonl 2>/dev/null || true; rm -f wp-content/perfqty-outbound.jsonl' );
	return lines.split( '\n' ).filter( ( line ) => line.trim() ).map( ( line ) => JSON.parse( line ) as OutboundRequest );
}

/** Run every cron event that is due, as WP-Cron would. */
export function runDueCron(): void {
	testsCli( 'wp cron event run --due-now' );
}

/** Each autoloaded option's size in bytes (name and value), keyed by name. */
export function autoloadedOptions(): Record< string, number > {
	return JSON.parse(
		testsCli( `wp eval '$sizes = array(); foreach ( wp_load_alloptions() as $name => $value ) { $sizes[ $name ] = strlen( $name ) + strlen( (string) $value ); } echo wp_json_encode( $sizes );'` )
	);
}

/** Delete our options (perfqty_*), so the next activation starts as a first one. */
export function forgetOurOptions(): void {
	testsCli( `wp option list --search='perfqty_*' --field=option_name | xargs -r -n1 wp option delete` );
}

/**
 * WP-CLI on the site under test, for a command the spec builds from its own constants (never from
 * test input). A failing command returns what it printed to stdout, so the spec can decide.
 */
export function wpCli( command: string ): string {
	return testsCli( `wp ${ command } || true` );
}

/**
 * Test-only security probe (tests/e2e/fixtures/security-probe.php, #42): `on` copies it into the tests
 * site's mu-plugins, `off` removes it.
 */
export function securityProbe( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-quantity-calculator-for-woocommerce/tests/e2e/fixtures/security-probe.php wp-content/mu-plugins/perfqty-security-probe.php'
			: 'rm -f wp-content/mu-plugins/perfqty-security-probe.php'
	);
}

/** Test-only page cache (tests/e2e/fixtures/page-cache.php, SPEC §12): `on` copies it into mu-plugins with an empty store, `off` removes it. */
export function pageCache( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-quantity-calculator-for-woocommerce/tests/e2e/fixtures/page-cache.php wp-content/mu-plugins/perfqty-page-cache.php && wp option delete perfqty_e2e_page_cache'
			: 'rm -f wp-content/mu-plugins/perfqty-page-cache.php; wp option delete perfqty_e2e_page_cache'
	);
}

/**
 * The site's language (WPLANG), for textdomain.spec.ts. `de_DE` also copies the test-only translation
 * (tests/e2e/fixtures/performant-quantity-calculator-for-woocommerce-de_DE.l10n.php) into
 * wp-content/languages/plugins/; `en_US` removes it and empties WPLANG. WPLANG is written straight to the
 * options table: `wp option update` refuses a locale without core's own translation installed, and the
 * test needs only ours.
 */
export function siteLanguage( locale: 'de_DE' | 'en_US' ): void {
	const file = 'performant-quantity-calculator-for-woocommerce-de_DE.l10n.php';
	const wplang = ( value: string ) =>
		`wp eval 'global $wpdb; $wpdb->replace( $wpdb->options, array( "option_name" => "WPLANG", "option_value" => "${ value }", "autoload" => "on" ) ); wp_cache_delete( "alloptions", "options" );'`;
	testsCli(
		locale === 'de_DE'
			? `mkdir -p wp-content/languages/plugins && cp wp-content/${ PLUGIN_PATH }tests/e2e/fixtures/${ file } wp-content/languages/plugins/${ file } && ${ wplang( 'de_DE' ) }`
			: `rm -f wp-content/languages/plugins/${ file }; ${ wplang( '' ) }`
	);
}

/**
 * Test-only mail logger (tests/e2e/fixtures/mail-logger.php, QUALITY §3): `on` copies it into the tests
 * site's mu-plugins with an empty log, `off` removes it and its log.
 */
export function mailLogger( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? `mkdir -p wp-content/mu-plugins && cp wp-content/${ PLUGIN_PATH }tests/e2e/fixtures/mail-logger.php wp-content/mu-plugins/perfqty-mail-logger.php && rm -f wp-content/perfqty-mail.jsonl`
			: 'rm -f wp-content/mu-plugins/perfqty-mail-logger.php wp-content/perfqty-mail.jsonl'
	);
}

export type MailCall = { subject: string; recipients: number; callers: string[] };

/** The wp_mail() calls the logger has caught so far, then emptied. */
export function mailCalls(): MailCall[] {
	const lines = testsCli( 'cat wp-content/perfqty-mail.jsonl 2>/dev/null || true; rm -f wp-content/perfqty-mail.jsonl' );
	return lines.split( '\n' ).filter( ( line ) => line.trim() ).map( ( line ) => JSON.parse( line ) as MailCall );
}
