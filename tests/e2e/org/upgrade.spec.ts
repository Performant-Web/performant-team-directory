import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from '../utils/debug-log';

// Org pain suite, upgrade (QUALITY §1 Upgrade row, §3, §9; SPEC §14): a site built the way 0.1.0
// left it is upgraded to this version, and data and settings must survive. No version is released
// yet, so there is no zip to install: tests/e2e/fixtures/upgrade-site.php builds the 0.1.0 database.
// When a version is released, add it to STARTING_POINTS (the 0.1.0 shape stays until the first
// release, then each released version gets its own builder).
const FIXTURE = 'wp-content/plugins/performant-team-directory/tests/e2e/fixtures/upgrade-site.php';
const STARTING_POINTS = [ '0.1.0' ];
// Created by this spec as a bystander: the seed must leave it alone, and afterAll removes it.
const BYSTANDER_MEMBER = 'Bystander Pat';
const BYSTANDER_DEPT = 'Bystander Dept';

type Option = { exists: boolean; value: unknown; autoload: boolean };
type Snapshot = { members: unknown[]; options: Record< string, Option > };

// Without our plugin loaded, so that reading the site never runs the upgrade; a request does.
function fixture( mode: 'seed' | 'snapshot' | 'restore' ): any {
	return JSON.parse( testsCli( `wp --skip-plugins=performant-team-directory eval-file ${ FIXTURE } ${ mode }` ) );
}

// Without our plugin loaded: a request that loads it runs the upgrade, so checks between the seed and the
// upgrade must not load it.
function quietCli( command: string ): string {
	return testsCli( `wp --skip-plugins=performant-team-directory ${ command } || true` );
}

// Titles of the posts of one WP-CLI listing (arguments after `wp post list`).
function postTitles( args: string ): string[] {
	return wpCli( `post list ${ args } --field=post_title` ).split( '\n' ).filter( Boolean );
}

test.describe( 'Org pain suite: upgrade', () => {
	test.describe.configure( { timeout: 300_000 } );

	let bystanderId = '';
	let bystanderTerm = '';
	let originalOptions: Record< string, Option > = {};

	test.beforeAll( () => {
		bystanderId = wpCli( `post create --post_type=perfteam_member --post_status=publish --post_title='${ BYSTANDER_MEMBER }' --porcelain` ).trim();
		bystanderTerm = wpCli( `term create perfteam_dept '${ BYSTANDER_DEPT }' --porcelain` ).trim();
		// Read after the lines above, which may have run an upgrade on a site that is not yet current.
		originalOptions = fixture( 'snapshot' ).options;
	} );

	for ( const from of STARTING_POINTS ) {
		test( `from ${ from } keeps data and settings`, async ( { admin, page } ) => {
			// The seed prints the snapshot of what it wrote, taken in the same process: nothing can run an upgrade between the write and this read.
			const { page: teamUrl, snapshot: before }: { page: string; snapshot: Snapshot } = fixture( 'seed' );
			expect( quietCli( `post get ${ bystanderId } --field=post_status` ).trim(), 'bystander member survives the seed' ).toBe( 'publish' );
			expect(
				quietCli( `eval 'register_taxonomy( "perfteam_dept", "perfteam_member", array( "public" => false ) ); echo term_exists( ${ bystanderTerm }, "perfteam_dept" ) ? "yes" : "no";'` ).trim(),
				'bystander department survives the seed'
			).toBe( 'yes' );

			expect( before.members ).toHaveLength( 4 );
			expect( before.options.perfteam_db_version.value ).toBe( from );
			expect( before.options.perfteam_single_pages.exists ).toBe( false );

			// A real update: the next request after the new code is in place.
			await admin.visitAdminPage( 'index.php' );
			const after: Snapshot = fixture( 'snapshot' );

			expect( after.options.perfteam_db_version.value, '1: version stamped' ).toBe( '0.2.0' );
			expect( after.members, '2: members, departments, meta and image unchanged' ).toEqual( before.members );
			expect( after.options.perfteam_delete_data, '3: delete-data kept, still not autoloaded' ).toEqual( {
				exists: true,
				value: before.options.perfteam_delete_data.value,
				autoload: false,
			} );
			expect( after.options.perfteam_single_pages.exists, '4: single pages option added' ).toBe( true );
			expect( after.options.perfteam_single_pages.value, '4: and off' ).toBeFalsy();
			expect( after.options.perfteam_single_pages.autoload, '4: and autoloaded' ).toBe( true );

			// Not loaded before the upgrade: any front-end request would run it too.
			await page.goto( teamUrl );
			const team = await page.locator( '.perfteam' ).first().innerText();
			const published = ( before.members as { title: string; status: string }[] ).filter( ( m ) => 'publish' === m.status );
			expect( published ).toHaveLength( 3 );
			for ( const member of published ) {
				expect( team, `5: ${ member.title } is on the team page` ).toContain( member.title );
			}
			expect( team, '5: a draft stays off it' ).not.toContain( 'Upgrade Draft' );

			await admin.visitAdminPage( 'index.php' );
			expect( fixture( 'snapshot' ), '6: a second load changes nothing' ).toEqual( after );
		} );
	}

	test.afterAll( () => {
		// Before the restore: these load the plugin, and the restore then puts the three options back regardless.
		if ( bystanderId ) {
			wpCli( `post delete ${ bystanderId } --force` );
		}
		if ( bystanderTerm ) {
			wpCli( `term delete perfteam_dept ${ bystanderTerm }` );
		}
		fixture( 'restore' );

		// Nothing the spec made is left, and the three options are as they were before it ran.
		const leftovers = [
			...postTitles( '--post_type=perfteam_member,page --post_status=any' ),
			...postTitles( '--post_type=attachment --post_status=inherit' ),
			...wpCli( 'term list perfteam_dept --field=name' ).split( '\n' ),
		].filter( ( title ) => title.startsWith( 'Upgrade' ) || title === BYSTANDER_MEMBER || title === BYSTANDER_DEPT );
		expect( leftovers, 'no Upgrade or bystander post or term remains' ).toEqual( [] );
		expect( wpCli( 'option get perfteam_e2e_upgrade_saved' ).trim(), 'saved-options record removed' ).toBe( '' );
		expect( fixture( 'snapshot' ).options, 'options as before the spec' ).toEqual( originalOptions );
	} );
} );
