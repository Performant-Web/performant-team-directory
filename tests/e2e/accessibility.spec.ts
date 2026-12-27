import { writeFileSync, mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser, BrowserContext, Page } from '@playwright/test';
import { testsCli } from './utils/debug-log';

// Accessibility of the visitor's page (SPEC §8 F6, §12 "P1, F6", edge case "right-to-left text", §15 Q1):
// axe with the WCAG 2.2 AA rules, 320 px reflow (400% zoom of a 1280 px window), the link's hidden
// ", name" text kept to a 1 px box, and right-to-left, in a block theme and a classic theme.
const NAMES = [ 'Ana Silva', 'Dana Design', 'Sue Support' ];
const LINK_LABEL = 'Website';
const BLOCK = '.wp-block-performant-team-directory';
const AXE_TAGS = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];
const CLASSIC = 'twentytwentyone';
const THEMES = [
	{ slug: 'twentytwentyfive', kind: 'block' },
	{ slug: CLASSIC, kind: 'classic' },
];

type Rest = ( args: { method?: string; path: string; data?: unknown; params?: Record< string, unknown > } ) => Promise< any >;

function visitorContext( browser: Browser ): Promise< BrowserContext > {
	return browser.newContext( {
		baseURL: process.env.WP_BASE_URL || 'http://localhost:8889',
		storageState: { cookies: [], origins: [] },
	} );
}

/** A small JPEG made in the browser, so no binary is committed and the card has a photo (alt, radius). */
async function smallJpeg( browser: Browser ): Promise< string > {
	const page = await browser.newPage( { storageState: { cookies: [], origins: [] } } );
	const base64 = await page.evaluate( () => {
		const canvas = document.createElement( 'canvas' );
		canvas.width = 600;
		canvas.height = 600;
		const ctx = canvas.getContext( '2d' )!;
		ctx.fillStyle = '#3a6ea5';
		ctx.fillRect( 0, 0, 600, 600 );
		return canvas.toDataURL( 'image/jpeg' ).split( ',' )[ 1 ];
	} );
	await page.close();
	const file = join( mkdtempSync( join( tmpdir(), 'perfteam-' ) ), 'perfteama11yphoto.jpg' );
	writeFileSync( file, Buffer.from( base64, 'base64' ) );
	return file;
}

function classicInstalled(): boolean {
	return testsCli( `wp theme is-installed ${ CLASSIC } && echo yes || echo no` ).trim() === 'yes';
}

/** axe's WCAG 2.2 AA violations inside the block, as "rule: target" lines. */
async function axeViolations( page: Page ): Promise< string[] > {
	await page.addScriptTag( { path: require.resolve( 'axe-core/axe.min.js' ) } );
	return page.evaluate( async ( { context, tags } ) => {
		const axe = ( window as unknown as { axe: any } ).axe;
		const results = await axe.run( context, { runOnly: { type: 'tag', values: tags } } );
		return results.violations.flatMap( ( v: any ) =>
			v.nodes.map( ( node: any ) => `${ v.id }: ${ node.target.join( ' ' ) }` )
		);
	}, { context: BLOCK, tags: AXE_TAGS } );
}

/** How far the page and the block scroll sideways: 0 means nothing does. */
function sidewaysOverflow( page: Page ): Promise< { page: number; block: number } > {
	return page.evaluate( ( selector ) => {
		const root = document.documentElement;
		const block = document.querySelector( selector ) as HTMLElement;
		return {
			page: root.scrollWidth - root.clientWidth,
			block: block.scrollWidth - block.clientWidth,
		};
	}, BLOCK );
}

