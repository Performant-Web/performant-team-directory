import { writeFileSync, mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser, BrowserContext } from '@playwright/test';
import {
	createBulkMembers,
	createDepartment,
	createMember,
	deleteDepartments,
	deleteMembers,
	departmentExists,
	departmentNames,
	memberCount,
	memberIds,
	menuOrder,
	postMeta,
	setDepartments,
	setPostMeta,
	visibleCount,
} from './utils/wp-counts';

// QUALITY §9 accuracy (P1, P7): what the block and the admin screens say, compared with WP-CLI
// counts on the same database. Rows, in the order of issue #81:
//   1 filter counts, 2 cut note, 3 empty states, 4 list columns, 5 alt hint, 6 privacy text.
// Order of cards is not compared here (QueryTest covers it): counts and presence only.
// Row 6, the privacy text ("collects nothing from visitors"): no comparison of its own.
// tests/e2e/org/no-outbound.spec.ts and tests/e2e/org/frontend-zero.spec.ts prove the claim, and
// SettingsTest::test_privacy_text_is_suggested_under_the_plugin_name checks the claim's text.

const DEPARTMENTS = [ 'Sales', 'Support' ];
const CAP = 100; // perfteam_max_members default.
const MISSING = 'no-such-department';
const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

function visitorContext( browser: Browser ): Promise< BrowserContext > {
	return browser.newContext( {
		baseURL: process.env.WP_BASE_URL || 'http://localhost:8889',
		storageState: { cookies: [], origins: [] },
	} );
}

