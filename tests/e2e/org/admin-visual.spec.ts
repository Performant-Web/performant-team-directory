import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from '../utils/debug-log';
import { openDetails } from '../utils/member-screen';
import { setPluginStatus } from '../utils/main-flow';

// Visual regression (QUALITY §2, STANDARDS §7.5): the member list, the member edit screen's Details box
// and Team Members → Settings, left-to-right and right-to-left. Baselines are made in the dev image
// (chrome-linux) by the visual-baselines workflow (label `update-baselines` on the PR), never by hand.
//
// Right-to-left without a language pack: tests/e2e/fixtures/rtl.php, copied into mu-plugins, turns the
// locale rtl while the option perfteam_e2e_rtl is 1. The list is empty (no members), so no date or
// count moves a pixel.
const MU_PLUGIN = 'wp-content/mu-plugins/perfteam-e2e-rtl.php';
const SHOT = { maxDiffPixelRatio: 0.01, threshold: 0.05, animations: 'disabled' } as const;

function option( name: string ): string {
	return testsCli( `wp option get ${ name } 2>/dev/null || true` ).trim();
}

function rtl( on: boolean ): void {
	testsCli( on ? 'wp option update perfteam_e2e_rtl 1 --autoload=no >/dev/null' : 'wp option delete perfteam_e2e_rtl >/dev/null 2>&1 || true' );
}

/** Quiet the page: no focus ring, no open admin-bar menu, fonts loaded, other plugins' notices hidden. */
async function steady( page: Page ): Promise< void > {
	await page.addStyleTag( { content: '#wpbody-content .notice, #wpbody-content .updated { display: none !important; }' } );
	await page.mouse.move( ( page.viewportSize()?.width ?? 1280 ) / 2, 4 );
	await page.evaluate( () => ( document.activeElement as HTMLElement | null )?.blur() );
	await page.evaluate( () => document.fonts.ready );
}

/**
 * The editor remembers its layout as user preferences (fullscreen mode, the settings sidebar), and other specs
 * change them: block-editor.spec.ts opens the sidebar, and the e2e utilities turn fullscreen mode off.
 * The Details box is as wide as the editor, so set the layout a new user gets (fullscreen, sidebar open),
 * which is the one the baselines show. The shot then does not depend on which spec ran first.
 */
async function newUserLayout( page: Page ): Promise< void > {
	await page.evaluate( () => {
		const { dispatch } = ( window as any ).wp.data;
		dispatch( 'core/preferences' ).set( 'core/edit-post', 'fullscreenMode', true );
		dispatch( 'core/interface' ).enableComplementaryArea( 'core', 'edit-post/document' );
	} );
	await expect( page.locator( '.interface-interface-skeleton__sidebar' ) ).toBeVisible();
}

const SCREENS = [
	{ name: 'list', page: 'edit.php', query: 'post_type=perfteam_member', shoot: '#wpbody-content .wrap' },
	{ name: 'edit', page: 'post-new.php', query: 'post_type=perfteam_member', shoot: '#perfteam_details' },
	{ name: 'settings', page: 'edit.php', query: 'post_type=perfteam_member&page=perfteam-settings', shoot: '#wpbody-content .wrap' },
];

test.describe( 'Admin screens, visual', () => {
	test.beforeAll( () => {
		testsCli( `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-team-directory/tests/e2e/fixtures/rtl.php ${ MU_PLUGIN }` );
	} );

	test.beforeEach( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
	} );

	test.afterEach( () => rtl( false ) );

	test.afterAll( () => {
		rtl( false );
		testsCli( `rm -f ${ MU_PLUGIN }` );
		// Nothing of the spec stays behind.
		expect( option( 'perfteam_e2e_rtl' ) ).toBe( '' );
		expect( testsCli( `test -e ${ MU_PLUGIN } && echo yes || echo no` ).trim() ).toBe( 'no' );
	} );

	for ( const screen of SCREENS ) {
		for ( const direction of [ 'ltr', 'rtl' ] as const ) {
			test( `${ screen.name }, ${ direction }`, async ( { admin, page } ) => {
				rtl( direction === 'rtl' );
				await admin.visitAdminPage( screen.page, screen.query );
				if ( screen.name === 'edit' ) {
					await openDetails( page ); // the block editor keeps the meta boxes collapsed
					await newUserLayout( page );
				}
				const html = expect( page.locator( 'html' ) );
				await ( direction === 'rtl' ? html.toHaveAttribute( 'dir', 'rtl' ) : html.not.toHaveAttribute( 'dir', 'rtl' ) );
				await steady( page );
				await expect( page.locator( screen.shoot ).first() ).toHaveScreenshot( `${ screen.name }-${ direction }.png`, SHOT );
			} );
		}
	}
} );