test.describe( 'Accessibility, seen by a visitor', () => {
	let pageUrl = '';
	let pageId = 0;
	let startTheme = '';
	let installedClassic = false;
	const memberIds: number[] = [];

	test.beforeAll( async ( { requestUtils, browser } ) => {
		const rest: Rest = ( args ) => requestUtils.rest( args as never );
		startTheme = ( await rest( { path: '/wp/v2/themes', params: { status: 'active' } } ) )[ 0 ].stylesheet;

		// Twenty Twenty-One isn't on every stack (the offline dev image lacks it); CI has internet.
		if ( ! classicInstalled() ) {
			testsCli( `wp theme install ${ CLASSIC } || true` );
			installedClassic = true;
		}

		const old = await rest( { path: '/wp/v2/perfteam_member', params: { per_page: 100, status: 'any' } } );
		for ( const member of old ) {
			await rest( { method: 'DELETE', path: `/wp/v2/perfteam_member/${ member.id }`, params: { force: true } } );
		}
		const term = async ( name: string ): Promise< number > => {
			const found = await rest( { path: '/wp/v2/perfteam_dept', params: { search: name, hide_empty: false } } );
			const hit = found.find( ( t: { name: string } ) => t.name === name );
			return ( hit ?? ( await rest( { method: 'POST', path: '/wp/v2/perfteam_dept', data: { name } } ) ) ).id;
		};
		const depts = [ await term( 'Sales' ), await term( 'Design' ), await term( 'Support' ) ];
		const photo = await requestUtils.uploadMedia( await smallJpeg( browser ) );
		for ( const [ i, title ] of NAMES.entries() ) {
			const data: Record< string, unknown > = { title, status: 'publish', perfteam_dept: [ depts[ i ] ] };
			if ( i === 0 ) {
				data.featured_media = photo.id;
			}
			memberIds.push( ( await rest( { method: 'POST', path: '/wp/v2/perfteam_member', data } ) ).id );
		}

		// A link gives the card its hidden ", Ana Silva"; the Details box is a classic form, out of reach of REST.
		const admin = await browser.newContext( { baseURL: process.env.WP_BASE_URL || 'http://localhost:8889', storageState: process.env.STORAGE_STATE_PATH } );
		const screen = await admin.newPage();
		await screen.goto( `/wp-admin/post.php?post=${ memberIds[ 0 ] }&action=edit` );
		await screen.getByLabel( 'Link 1 label' ).fill( LINK_LABEL );
		await screen.getByLabel( 'Link 1 web address' ).fill( 'https://example.com/ana' );
		await screen.locator( '#publish' ).click();
		await expect( screen.locator( '#message.updated' ) ).toBeVisible();
		await admin.close();

		const page = await requestUtils.createPage( {
			title: 'Accessible team page',
			status: 'publish',
			content: '<!-- wp:performant/team-directory {"showFilter":true} /-->',
		} );
		pageId = page.id;
		pageUrl = page.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.activateTheme( startTheme );
		if ( installedClassic ) {
			testsCli( `wp theme delete ${ CLASSIC } || true` );
		}
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } );
		for ( const id of memberIds ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/perfteam_member/${ id }`, params: { force: true } } );
		}
	} );

	for ( const theme of THEMES ) {
		test( `${ theme.slug } (${ theme.kind } theme): axe, 320 px reflow, hidden text and right-to-left`, async ( { browser, requestUtils } ) => {
			if ( theme.slug === CLASSIC ) {
				expect( classicInstalled(), `${ CLASSIC } is installed (wp theme install needs internet)` ).toBe( true );
			}
			await requestUtils.activateTheme( theme.slug );
			const context = await visitorContext( browser );
			const page = await context.newPage();
			await page.setViewportSize( { width: 1280, height: 800 } );
			await page.goto( pageUrl );
			for ( const name of NAMES ) {
				await expect( page.getByRole( 'heading', { name } ) ).toBeVisible();
			}

			// F6: no WCAG 2.2 AA violation in what the block prints.
			expect( await axeViolations( page ), 'axe violations' ).toEqual( [] );

			// The link's accessible name carries the member's name; the text itself is a 1 px box, out of sight.
			// Chrome puts a space before the comma: the hidden span is positioned, so not inline text.
			const link = page.getByRole( 'link', { name: new RegExp( `^${ LINK_LABEL } ?, ${ NAMES[ 0 ] }$` ) } );
			await expect( link ).toBeVisible();
			const hidden = await link.locator( '.screen-reader-text' ).boundingBox();
			expect( hidden, 'the hidden text has a box' ).not.toBeNull();
			expect( hidden!.width, 'hidden text width' ).toBeLessThanOrEqual( 1 );
			expect( hidden!.height, 'hidden text height' ).toBeLessThanOrEqual( 1 );

			// §15 Q1: what the theme leaves of our gap and corner radius (logged for the PR, not asserted).
			const look = await page.evaluate( () => ( {
				gap: getComputedStyle( document.querySelector( '.perfteam' )! ).rowGap,
				radius: getComputedStyle( document.querySelector( '.perfteam__photo' )! ).borderTopLeftRadius,
			} ) );
			const q1 = `${ theme.slug }: gap ${ look.gap }, radius ${ look.radius }`;
			test.info().annotations.push( { type: 'Q1', description: q1 } );
			console.log( `Q1 ${ q1 }` ); // eslint-disable-line no-console

			// 400% zoom of a 1280 px window: nothing scrolls sideways at 320 px.
			await page.setViewportSize( { width: 320, height: 800 } );
			await page.reload();
			expect( await sidewaysOverflow( page ), 'sideways overflow at 320 px' ).toEqual( { page: 0, block: 0 } );

			// Right-to-left: the same, with dir="rtl" on <html>.
			await page.evaluate( () => document.documentElement.setAttribute( 'dir', 'rtl' ) );
			expect( await sidewaysOverflow( page ), 'sideways overflow at 320 px, right-to-left' ).toEqual( { page: 0, block: 0 } );

			await context.close();
		} );
	}
} );
