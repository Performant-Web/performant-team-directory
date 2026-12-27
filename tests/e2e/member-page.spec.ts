import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser, BrowserContext } from '@playwright/test';
import { testsCli } from './utils/debug-log';

// A member's own page (SPEC §8 F11, §12 v0.2; §6.4 no Person data, §7 404s and no sitemap entries).
// The setting is switched on and off on the Settings screen, as an administrator; everything else
// is seen by a logged-out visitor.
const SETTING = 'Give each member a page of their own';
const BLOCK_ON = '<!-- wp:performant/team-directory {"linkToPage":true} /-->';
const ANA = { name: 'Ana Silva', slug: 'ana-silva', role: 'Account lead', bio: 'Runs the sales team.' };
const BEN = { name: 'Ben Ode', slug: 'ben-ode' };
const DRAFT = { name: 'Hidden Person', slug: 'hidden-person' };
const WIDE_PHONE = 320;

function visitorContext( browser: Browser ): Promise< BrowserContext > {
	return browser.newContext( {
		baseURL: process.env.WP_BASE_URL || 'http://localhost:8889',
		storageState: { cookies: [], origins: [] },
	} );
}

async function adminContext( browser: Browser ): Promise< BrowserContext > {
	return browser.newContext( {
		baseURL: process.env.WP_BASE_URL || 'http://localhost:8889',
		storageState: process.env.STORAGE_STATE_PATH,
	} );
}

test.describe( 'Member page, seen by a visitor', () => {
	let pageUrl = '';
	let pageId = 0;
	let anaId = 0;
	const memberIds: number[] = [];

	test.beforeAll( async ( { requestUtils, browser } ) => {
		const rest = ( args: { method?: string; path: string; data?: unknown; params?: Record< string, unknown > } ) =>
			requestUtils.rest( args as never );

		const old = await rest( { path: '/wp/v2/perfteam_member', params: { per_page: 100, status: 'any' } } );
		for ( const member of old ) {
			await rest( { method: 'DELETE', path: `/wp/v2/perfteam_member/${ member.id }`, params: { force: true } } );
		}
		const found = await rest( { path: '/wp/v2/perfteam_dept', params: { search: 'Sales', hide_empty: false } } );
		const sales = found.find( ( t: { name: string } ) => t.name === 'Sales' )
			?? await rest( { method: 'POST', path: '/wp/v2/perfteam_dept', data: { name: 'Sales' } } );

		for ( const member of [ ANA, BEN ] ) {
			const created = await rest( {
				method: 'POST',
				path: '/wp/v2/perfteam_member',
				data: { title: member.name, slug: member.slug, status: 'publish', excerpt: member.bio ?? '', perfteam_dept: [ sales.id ] },
			} );
			memberIds.push( created.id );
		}
		anaId = memberIds[ 0 ];
		memberIds.push( ( await rest( {
			method: 'POST',
			path: '/wp/v2/perfteam_member',
			data: { title: DRAFT.name, slug: DRAFT.slug, status: 'draft' },
		} ) ).id );

		// The role is a classic-form field, out of REST by design (Fields.php).
		const admin = await adminContext( browser );
		const screen = await admin.newPage();
		await screen.goto( `/wp-admin/post.php?post=${ anaId }&action=edit` );
		await screen.getByLabel( 'Role', { exact: true } ).fill( ANA.role );
		await screen.locator( '#publish' ).click();
		await expect( screen.locator( '#message.updated' ) ).toBeVisible();
		await admin.close();

		const page = await requestUtils.createPage( {
			title: 'Team with member pages',
			status: 'publish',
			content: BLOCK_ON,
		} );
		pageId = page.id;
		pageUrl = page.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		testsCli( 'wp option update perfteam_single_pages 0' );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } );
		for ( const id of memberIds ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/perfteam_member/${ id }`, params: { force: true } } );
		}
	} );

	test( 'the setting gives each member a page; off again, the page goes away', async ( { browser } ) => {
		const admin = await adminContext( browser );
		const settings = await admin.newPage();
		await settings.goto( '/wp-admin/edit.php?post_type=perfteam_member&page=perfteam-settings' );
		await settings.getByLabel( SETTING ).check();
		await settings.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( settings.getByText( 'Settings saved.' ) ).toBeVisible();
		await admin.close();

		const context = await visitorContext( browser );
		const page = await context.newPage();
		await page.setViewportSize( { width: 1280, height: 800 } );
		await page.goto( pageUrl );

		// The name is a link to the member's page; following it gives a 200 page with one h1.
		const link = page.getByRole( 'link', { name: ANA.name, exact: true } );
		await expect( link ).toBeVisible();
		const [ response ] = await Promise.all( [
			page.waitForResponse( ( r ) => r.request().isNavigationRequest() && r.url().endsWith( `/team/${ ANA.slug }/` ) ),
			link.click(),
		] );
		expect( response.status() ).toBe( 200 );
		await expect( page ).toHaveURL( new RegExp( `/team/${ ANA.slug }/$` ) );
		await expect( page.locator( 'h1' ) ).toHaveCount( 1 );
		await expect( page.getByText( ANA.role ) ).toBeVisible();
		await expect( page.getByText( ANA.bio ) ).toBeVisible();
		await expect( page.getByText( 'Sales', { exact: true } ) ).toBeVisible();

		// A draft has no page for a visitor, and its name is not in the 404 either.
		const draft = await context.request.get( `/team/${ DRAFT.slug }/` );
		expect( draft.status() ).toBe( 404 );
		expect( await draft.text() ).not.toContain( DRAFT.name );

		// No Person structured data of our own (SPEC §6.4).
		const html = await ( await context.request.get( `/team/${ ANA.slug }/` ) ).text();
		expect( html ).not.toMatch( /application\/ld\+json[\s\S]*?"Person"/ );

		// No member's page in the sitemaps.
		const index = await context.request.get( '/wp-sitemap.xml' );
		expect( index.status() ).toBe( 200 );
		const sitemaps = [ ...( await index.text() ).matchAll( /<loc>([^<]+)<\/loc>/g ) ].map( ( m ) => m[ 1 ] );
		for ( const sitemap of sitemaps ) {
			expect( await ( await context.request.get( sitemap ) ).text() ).not.toContain( '/team/' );
		}

		// Readable at 320 px: no sideways scroll on the member's page.
		await page.setViewportSize( { width: WIDE_PHONE, height: 800 } );
		await page.goto( `/team/${ ANA.slug }/` );
		const overflow = await page.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth );
		expect( overflow ).toBeLessThanOrEqual( 0 );

		// Switched off again: the page is gone and the names on the team page are plain text.
		const off = await adminContext( browser );
		const back = await off.newPage();
		await back.goto( '/wp-admin/edit.php?post_type=perfteam_member&page=perfteam-settings' );
		await back.getByLabel( SETTING ).uncheck();
		await back.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( back.getByText( 'Settings saved.' ) ).toBeVisible();
		await off.close();

		expect( ( await context.request.get( `/team/${ ANA.slug }/` ) ).status() ).toBe( 404 );
		await page.setViewportSize( { width: 1280, height: 800 } );
		await page.goto( pageUrl );
		await expect( page.getByText( ANA.name, { exact: true } ) ).toBeVisible();
		await expect( page.getByRole( 'link', { name: ANA.name, exact: true } ) ).toHaveCount( 0 );
		await context.close();
	} );
} );
