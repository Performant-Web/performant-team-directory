import type { Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, accessibility (QUALITY §3, SPEC §6 F2, CORE C3): axe-core on each of our admin screens,
// failing on any violation of impact serious or critical. Moderate and minor ones are attached to the
// test's report, not failed on. The front end is tests/e2e/accessibility.spec.ts.
//
// axe-core is injected from node_modules (the dev image's copy, which CI's dev-check uses too), not
// through @axe-core/playwright. Only our part of the page is checked: #wpbody-content, without
// WordPress core's chrome around it (admin bar, admin menu, footer), which isn't ours to fix.
const MEMBERS = 'edit.php?post_type=perfteam_member';
const AXE = require.resolve( 'axe-core/axe.min.js' );
const TAGS = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];
const FAIL_ON = [ 'serious', 'critical' ];
const WRAPPER = [ '#wpbody-content' ];

type Violation = { id: string; impact: string | null; help: string; nodes: string[] };

async function axeViolations( page: Page, include: string[] ): Promise< Violation[] > {
	await page.addScriptTag( { path: AXE } );
	return page.evaluate( async ( { tags, selectors } ) => {
		// @ts-expect-error axe is the global the injected script defines.
		const results = await window.axe.run( { include: selectors.map( ( s: string ) => [ s ] ) }, { runOnly: { type: 'tag', values: tags } } );
		return results.violations.map( ( v: { id: string; impact: string | null; help: string; nodes: { target: string[] }[] } ) => ( {
			id: v.id,
			impact: v.impact,
			help: v.help,
			nodes: v.nodes.map( ( node ) => node.target.join( ' ' ) ),
		} ) );
	}, { tags: TAGS, selectors: include } );
}

async function expectAccessible( page: Page, name: string, include: string[] = WRAPPER ): Promise< void > {
	const violations = await axeViolations( page, include );
	await test.info().attach( `axe-${ name }`, { body: JSON.stringify( violations, null, '\t' ), contentType: 'application/json' } );
	const blocking = violations.filter( ( v ) => FAIL_ON.includes( v.impact ?? '' ) );
	expect( blocking, `serious or critical axe violations on ${ name }` ).toEqual( [] );
}

test.describe( 'Org pain suite: accessibility', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
	} );

	test( 'the member list', async ( { admin, page } ) => {
		await admin.visitAdminPage( MEMBERS );
		await expect( page.getByRole( 'heading', { level: 1 } ) ).toBeVisible();
		await expectAccessible( page, 'member-list' );
	} );

	test( 'the member edit screen, with the Details box', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'post-new.php', 'post_type=perfteam_member' );
		await expect( page.locator( '#perfteam_details' ) ).toBeVisible();
		await expectAccessible( page, 'member-edit' );
	} );

	test( 'Team Members → Settings', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'edit.php', 'post_type=perfteam_member&page=perfteam-settings' );
		await expect( page.getByRole( 'button', { name: 'Save Changes' } ) ).toBeVisible();
		await expectAccessible( page, 'settings' );
	} );
} );
