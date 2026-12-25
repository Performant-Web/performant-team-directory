import { writeFileSync, mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// A 1x1 PNG, so the Media Library has a photo to pick.
const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

test.describe( 'Member edit screen', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		const file = join( mkdtempSync( join( tmpdir(), 'perfteam-' ) ), 'photo.png' );
		writeFileSync( file, Buffer.from( PNG, 'base64' ) );
		await requestUtils.uploadMedia( file );
	} );

	test( 'keeps the role and the photo after publishing', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'post-new.php', 'post_type=perfteam_member' );

		await page.locator( '#title' ).fill( 'Ada Lovelace' );
		await page.getByLabel( 'Role', { exact: true } ).fill( 'Engineer' );

		await page.locator( '#set-post-thumbnail' ).click();
		const modal = page.locator( '.media-modal' );
		await modal.getByRole( 'tab', { name: 'Media Library' } ).click();
		await modal.locator( '.attachment' ).first().click();
		await modal.getByRole( 'button', { name: 'Set featured image' } ).click();
		await expect( page.locator( '#postimagediv img' ) ).toBeVisible();

		await page.locator( '#publish' ).click();
		await expect( page.locator( '#message.updated' ) ).toBeVisible();

		await page.reload();
		await expect( page.getByLabel( 'Role', { exact: true } ) ).toHaveValue( 'Engineer' );
		await expect( page.locator( '#postimagediv img' ) ).toBeVisible();
	} );
} );
