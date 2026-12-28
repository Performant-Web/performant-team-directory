import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, readDebugLog, siteLanguage, testsCli, wpCli } from '../utils/debug-log';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, textdomain (QUALITY §3): in German, the admin, our Settings screen and the front end
// log no "translation loading … triggered too early" notice for our domain: we translate nothing
// before `init`. WordPress loads a domain just in time only when a translation file exists, so the
// spec brings a test-only one (tests/e2e/fixtures/performant-team-directory-de_DE.l10n.php); our
// Settings heading in German shows it was used. Untranslatable strings are PHPCS's i18n sniffs' job.
const SETTINGS = '/wp-admin/edit.php?post_type=perfteam_member&page=perfteam-settings';
const DOMAIN = 'performant-team-directory';

test.describe( 'Org pain suite: text domain', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		siteLanguage( 'de_DE' );
	} );

	test.afterAll( () => {
		siteLanguage( 'en_US' );
		// Nothing of the spec stays behind: the test translation files and the German site language.
		expect( testsCli( 'test -e wp-content/languages/de_DE.l10n.php && echo yes || echo no' ).trim(), 'core German file removed' ).toBe( 'no' );
		expect( wpCli( 'option get WPLANG' ).trim(), 'site language restored' ).toBe( '' );
	} );

	test( 'no early text-domain loading of ours in a non-English locale', async ( { browser, page } ) => {
		clearDebugLog();

		await page.goto( '/wp-admin/index.php' );
		await page.goto( SETTINGS );
		await expect( page.getByRole( 'heading', { level: 1, name: 'Einstellungen' } ), 'our strings are translated' ).toBeVisible();

		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		await ( await visitor.newPage() ).goto( '/' );
		await visitor.close();

		const early = readDebugLog()
			.split( '\n' )
			.filter( ( line ) => line.includes( '_load_textdomain_just_in_time' ) && line.includes( `<code>${ DOMAIN }</code>` ) );
		expect( early, 'translations of ours loaded before init' ).toEqual( [] );
	} );
} );
