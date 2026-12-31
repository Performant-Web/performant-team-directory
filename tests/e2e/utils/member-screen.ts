import { expect, type Page } from '@playwright/test';

// A member opens in the block editor (editor support, v0.3: SPEC §9, §15 Q3).
// Our Details box is a classic meta box, so it sits in the editor's "Meta Boxes"
// panel, which starts collapsed. These helpers open it and save the way a person does.

// The top bar's button for a member that is already published.
const SAVE = /^(Save|Update)$/;

/** Open the member's edit screen and the Details box. Pass no id for a new member. */
export async function openMember( page: Page, id?: number ): Promise< void > {
	await page.goto( id ? `/wp-admin/post.php?post=${ id }&action=edit` : '/wp-admin/post-new.php?post_type=perfteam_member' );
	await openDetails( page );
}

/** Wait until the editor's data store has the post. */
async function editorReady( page: Page ): Promise< void > {
	await page.waitForFunction( () => ( window as any ).wp?.data?.select( 'core/editor' )?.getCurrentPostId?.() !== undefined );
}

/**
 * Expand the Meta Boxes panel, so the Details box is visible.
 * A new user sees the "Welcome to the editor" modal, which makes the rest of the page inert
 * (nothing is found by role): turn the guide off through the editor's preferences first.
 */
export async function openDetails( page: Page ): Promise< void > {
	await editorReady( page );
	await page.evaluate( () => ( window as any ).wp.data.dispatch( 'core/preferences' ).set( 'core/edit-post', 'welcomeGuide', false ) );
	const toggle = page.getByRole( 'button', { name: 'Meta Boxes', exact: true } );
	await toggle.waitFor();
	if ( ( await toggle.getAttribute( 'aria-expanded' ) ) === 'false' ) {
		// The panel's drag handle sits over the button, so a mouse click lands on the handle: use the keyboard.
		await toggle.press( 'Enter' );
	}
	await expect( page.locator( '#perfteam_details' ) ).toBeVisible();
}

/** The title is in the editor's iframe; set it through the editor's own store. */
export async function setTitle( page: Page, title: string ): Promise< void > {
	await editorReady( page );
	await page.evaluate( ( value ) => ( window as any ).wp.data.dispatch( 'core/editor' ).editPost( { title: value } ), title );
}

/** Save an existing member (the Save button, called Update before WordPress 6.9) and wait until the Details box is saved too. */
export async function updateMember( page: Page ): Promise< void > {
	const metaBoxes = page.waitForResponse( ( r ) => r.url().includes( 'meta-box-loader' ) );
	await page.getByRole( 'button', { name: SAVE } ).click();
	await metaBoxes;
	await saved( page );
}

/** Publish a new member: the Publish button, then the one in the pre-publish panel. */
export async function publishMember( page: Page ): Promise< void > {
	const metaBoxes = page.waitForResponse( ( r ) => r.url().includes( 'meta-box-loader' ) );
	await page.getByRole( 'region', { name: /top bar/i } ).getByRole( 'button', { name: 'Publish', exact: true } ).click();
	await page.locator( '.editor-post-publish-panel' ).getByRole( 'button', { name: 'Publish', exact: true } ).click();
	await metaBoxes;
	await saved( page );
}

/** Saved: the editor is not saving and holds no unsaved change (the button's label differs by version). */
async function saved( page: Page ): Promise< void > {
	await page.waitForFunction( () => {
		const editor = ( window as any ).wp.data.select( 'core/editor' );
		return ! editor.isSavingPost() && ! editor.isEditedPostDirty();
	} );
}
