import type { Browser, BrowserContext } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { securityProbe, wpCli } from '../utils/debug-log';
import { setPluginStatus } from '../utils/main-flow';
import { submitLoginForm } from '../utils/login';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
//
// SPEC §9 gives the plugin no REST route, no admin-ajax action and no admin-post action, so these
// lists stay empty. An entry here is a new entry point and needs its own refusals.
const REST: string[] = [];
const AJAX: string[] = [];
const ADMIN_POST: string[] = [];

// The two forms of ours that take a POST. Each has its own describe below, with the same refusals:
// anonymous, a subscriber with a valid nonce, and the administrator with a missing or wrong nonce.
const FORMS = {
	details: 'Details box (src/Admin/DetailsBox.php, saved on save_post, posted to wp-admin/post.php)',
	settings: 'Settings form (src/Admin/Settings.php, posted to wp-admin/options.php)',
};

const ADMIN_LOGIN = process.env.WP_USERNAME ?? 'admin';
const ADMIN_PASSWORD = process.env.WP_PASSWORD ?? 'password';
const SUBSCRIBER = 'perfteam-e2e-subscriber';
const SUBSCRIBER_PASSWORD = 'perfteam-e2e-subscriber-pass';
const SETTINGS_OPTION = 'perfteam_delete_data';
const SETTINGS_ACTION = 'perfteam-options';
const DETAILS_ACTION = 'perfteam_details';
const DETAILS_FIELD = 'perfteam_details_nonce';
const ROLE_META = 'perfteam_role';
const BEFORE_ROLE = 'Before the probe';

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

/** A session for a user, logged in through wp-login.php; an anonymous one with no cookies. */
async function session( browser: Browser, login?: { user: string; password: string } ): Promise< BrowserContext > {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	if ( login ) {
		const page = await context.newPage();
		await submitLoginForm( page, login.user, login.password );
		await page.close();
	}
	return context;
}

/** The user's own valid nonce for an action, from the security probe (nonce_for). */
async function nonceFor( context: BrowserContext, action: string ): Promise< string > {
	const response = await context.request.get(
		`/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=${ encodeURIComponent( action ) }`
	);
	expect( response.status(), 'the security probe answers for this user' ).toBe( 200 );
	const { nonce } = ( await response.json() ) as Probe;
	expect( nonce, `a nonce for ${ action }` ).not.toBe( '' );
	return nonce;
}

/** A member with a known role, created through WP-CLI (the spec's own constants only). */
function createMember(): number {
	const id = Number( wpCli( 'post create --post_type=perfteam_member --post_status=publish --post_title="Security probe member" --porcelain' ).trim() );
	expect( id, 'the probe member is created' ).toBeGreaterThan( 0 );
	wpCli( `post meta update ${ id } ${ ROLE_META } "${ BEFORE_ROLE }"` );
	return id;
}

function roleOf( id: number ): string {
	return wpCli( `post meta get ${ id } ${ ROLE_META }` ).trim();
}

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
	} );

	test.afterAll( () => securityProbe( 'off' ) );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );
} );

