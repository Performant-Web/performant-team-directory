import { writeFileSync, mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { openMember, updateMember } from './utils/member-screen';
import type { Browser, BrowserContext } from '@playwright/test';

// The visitor's page (SPEC §12): P3, P4, P5, F1, F4, F6, F8, §6.1, §6.3 to §6.6, §6.8.
// A page holding the block, seen by a logged-out visitor with scripts on and off.
const NAMES = [ 'Sam Sales', 'Dana Design', 'Sue Support' ];
const HIDDEN = 'Hidden Person';
const EMAIL = 'ana@example.com';
const PHOTO = 'perfteamvisitorphoto.jpg';
const PLUGIN_SCRIPTS = '/wp-content/plugins/performant-team-directory/';

type Rest = ( args: { method?: string; path: string; data?: unknown; params?: Record< string, unknown > } ) => Promise< any >;

/** A logged-out visitor: no cookies, no admin storage state. */
function visitorContext( browser: Browser, javaScriptEnabled = true ): Promise< BrowserContext > {
	return browser.newContext( {
		baseURL: process.env.WP_BASE_URL || 'http://localhost:8889',
		storageState: { cookies: [], origins: [] },
		javaScriptEnabled,
	} );
}

/** A 4000 x 3000 JPEG made in the browser, so no binary is committed (SPEC F8). */
async function bigJpeg( browser: Browser, name = PHOTO ): Promise< string > {
	const page = await browser.newPage( { storageState: { cookies: [], origins: [] } } );
	const base64 = await page.evaluate( () => {
		const canvas = document.createElement( 'canvas' );
		canvas.width = 4000;
		canvas.height = 3000;
		const ctx = canvas.getContext( '2d' )!;
		ctx.fillStyle = '#3a6ea5';
		ctx.fillRect( 0, 0, 4000, 3000 );
		ctx.fillStyle = '#f2c14e';
		ctx.fillRect( 1000, 750, 2000, 1500 );
		return canvas.toDataURL( 'image/jpeg' ).split( ',' )[ 1 ];
	} );
	await page.close();
	const file = join( mkdtempSync( join( tmpdir(), 'perfteam-' ) ), name );
	writeFileSync( file, Buffer.from( base64, 'base64' ) );
	return file;
}

test.describe( 'Team page, seen by a visitor', () => {
	let pageUrl = '';
	let pageId = 0;

	test.beforeAll( async ( { requestUtils, browser } ) => {
		const rest: Rest = ( args ) => requestUtils.rest( args as never );
		const old = await rest( { path: '/wp/v2/perfteam_member', params: { per_page: 100, status: 'any' } } );
		for ( const member of old ) {
			await rest( { method: 'DELETE', path: `/wp/v2/perfteam_member/${ member.id }`, params: { force: true } } );
		}

		const term = async ( name: string ): Promise< number > => {
			const found = await rest( { path: '/wp/v2/perfteam_dept', params: { search: name, hide_empty: false } } );
			const hit = found.find( ( t: { name: string } ) => t.name === name );
			return ( hit ?? ( await rest( { method: 'POST', path: '/wp/v2/perfteam_dept', data: { name } } ) ) ).id;
		};
		const [ sales, design, support ] = [ await term( 'Sales' ), await term( 'Design' ), await term( 'Support' ) ];

		const photo = await requestUtils.uploadMedia( await bigJpeg( browser ) );
		const ana = await rest( {
			method: 'POST',
			path: '/wp/v2/perfteam_member',
			data: { title: NAMES[ 0 ], status: 'publish', perfteam_dept: [ sales ], featured_media: photo.id },
		} );
		await rest( { method: 'POST', path: '/wp/v2/perfteam_member', data: { title: NAMES[ 1 ], status: 'publish', perfteam_dept: [ design ] } } );
		await rest( { method: 'POST', path: '/wp/v2/perfteam_member', data: { title: NAMES[ 2 ], status: 'publish', perfteam_dept: [ support ] } } );
		await rest( { method: 'POST', path: '/wp/v2/perfteam_member', data: { title: HIDDEN, status: 'draft', perfteam_dept: [ sales ] } } );

		// The Details box is a classic form, out of reach of REST: fill it in once.
		const admin = await browser.newContext( { baseURL: process.env.WP_BASE_URL || 'http://localhost:8889', storageState: process.env.STORAGE_STATE_PATH } );
		const screen = await admin.newPage();
		await openMember( screen, ana.id );
		await screen.getByLabel( 'Email', { exact: true } ).fill( EMAIL );
		await screen.getByLabel( 'Show the email on the page' ).check();
		await updateMember( screen );
		await admin.close();

		const page = await requestUtils.createPage( {
			title: 'Visitor team page',
			status: 'publish',
			content: '<!-- wp:performant/team-directory {"showFilter":true} /-->',
		} );
		pageId = page.id;
		pageUrl = page.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } );
	} );

	test( 'shows published members only, no email in the HTML, no script, cookie, outside request or Person data', async ( { browser } ) => {
		const context = await visitorContext( browser );
		const page = await context.newPage();
		const requested: string[] = [];
		page.on( 'request', ( request ) => requested.push( request.url() ) );

		await page.goto( pageUrl );

		// P3, F1, §6.6
		for ( const name of NAMES ) {
			await expect( page.getByRole( 'heading', { name } ) ).toBeVisible();
		}
		await expect( page.getByText( HIDDEN ) ).toHaveCount( 0 );

		// Every image request must have finished before the request list is read: wait for the photo, not for network quiet (QUALITY §8.1).
		const photo = page.locator( 'img.perfteam__photo' ).first();
		await expect( photo ).toHaveJSProperty( 'complete', true );
		await expect.poll( () => photo.evaluate( ( img ) => ( img as HTMLImageElement ).naturalWidth ) ).toBeGreaterThan( 0 );

		// F8, P4: the 480 x 480 file of the big image, never the original.
		const photoRequests = requested.filter( ( url ) => url.includes( 'perfteamvisitorphoto' ) );
		expect( photoRequests.length, 'the photo was requested' ).toBeGreaterThan( 0 );
		for ( const url of photoRequests ) {
			const size = /-(\d+)x(\d+)\.jpe?g$/.exec( new URL( url ).pathname );
			expect( size, `${ url } carries a size suffix` ).not.toBeNull();
			expect( Number( size![ 1 ] ), `${ url } is at most 480 wide` ).toBeLessThanOrEqual( 480 );
			expect( Number( size![ 2 ] ), `${ url } is at most 480 high` ).toBeLessThanOrEqual( 480 );
		}

		// P5, §6.1: the link's text reads as the address, the HTML never holds it.
		await expect( page.locator( '.perfteam__email a' ) ).toHaveText( EMAIL );
		const html = await ( await context.request.get( pageUrl ) ).text();
		expect( html ).not.toContain( EMAIL );
		expect( html ).not.toContain( `mailto:${ EMAIL }` );

		// §6.3, §6.5
		const scripts = await page.locator( 'script[src]' ).evaluateAll( ( els ) => els.map( ( el ) => ( el as HTMLScriptElement ).src ) );
		expect( scripts.filter( ( src ) => src.includes( PLUGIN_SCRIPTS ) ) ).toEqual( [] );
		expect( requested.filter( ( url ) => url.includes( PLUGIN_SCRIPTS ) && /\.js(\?|$)/.test( url ) ) ).toEqual( [] );
		expect( await context.cookies() ).toEqual( [] );
		const site = new URL( pageUrl ).host;
		const outside = requested.filter( ( url ) => /^https?:/.test( url ) && new URL( url ).host !== site );
		expect( outside ).toEqual( [] );

		// §6.4
		const ld = await page.locator( 'script[type="application/ld+json"]' ).allTextContents();
		expect( ld.filter( ( text ) => text.includes( '"Person"' ) ) ).toEqual( [] );

		await context.close();
	} );

	test( 'the filter works with scripts off', async ( { browser } ) => {
		const context = await visitorContext( browser, false );
		const page = await context.newPage();
		await page.goto( pageUrl );

		const nav = page.getByRole( 'navigation', { name: 'Filter by department' } );
		await nav.getByRole( 'link', { name: /^Sales/ } ).click();
		await expect( page.getByRole( 'heading', { name: NAMES[ 0 ] } ) ).toBeVisible();
		await expect( page.getByRole( 'heading', { name: NAMES[ 1 ] } ) ).toHaveCount( 0 );
		await expect( page.getByRole( 'heading', { name: NAMES[ 2 ] } ) ).toHaveCount( 0 );
		await expect( nav.locator( '[aria-current="page"]' ) ).toHaveText( /^Sales/ );

		await nav.getByRole( 'link', { name: /^All/ } ).click();
		for ( const name of NAMES ) {
			await expect( page.getByRole( 'heading', { name } ) ).toBeVisible();
		}
		await context.close();
	} );

	test( 'every filter link takes keyboard focus, in order, with a visible outline', async ( { browser } ) => {
		const context = await visitorContext( browser );
		const page = await context.newPage();
		await page.goto( pageUrl );

		const links = page.locator( 'nav.perfteam-filter a' );
		const expected = await links.allTextContents();
		expect( expected.length, 'filter links' ).toBeGreaterThan( 1 );

		const focused: string[] = [];
		for ( let i = 0; i < 40 && focused.length < expected.length; i++ ) {
			await page.keyboard.press( 'Tab' );
			const info = await page.evaluate( () => {
				const el = document.activeElement as HTMLElement;
				return {
					inNav: !! el.closest( 'nav.perfteam-filter' ) && el.tagName === 'A',
					text: el.textContent ?? '',
					outline: getComputedStyle( el ).outlineStyle,
				};
			} );
			if ( info.inNav ) {
				focused.push( info.text );
				expect( info.outline, `outline of "${ info.text }" when focused` ).not.toBe( 'none' );
			}
		}
		expect( focused ).toEqual( expected );
		await context.close();
	} );
} );

