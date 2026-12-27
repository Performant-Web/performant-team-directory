import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser, BrowserContext, Page } from '@playwright/test';

// The shortcode in a post's content, seen by a logged-out visitor (SPEC §8 F10, §6.3, §6.6).
// The content is the raw text a classic-editor post stores: no block markup.
const NAMES = [ 'Sam Sales', 'Dana Design', 'Sue Support' ];
const HIDDEN = 'Hidden Person';
const PLUGIN = 'performant-team-directory';

/** Our stylesheet, as a <link> or, when WordPress inlines a small file, a <style> with our handle. */
function ourStyles( page: Page ): Promise< string[] > {
	return page.evaluate( ( plugin ) => [
		...Array.from( document.querySelectorAll< HTMLLinkElement >( 'link[rel="stylesheet"]' ) ).map( ( el ) => el.href ),
		...Array.from( document.querySelectorAll( 'style[id]' ) ).map( ( el ) => el.id ),
	].filter( ( value ) => value.includes( plugin ) ), PLUGIN );
}

type Rest = ( args: { method?: string; path: string; data?: unknown; params?: Record< string, unknown > } ) => Promise< any >;

function visitorContext( browser: Browser, javaScriptEnabled = true ): Promise< BrowserContext > {
	return browser.newContext( {
		baseURL: process.env.WP_BASE_URL || 'http://localhost:8889',
		storageState: { cookies: [], origins: [] },
		javaScriptEnabled,
	} );
}

test.describe( 'Shortcode, seen by a visitor', () => {
	let withUrl = '';
	let withoutUrl = '';
	const postIds: number[] = [];

	test.beforeAll( async ( { requestUtils } ) => {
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
		const sales = await term( 'Sales' );
		const design = await term( 'Design' );
		const members: Array< [ string, string, number[] ] > = [
			[ NAMES[ 0 ], 'publish', [ sales ] ],
			[ NAMES[ 1 ], 'publish', [ design ] ],
			[ NAMES[ 2 ], 'publish', [ sales ] ],
			[ HIDDEN, 'draft', [ sales ] ],
		];
		for ( const [ title, status, depts ] of members ) {
			await rest( { method: 'POST', path: '/wp/v2/perfteam_member', data: { title, status, perfteam_dept: depts } } );
		}

		const withShortcode = await requestUtils.createPost( {
			title: 'Shortcode team post',
			status: 'publish',
			content: '[perfteam_directory show_filter="yes"]',
		} );
		const without = await requestUtils.createPost( { title: 'Plain post', status: 'publish', content: 'Nothing here.' } );
		postIds.push( withShortcode.id, without.id );
		withUrl = withShortcode.link;
		withoutUrl = without.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		for ( const id of postIds ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/posts/${ id }`, params: { force: true } } );
		}
	} );

	test( 'renders the team with our stylesheet once and no script', async ( { browser } ) => {
		const context = await visitorContext( browser );
		const page = await context.newPage();
		await page.goto( withUrl );

		for ( const name of NAMES ) {
			await expect( page.getByRole( 'heading', { name } ) ).toBeVisible();
		}
		await expect( page.getByText( HIDDEN ) ).toHaveCount( 0 );

		expect( await ourStyles( page ) ).toHaveLength( 1 );

		const scripts = await page.locator( 'script[src]' ).evaluateAll( ( els ) => els.map( ( el ) => ( el as HTMLScriptElement ).src ) );
		expect( scripts.filter( ( src ) => src.includes( `/wp-content/plugins/${ PLUGIN }/` ) ) ).toEqual( [] );
		await context.close();
	} );

	test( 'the filter works with scripts off', async ( { browser } ) => {
		const context = await visitorContext( browser, false );
		const page = await context.newPage();
		await page.goto( withUrl );

		const nav = page.getByRole( 'navigation', { name: 'Filter by department' } );
		await nav.getByRole( 'link', { name: /^Sales/ } ).click();
		await expect( page.getByRole( 'heading', { name: NAMES[ 0 ] } ) ).toBeVisible();
		await expect( page.getByRole( 'heading', { name: NAMES[ 2 ] } ) ).toBeVisible();
		await expect( page.getByRole( 'heading', { name: NAMES[ 1 ] } ) ).toHaveCount( 0 );
		await expect( page.getByText( HIDDEN ) ).toHaveCount( 0 );
		await context.close();
	} );

	test( 'a post without the shortcode loads none of our stylesheet', async ( { browser } ) => {
		const context = await visitorContext( browser );
		const page = await context.newPage();
		await page.goto( withoutUrl );
		expect( await ourStyles( page ) ).toEqual( [] );
		await context.close();
	} );
} );
