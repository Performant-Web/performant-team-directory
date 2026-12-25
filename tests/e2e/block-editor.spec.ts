import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, ourLogLines, readDebugLog } from './utils/debug-log';

test.describe( 'Block editor', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		// Start from known members, so a re-run on the same site sees exactly two.
		const old = await requestUtils.rest< { id: number }[] >( { path: '/wp/v2/perfteam_member', params: { per_page: 100, status: 'any' } } );
		for ( const member of old ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/perfteam_member/${ member.id }`, params: { force: true } } );
		}
		for ( const [ name, dept ] of [ [ 'Sam Sales', 'Sales' ], [ 'Dana Design', 'Design' ] ] ) {
			const found = await requestUtils.rest< { id: number; name: string }[] >( { path: '/wp/v2/perfteam_dept', params: { search: dept, hide_empty: false } } );
			const term = found.find( ( t ) => t.name === dept ) ?? ( await requestUtils.rest< { id: number } >( { method: 'POST', path: '/wp/v2/perfteam_dept', data: { name: dept } } ) );
			await requestUtils.rest( { method: 'POST', path: '/wp/v2/perfteam_member', data: { title: name, status: 'publish', perfteam_dept: [ term.id ] } } );
		}
	} );

	test( 'inserts the block, previews it and publishes the Sales list', async ( { admin, editor, page, browser } ) => {
		clearDebugLog();
		await admin.createNewPost( { postType: 'page', title: 'Our team' } );
		await editor.insertBlock( { name: 'performant/team-directory' } );

		const canvas = editor.canvas;
		await expect( canvas.getByText( 'Sam Sales' ) ).toBeVisible();
		await expect( canvas.getByText( 'Dana Design' ) ).toBeVisible();

		await editor.openDocumentSettingsSidebar();
		await page.getByLabel( 'Layout', { exact: true } ).selectOption( 'list' );
		await page.getByLabel( 'Department', { exact: true } ).selectOption( { label: 'Sales' } );
		await expect( canvas.getByText( 'Dana Design' ) ).toBeHidden();

		const postId = await editor.publishPost();
		const visitor = await browser.newContext( { baseURL: process.env.WP_BASE_URL } );
		const response = await visitor.newPage();
		await response.goto( `/?page_id=${ postId }` );
		await expect( response.locator( 'ul.perfteam--list li' ) ).toHaveCount( 1 );
		await expect( response.locator( 'ul.perfteam--list' ) ).toContainText( 'Sam Sales' );
		await visitor.close();

		expect( ourLogLines( readDebugLog() ) ).toEqual( [] );
	} );
} );