// F8, P4, P6: given any photo, the block's layout shift is 0. Chromium's Layout Instability API,
// the project bin/check runs; the logged total is the nightly record (bin/check --full).
test.describe( 'Team page, layout', () => {
	const LAYOUT_PHOTO = 'perfteamlayoutphoto.jpg';
	const BLOCK = '.wp-block-performant-team-directory';
	const memberIds: number[] = [];
	let pageUrl = '';
	let pageId = 0;

	test.beforeAll( async ( { requestUtils, browser } ) => {
		const rest: Rest = ( args ) => requestUtils.rest( args as never );
		const photo = await requestUtils.uploadMedia( await bigJpeg( browser, LAYOUT_PHOTO ) );
		// Six or more, so the lower rows are below the fold and lazy (F8).
		for ( let i = 1; i <= 9; i++ ) {
			const member = await rest( {
				method: 'POST',
				path: '/wp/v2/perfteam_member',
				data: { title: `Layout Person ${ i }`, status: 'publish', featured_media: photo.id },
			} );
			memberIds.push( member.id );
		}
		const page = await requestUtils.createPage( {
			title: 'Layout team page',
			status: 'publish',
			content: '<!-- wp:performant/team-directory /-->',
		} );
		pageId = page.id;
		pageUrl = page.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } );
		for ( const id of memberIds ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/perfteam_member/${ id }`, params: { force: true } } );
		}
	} );

	test( 'photos cause no layout shift in the block', async ( { browser } ) => {
		const context = await visitorContext( browser );
		const page = await context.newPage();

		// A local server sends the photos before the first paint, where a shift is never reported.
		// Hold them until the cards are painted: the case width and height exist for, on every run.
		let release = () => {};
		const painted = new Promise< void >( ( resolve ) => ( release = resolve ) );
		await page.route( `**/*${ LAYOUT_PHOTO.replace( '.jpg', '' ) }*`, async ( route ) => {
			await painted;
			await route.continue();
		} );

		// PROOF ONLY, not for main: the card without width, height or aspect-ratio.
		await page.route( pageUrl, async ( route ) => {
			const response = await route.fetch();
			const body = ( await response.text() )
				.replace( /<img[^>]*perfteam__photo[^>]*>/g, ( img ) => img.replace( / (width|height)="\d+"/g, '' ) )
				.replace( '</head>', '<style>.perfteam__photo{aspect-ratio:auto!important}</style></head>' );
			await route.fulfill( { response, body } );
		} );

		await page.addInitScript( ( block: string ) => {
			const win = window as unknown as { perfteamShift: number; perfteamShifts: number };
			win.perfteamShift = 0;
			win.perfteamShifts = 0;
			new PerformanceObserver( ( list ) => {
				for ( const entry of list.getEntries() as unknown as Array< { value: number; hadRecentInput: boolean; sources?: Array< { node?: Node | null } > } > ) {
					const ours = ( entry.sources ?? [] ).some( ( source ) => {
						const node = source.node;
						const el = node instanceof Element ? node : node?.parentElement;
						return !! el?.closest( block );
					} );
					if ( ! entry.hadRecentInput && ours ) {
						win.perfteamShift += entry.value;
						win.perfteamShifts++;
					}
				}
			} ).observe( { type: 'layout-shift', buffered: true } );
		}, BLOCK );

		await page.goto( pageUrl, { waitUntil: 'domcontentloaded' } );
		await expect( page.getByRole( 'heading', { name: 'Layout Person 1', exact: true } ) ).toBeVisible();
		await page.evaluate( () => new Promise( ( resolve ) => requestAnimationFrame( () => requestAnimationFrame( resolve ) ) ) );
		release();
		await page.waitForLoadState( 'load' );

		// Scroll to the bottom and back so the lazy photos load too.
		await page.evaluate( () => window.scrollTo( 0, document.documentElement.scrollHeight ) );
		const photos = page.locator( `${ BLOCK } img.perfteam__photo` );
		// At least this describe's members: the visitor tests above leave a member with a photo too.
		await expect( page.getByRole( 'heading', { name: `Layout Person ${ memberIds.length }`, exact: true } ) ).toBeAttached();
		const total = await photos.count();
		expect( total, 'photos in the block' ).toBeGreaterThanOrEqual( memberIds.length );
		for ( const img of await photos.all() ) {
			await expect( img ).toHaveJSProperty( 'complete', true );
			await expect.poll( () => img.evaluate( ( el ) => ( el as HTMLImageElement ).naturalWidth ) ).toBeGreaterThan( 0 );
		}
		await page.evaluate( () => window.scrollTo( 0, 0 ) );
		await page.waitForLoadState( 'networkidle' );
		await page.evaluate( () => new Promise( ( resolve ) => requestAnimationFrame( () => requestAnimationFrame( resolve ) ) ) );

		const { shift, count } = await page.evaluate( () => {
			const win = window as unknown as { perfteamShift: number; perfteamShifts: number };
			return { shift: win.perfteamShift, count: win.perfteamShifts };
		} );
		console.log( `F8: the block's layout shift with ${ total } photos is ${ shift } (${ count } shifts)` );
		expect( shift, "the block's layout shift" ).toBe( 0 );

		await context.close();
	} );
} );