test.describe( 'Org pain suite: our forms', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
		wpCli( `user delete ${ SUBSCRIBER } --yes` );
		wpCli( `user create ${ SUBSCRIBER } subscriber@example.test --role=subscriber --user_pass=${ SUBSCRIBER_PASSWORD }` );
	} );

	test.afterAll( () => {
		wpCli( `user delete ${ SUBSCRIBER } --yes` );
		wpCli( `option delete ${ SETTINGS_OPTION }` );
		securityProbe( 'off' );
	} );

	test.describe( FORMS.settings, () => {
		const body = ( nonce?: string ): Record< string, string > => {
			const form: Record< string, string > = { option_page: 'perfteam', action: 'update', [ SETTINGS_OPTION ]: '1' };
			if ( nonce !== undefined ) {
				form._wpnonce = nonce;
			}
			return form;
		};

		test.beforeEach( () => {
			wpCli( `option update ${ SETTINGS_OPTION } 0` );
		} );

		test( 'refuse an anonymous user: not saved, sent to log in', async ( { browser } ) => {
			const anonymous = await session( browser );
			const response = await anonymous.request.post( '/wp-admin/options.php', { form: body(), maxRedirects: 0 } );
			expect( response.status(), 'anonymous is redirected' ).toBeGreaterThanOrEqual( 300 );
			expect( response.headers().location ?? '', 'to the login screen' ).toMatch( /wp-login\.php/ );
			expect( wpCli( `option get ${ SETTINGS_OPTION }` ).trim(), 'not saved' ).toBe( '0' );
			await anonymous.close();
		} );

		test( 'refuse a subscriber with their own valid nonce: 403, not saved', async ( { browser } ) => {
			const subscriber = await session( browser, { user: SUBSCRIBER, password: SUBSCRIBER_PASSWORD } );
			const nonce = await nonceFor( subscriber, SETTINGS_ACTION );
			const response = await subscriber.request.post( '/wp-admin/options.php', { form: body( nonce ), maxRedirects: 0 } );
			expect( response.status(), 'refused' ).toBe( 403 );
			expect( wpCli( `option get ${ SETTINGS_OPTION }` ).trim(), 'not saved' ).toBe( '0' );
			await subscriber.close();
		} );

		test( 'refuse the administrator with no nonce: 403 (expired), not saved', async ( { browser } ) => {
			const admin = await session( browser, { user: ADMIN_LOGIN, password: ADMIN_PASSWORD } );
			const response = await admin.request.post( '/wp-admin/options.php', { form: body(), maxRedirects: 0 } );
			expect( response.status(), 'refused' ).toBe( 403 );
			expect( await response.text(), 'core\'s nonce message' ).toMatch( /link you followed has expired/ );
			expect( wpCli( `option get ${ SETTINGS_OPTION }` ).trim(), 'not saved' ).toBe( '0' );
			await admin.close();
		} );

		test( 'refuse the administrator with a wrong nonce: 403 (expired), not saved', async ( { browser } ) => {
			const admin = await session( browser, { user: ADMIN_LOGIN, password: ADMIN_PASSWORD } );
			const response = await admin.request.post( '/wp-admin/options.php', { form: body( '0123456789' ), maxRedirects: 0 } );
			expect( response.status(), 'refused' ).toBe( 403 );
			expect( await response.text(), 'core\'s nonce message' ).toMatch( /link you followed has expired/ );
			expect( wpCli( `option get ${ SETTINGS_OPTION }` ).trim(), 'not saved' ).toBe( '0' );
			await admin.close();
		} );
	} );

	test.describe( FORMS.details, () => {
		// The edit screen posts core's own nonce (update-post_<id>) as well as ours, so a refusal is
		// DetailsBox's and not core's. Core may still save the post; the check is the member's meta.
		const body = ( id: number, coreNonce: string | undefined, boxNonce?: string ): Record< string, string > => {
			const form: Record< string, string > = {
				action: 'editpost',
				post_ID: String( id ),
				post_type: 'perfteam_member',
				'perfteam[role]': 'Injected role',
				'perfteam[email]': 'probe@example.test',
			};
			if ( coreNonce !== undefined ) {
				form._wpnonce = coreNonce;
			}
			if ( boxNonce !== undefined ) {
				form[ DETAILS_FIELD ] = boxNonce;
			}
			return form;
		};

		test( 'refuse an anonymous user: not saved, sent to log in', async ( { browser } ) => {
			const id = createMember();
			try {
				const anonymous = await session( browser );
				const response = await anonymous.request.post( '/wp-admin/post.php', { form: body( id, undefined ), maxRedirects: 0 } );
				expect( response.status(), 'anonymous is redirected' ).toBeGreaterThanOrEqual( 300 );
				expect( response.headers().location ?? '', 'to the login screen' ).toMatch( /wp-login\.php/ );
				expect( roleOf( id ), 'not saved' ).toBe( BEFORE_ROLE );
				await anonymous.close();
			} finally {
				wpCli( `post delete ${ id } --force` );
			}
		} );

		test( 'refuse a subscriber with their own valid nonce: not saved', async ( { browser } ) => {
			const id = createMember();
			try {
				const subscriber = await session( browser, { user: SUBSCRIBER, password: SUBSCRIBER_PASSWORD } );
				const coreNonce = await nonceFor( subscriber, `update-post_${ id }` );
				const boxNonce = await nonceFor( subscriber, DETAILS_ACTION );
				await subscriber.request.post( '/wp-admin/post.php', { form: body( id, coreNonce, boxNonce ), maxRedirects: 0 } );
				expect( roleOf( id ), 'not saved' ).toBe( BEFORE_ROLE );
				await subscriber.close();
			} finally {
				wpCli( `post delete ${ id } --force` );
			}
		} );

		test( 'refuse the administrator with no box nonce: not saved', async ( { browser } ) => {
			const id = createMember();
			try {
				const admin = await session( browser, { user: ADMIN_LOGIN, password: ADMIN_PASSWORD } );
				const coreNonce = await nonceFor( admin, `update-post_${ id }` );
				await admin.request.post( '/wp-admin/post.php', { form: body( id, coreNonce ), maxRedirects: 0 } );
				expect( roleOf( id ), 'not saved' ).toBe( BEFORE_ROLE );
				await admin.close();
			} finally {
				wpCli( `post delete ${ id } --force` );
			}
		} );

		test( 'refuse the administrator with a wrong box nonce: not saved', async ( { browser } ) => {
			const id = createMember();
			try {
				const admin = await session( browser, { user: ADMIN_LOGIN, password: ADMIN_PASSWORD } );
				const coreNonce = await nonceFor( admin, `update-post_${ id }` );
				await admin.request.post( '/wp-admin/post.php', { form: body( id, coreNonce, '0123456789' ), maxRedirects: 0 } );
				expect( roleOf( id ), 'not saved' ).toBe( BEFORE_ROLE );
				await admin.close();
			} finally {
				wpCli( `post delete ${ id } --force` );
			}
		} );
	} );
} );
