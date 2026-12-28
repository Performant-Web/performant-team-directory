import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from '../utils/debug-log';

// Org pain suite, upgrade (QUALITY §1 Upgrade row, §3, §9; SPEC §14): a site built the way 0.1.0
// left it is upgraded to this version, and data and settings must survive. No version is released
// yet, so there is no zip to install: tests/e2e/fixtures/upgrade-site.php builds the 0.1.0 database.
// When a version is released, add it to STARTING_POINTS (the 0.1.0 shape stays until the first
// release, then each released version gets its own builder).
const FIXTURE = 'wp-content/plugins/performant-team-directory/tests/e2e/fixtures/upgrade-site.php';
const STARTING_POINTS = [ '0.1.0' ];

type Option = { exists: boolean; value: unknown; autoload: boolean };
type Snapshot = { members: unknown[]; options: Record< string, Option > };

function fixture( mode: 'seed' | 'snapshot' ): any {
	return JSON.parse( testsCli( `wp eval-file ${ FIXTURE } ${ mode }` ) );
}

test.describe( 'Org pain suite: upgrade', () => {
	test.describe.configure( { timeout: 300_000 } );

	for ( const from of STARTING_POINTS ) {
		test( `from ${ from } keeps data and settings`, async ( { admin, page } ) => {
			const { page: teamUrl } = fixture( 'seed' );
			const before: Snapshot = fixture( 'snapshot' );
			expect( before.members ).toHaveLength( 4 );
			expect( before.options.perfteam_db_version.value ).toBe( from );
			expect( before.options.perfteam_single_pages.exists ).toBe( false );

			const teamText = async () => {
				await page.goto( teamUrl );
				return page.locator( '.perfteam' ).first().innerText();
			};
			const teamBefore = await teamText();
			expect( teamBefore ).toContain( 'Upgrade Ana' );
			expect( teamBefore ).not.toContain( 'Upgrade Draft' );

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
			expect( await teamText(), '5: the team page shows the same members' ).toBe( teamBefore );

			await admin.visitAdminPage( 'index.php' );
			expect( fixture( 'snapshot' ), '6: a second load changes nothing' ).toEqual( after );
		} );
	}

	test.afterAll( () => {
		wpCli( `post delete $(wp post list --post_type=perfteam_member,page --s=Upgrade --format=ids) --force` );
	} );
} );
