import { writeFileSync, mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { openDetails, openMember, publishMember, setTitle } from './utils/member-screen';

// A 1x1 PNG, so the Media Library has a photo to pick.
const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

test.describe( 'Member edit screen', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		const file = join( mkdtempSync( join( tmpdir(), 'perfteam-' ) ), 'photo.png' );
		writeFileSync( file, Buffer.from( PNG, 'base64' ) );
		await requestUtils.uploadMedia( file );
	} );

	test( 'keeps the role and the photo after publishing', async ( { page } ) => {
		await openMember( page );

		await setTitle( page, 'Ada Lovelace' );
		await page.getByLabel( 'Role', { exact: true } ).fill( 'Engineer' );

		await page.getByRole( 'button', { name: 'Set featured image' } ).click();
		const modal = page.locator( '.media-modal' );
		await modal.getByRole( 'tab', { name: 'Media Library' } ).click();
		await modal.locator( '.attachment' ).first().click();
		await modal.getByRole( 'button', { name: 'Set featured image' } ).click();
		const photo = page.locator( '.editor-post-featured-image img, .interface-complementary-area img' ).first();
		await expect( photo ).toBeVisible();

		await publishMember( page );

		await page.reload();
		await openDetails( page );
		await expect( page.getByLabel( 'Role', { exact: true } ) ).toHaveValue( 'Engineer' );
		await expect( photo ).toBeVisible();
	} );
} );
