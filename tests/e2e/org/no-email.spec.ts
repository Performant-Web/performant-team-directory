import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { mailCalls, mailLogger, runDueCron, testsCli, wpCli } from '../utils/debug-log';
import { mainFlow, setPluginStatus } from '../utils/main-flow';

// Org pain suite, no-email (QUALITY §3, SPEC §3 P3): SPEC names no wp_mail() call, so the allowed list is
// empty. Activating the plugin, the main flow (log in, edit a page, open our screen), a save on the
// Settings screen and the due cron events make no wp_mail() call. The test-only mu-plugin
// tests/e2e/fixtures/mail-logger.php short-circuits every wp_mail() on pre_wp_mail, so nothing is sent,
// and notes each call with its call stack. None of these flows makes core send mail either, so the
// whole log must stay empty: a mail core sends because of us is caught too.
const OURS = 'plugins/performant-team-directory/';
const SETTINGS = '/wp-admin/edit.php?post_type=perfteam_member&page=perfteam-settings';

/**
 * The logger must be loaded, or an empty log proves nothing: one wp_mail() from WP-CLI has to be
 * recorded, and only that call. Its log is then cleared for the flows.
 */
function probeLogger(): void {
	wpCli( `eval 'wp_mail( "probe@example.com", "perfteam logger probe", "probe" );'` );
	const calls = mailCalls();
	expect( calls.map( ( call ) => [ call.subject, call.recipients ] ), 'the logger records the probe call' ).toEqual( [ [ 'perfteam logger probe', 1 ] ] );
}

test.describe( 'Org pain suite: no email', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => mailLogger( 'on' ) );

	test.afterAll( async ( { requestUtils } ) => {
		mailLogger( 'off' );
		expect( testsCli( 'test -e wp-content/mu-plugins/perfteam-mail.php && echo yes || echo no' ).trim(), 'logger removed' ).toBe( 'no' );
		await setPluginStatus( requestUtils, 'active' );
		await requestUtils.deleteAllPages();
	} );

	test( 'activation, the main flow, a settings save and cron send no email', async ( { browser, page, admin, editor, requestUtils } ) => {
		probeLogger();
		await setPluginStatus( requestUtils, 'inactive' );
		mailCalls();

		await setPluginStatus( requestUtils, 'active' );
		await mainFlow( { browser, page, admin, editor, requestUtils } );

		await page.goto( SETTINGS );
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( page.locator( '.notice-success' ) ).toContainText( 'Settings saved.' );

		runDueCron();

		const calls = mailCalls();
		console.table( calls.map( ( call ) => ( { subject: call.subject, recipients: call.recipients } ) ) );
		const ours = calls.filter( ( call ) => call.callers.some( ( file ) => file.startsWith( OURS ) ) );
		expect( ours, 'wp_mail() calls made from our files' ).toEqual( [] );
		expect( calls, 'wp_mail() calls during flows where core sends none either' ).toEqual( [] );
	} );
} );