test.describe.serial( 'Accuracy: the screens against WP-CLI', () => {
	let pageId = 0;
	let pageUrl = '';
	let twoDeptId = 0;
	let photoMemberId = 0;
	let attachmentId = 0;
	let seeded = false;
	let bulk = false;

	/** The known state of the issue, built once through WP-CLI, after the empty-state row has run. */
	function seed( attachment: number ): void {
		if ( seeded ) {
			return;
		}
		seeded = true;
		for ( const name of DEPARTMENTS ) {
			createDepartment( name );
		}
		const add = ( title: string, args: string, departments: string[] ): number => {
			const id = createMember( title, args );
			setDepartments( id, departments );
			return id;
		};
		for ( const n of [ 1, 2, 3 ] ) {
			add( `Sales member ${ n }`, '', [ 'sales' ] );
		}
		add( 'Sales draft', '--post_status=draft', [ 'sales' ] );
		add( 'Sales private', '--post_status=private', [ 'sales' ] );
		add( 'Sales protected', '--post_password=secret', [ 'sales' ] );
		twoDeptId = add( 'Both departments', '--menu_order=7', [ 'sales', 'support' ] );
		setPostMeta( twoDeptId, 'perfteam_role', 'Head of both' );
		photoMemberId = add( 'Photo member', '', [ 'support' ] );
		setPostMeta( photoMemberId, '_thumbnail_id', String( attachment ) );
	}

	test.beforeAll( async ( { requestUtils } ) => {
		// Start from no members, as team-page.spec.ts does, so the empty states can be seen.
		deleteMembers( memberIds() );
		deleteDepartments( DEPARTMENTS.map( ( name ) => name.toLowerCase() ).filter( departmentExists ) );

		const file = join( mkdtempSync( join( tmpdir(), 'perfteam-' ) ), 'perfteamaccuracy.png' );
		writeFileSync( file, Buffer.from( PNG, 'base64' ) );
		attachmentId = ( await requestUtils.uploadMedia( file ) ).id;
		setPostMeta( attachmentId, '_wp_attachment_image_alt', '' );

		const page = await requestUtils.createPage( {
			title: 'Accuracy page',
			status: 'publish',
			// The filter is off by default (showFilter false): row 1 needs it on.
			content: '<!-- wp:performant/team-directory {"showFilter":true} /-->',
		} );
		pageId = page.id;
		pageUrl = page.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/media/${ attachmentId }`, params: { force: true } } );
		deleteMembers( memberIds() );
		deleteDepartments( DEPARTMENTS.map( ( name ) => name.toLowerCase() ).filter( departmentExists ) );
		expect( memberCount(), 'every member made here is removed' ).toBe( 0 );
	} );

	test( '3. empty states match the site: no members, no such department; a visitor sees nothing', async ( { requestUtils, browser } ) => {
		expect( memberCount() ).toBe( 0 );
		expect( departmentExists( MISSING ) ).toBe( false );

		const preview = async ( department = '' ): Promise< string > => {
			const response = await requestUtils.rest( {
				path: '/wp/v2/block-renderer/performant/team-directory',
				params: department ? { context: 'edit', 'attributes[department]': department } : { context: 'edit' },
			} );
			return response.rendered as string;
		};
		expect( await preview() ).toContain( 'No team members yet' );
		expect( await preview( MISSING ) ).toContain( 'No department by that name' );

		const visitor = await visitorContext( browser );
		const page = await visitor.newPage();
		await page.goto( pageUrl );
		await expect( page.getByText( 'No team members yet' ) ).toHaveCount( 0 );
		await expect( page.locator( '.perfteam, .perfteam__notice' ) ).toHaveCount( 0 );
		await visitor.close();
	} );

	test( '1. filter link counts equal the published, unprotected members in each department', async ( { browser } ) => {
		seed( attachmentId );
		const visitor = await visitorContext( browser );
		const page = await visitor.newPage();
		await page.goto( pageUrl );

		for ( const [ label, slug ] of [ [ 'Sales', 'sales' ], [ 'Support', 'support' ] ] ) {
			const expected = visibleCount( slug );
			await expect( page.getByRole( 'navigation', { name: 'Filter by department' } ).getByText( `${ label } (${ expected })` ) ).toBeVisible();
		}
		expect( visibleCount( 'sales' ), 'drafts, private and protected members never count' ).toBe( 4 );
		await expect( page.getByRole( 'navigation', { name: 'Filter by department' } ).getByText( `All (${ visibleCount() })` ) ).toBeVisible();
		await visitor.close();
	} );

	test( '4. admin list columns show the role, department and order the database holds', async ( { page } ) => {
		seed( attachmentId );
		await page.goto( '/wp-admin/edit.php?post_type=perfteam_member' );
		const row = page.locator( `#post-${ twoDeptId }` );
		await expect( row.locator( '.column-perfteam_role' ) ).toHaveText( postMeta( twoDeptId, 'perfteam_role' ) );
		await expect( row.locator( '.column-perfteam_order' ) ).toHaveText( menuOrder( twoDeptId ) );
		const names = departmentNames( twoDeptId );
		expect( names.length ).toBe( 2 );
		const shown = ( await row.locator( '.column-taxonomy-perfteam_dept' ).innerText() ).split( ',' ).map( ( s ) => s.trim() ).sort();
		expect( shown ).toEqual( [ ...names ].sort() );
	} );

	test( '5. the alt hint shows while the photo has no alt text, and not after', async ( { page } ) => {
		seed( attachmentId );
		const hint = page.locator( '.perfteam-alt-hint' );
		expect( postMeta( attachmentId, '_wp_attachment_image_alt' ) ).toBe( '' );
		await page.goto( `/wp-admin/post.php?post=${ photoMemberId }&action=edit` );
		await expect( hint ).toBeVisible();

		setPostMeta( attachmentId, '_wp_attachment_image_alt', 'A smiling person' );
		await page.goto( `/wp-admin/post.php?post=${ photoMemberId }&action=edit` );
		await expect( hint ).toHaveCount( 0 );
	} );

	test( '2. the cut note names the cap for an administrator and the page shows min(cap, published) cards', async ( { page, browser } ) => {
		seed( attachmentId );
		if ( ! bulk ) {
			bulk = true;
			createBulkMembers( 101 );
		}
		const expected = Math.min( CAP, visibleCount() );
		expect( visibleCount(), 'more published members than the cap' ).toBeGreaterThan( CAP );

		await page.goto( pageUrl );
		await expect( page.locator( 'ul.perfteam > li' ) ).toHaveCount( expected );
		await expect( page.locator( '.perfteam__note' ) ).toContainText( `Showing the first ${ expected } team members` );

		const visitor = await visitorContext( browser );
		const visitorPage = await visitor.newPage();
		await visitorPage.goto( pageUrl );
		await expect( visitorPage.locator( 'ul.perfteam > li' ) ).toHaveCount( expected );
		await expect( visitorPage.locator( '.perfteam__note' ) ).toHaveCount( 0 );
		await visitor.close();
	} );
} );
