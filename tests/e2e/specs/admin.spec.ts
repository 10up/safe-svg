/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { wpCli } from '../utils/helpers';

test.describe( 'Admin can login and make sure plugin is activated', () => {
	// Both settings are saved through options.php; put the defaults back.
	test.afterEach( () => {
		wpCli( [ 'option', 'delete', 'safe_svg_upload_roles' ] );
		wpCli( [ 'option', 'delete', 'safe_svg_large_svg' ] );
		for ( const role of [ 'administrator', 'editor', 'author' ] ) {
			wpCli( [ 'cap', 'remove', role, 'safe_svg_upload_svg' ] );
		}
	} );

	test( 'Can enable user role', async ( { admin, page } ) => {
		// Every role that can upload files is ticked until the setting is saved.
		const editor = page.locator(
			'[name="safe_svg_upload_roles[]"][value="editor"]'
		);

		await admin.visitAdminPage( 'options-media.php' );
		await editor.uncheck();
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
		await expect( editor ).not.toBeChecked();

		await editor.check();
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
		await expect( editor ).toBeChecked();
	} );

	test( 'Can toggle the large SVG setting', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'options-media.php' );

		await page.locator( '[name="safe_svg_large_svg"]' ).check();
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();

		await expect(
			page.locator( '[name="safe_svg_large_svg"]' )
		).toBeChecked();
	} );
} );
