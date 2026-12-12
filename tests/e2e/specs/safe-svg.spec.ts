/**
 * External dependencies
 */
import path from 'path';

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { OPTIMIZER_PLUGIN, fixture, uploadFixture } from '../utils/helpers';

/** The plugin's own icon, uploaded through the admin screens. */
const ICON = path.join(
	__dirname,
	'..',
	'..',
	'..',
	'.wordpress-org',
	'icon.svg'
);

test.describe( 'Safe SVG Tests', () => {
	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.deactivatePlugin( OPTIMIZER_PLUGIN );
		await requestUtils.deleteAllPosts();
	} );

	test( 'Admin can upload SVG image via add new media file', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'media-new.php' );

		const fileChooser = page.waitForEvent( 'filechooser' );
		await page.locator( '#plupload-browse-button' ).click();
		await ( await fileChooser ).setFiles( ICON );

		const item = page.locator( '.media-item' );
		await expect(
			item.locator( '.media-list-title, .title' )
		).toContainText( 'icon' );
		await expect( item.locator( 'a.edit-attachment' ) ).toContainText(
			'Edit'
		);
	} );

	test( 'Admin can upload SVG image via the media grid', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'upload.php', 'mode=grid' );

		const upload = page.waitForResponse( '**/wp-admin/async-upload.php' );
		const fileChooser = page.waitForEvent( 'filechooser' );
		await page.locator( '.page-title-action' ).click();
		await page.locator( '.uploader-inline .browser' ).click();
		await ( await fileChooser ).setFiles( ICON );

		const response = await upload;
		expect( response.ok() ).toBe( true );
		const attachment = ( await response.json() ).data;

		await expect(
			page.locator(
				`.attachments .attachment[data-id="${ attachment.id }"]`
			)
		).toBeVisible();
	} );

	test( 'Admin can add SVG block to a post', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		const media = await requestUtils.uploadMedia( ICON );

		await admin.createNewPost( { title: 'SVG Block Test' } );
		await editor.insertBlock( { name: 'safe-svg/svg-icon' } );
		await editor.canvas
			.locator( '.block-editor-media-placeholder' )
			.getByRole( 'button', { name: 'Media Library' } )
			.click();

		const modal = page.locator( '.media-modal' );
		await modal.getByRole( 'tab', { name: 'Media Library' } ).click();
		await modal.locator( `li.attachment[data-id="${ media.id }"]` ).click();
		await modal
			.getByRole( 'button', { name: 'Select', exact: true } )
			.click();

		const postId = await editor.publishPost();
		await admin.visitAdminPage(
			'post.php',
			`post=${ postId }&action=edit`
		);

		await expect(
			editor.canvas.locator( '.wp-block-safe-svg-svg-icon' )
		).toBeVisible();
		const [ block ] = await editor.getBlocks();
		expect( block.name ).toBe( 'safe-svg/svg-icon' );
		expect( block.attributes.imageID ).toBe( media.id );
	} );

	/**
	 * custom.svg contains a custom element (customTestTag) with a custom
	 * attribute (customTestAttribute). Neither is on the default allowlists.
	 */
	test( 'SVG should be sanitized', async ( { request, requestUtils } ) => {
		const media = await uploadFixture( requestUtils, 'custom.svg' );

		const body = await ( await request.get( media.source_url ) ).text();

		expect( body ).toContain( '<svg' );
		expect( body ).not.toContain( 'customTestTag' );
		expect( body ).not.toContain( 'customTestAttribute' );
	} );

	test( "Bad formatted SVG shouldn't upload and give an error.", async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'media-new.php' );

		const fileChooser = page.waitForEvent( 'filechooser' );
		await page.locator( '#plupload-browse-button' ).click();
		await ( await fileChooser ).setFiles( fixture( 'invalid-markup.svg' ) );

		await expect(
			page.locator( '.media-item .error-div.error' )
		).toContainText( 'has failed to upload' );
	} );

	// Test plugin doesn't break the block editor when no blocks are added
	test( 'Plugin should not break the block editor when optimizer enabled', async ( {
		admin,
		editor,
		page,
		requestUtils,
	} ) => {
		await requestUtils.activatePlugin( OPTIMIZER_PLUGIN );

		const errors: Error[] = [];
		page.on( 'pageerror', ( error ) => errors.push( error ) );

		await admin.createNewPost( { title: 'Hello World' } );

		// The optimizer's script is on the page and the editor is usable.
		expect(
			await page.evaluate( () => typeof ( window as any ).safeSvgParams )
		).toBe( 'object' );
		await editor.insertBlock( {
			name: 'core/paragraph',
			attributes: { content: 'Still editable' },
		} );
		await expect(
			editor.canvas.getByRole( 'document', { name: 'Block: Paragraph' } )
		).toHaveText( 'Still editable' );
		expect( errors ).toEqual( [] );
	} );

	/**
	 * The admin script sends the optimized markup with the file's URL; the
	 * handler finds the attachment from that URL and rewrites the file.
	 */
	test( 'Optimizer rewrites the SVG found from its URL', async ( {
		admin,
		page,
		request,
		requestUtils,
	} ) => {
		await requestUtils.activatePlugin( OPTIMIZER_PLUGIN );
		const media = await uploadFixture( requestUtils, 'custom.svg' );

		await admin.visitAdminPage( 'upload.php' );
		const nonce = await page.evaluate(
			() =>
				( window as unknown as { safeSvgParams: { nonce: string } } )
					.safeSvgParams.nonce
		);

		const response = await page.request.get( '/wp-admin/admin-ajax.php', {
			params: {
				action: 'safe_svg_optimize',
				svg_url: media.source_url,
				svg_id: '0',
				optimized_svg:
					'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 7 7"><rect width="7" height="7"/></svg>',
				svg_nonce: nonce,
			},
		} );
		expect( response.ok() ).toBe( true );

		const body = await (
			await request.get( media.source_url, {
				headers: { 'Cache-Control': 'no-cache' },
			} )
		).text();
		expect( body ).toContain( 'viewBox="0 0 7 7"' );
	} );

	test( 'Output of wp_get_attachment_image should use full svg dimensions', async ( {
		page,
		requestUtils,
	} ) => {
		const media = await uploadFixture( requestUtils, 'custom.svg' );

		await page.goto( `/?safe_svg_e2e_image=${ media.id }` );

		// Verify that the SVG images are displayed with the correct dimensions.
		for ( const id of [
			'thumbnail-image',
			'medium-image',
			'large-image',
			'full-image',
			'custom-image',
		] ) {
			const image = page.locator( `#${ id }` );
			await expect( image ).toHaveAttribute( 'width', '256' );
			await expect( image ).toHaveAttribute( 'height', '256' );
		}
	} );

	test( 'Output of get_image_tag should use custom dimensions', async ( {
		page,
		requestUtils,
	} ) => {
		const media = await uploadFixture( requestUtils, 'custom.svg' );

		await page.goto( `/?safe_svg_e2e_image=${ media.id }` );

		// Verify that the SVG images are displayed with the correct dimensions.
		// TODO: these are the sizes returned but seems they are not correct. get_image_tag_override needs to be fixed.
		for ( const [ size, width, height ] of [
			[ 'thumbnail', '150', '150' ],
			[ 'medium', '300', '300' ],
			[ 'large', '1024', '1024' ],
			[ 'full', '256', '256' ],
			[ '100x120', '100', '100' ],
		] ) {
			const image = page.locator(
				`.size-${ size }.wp-image-${ media.id }`
			);
			await expect( image ).toHaveAttribute( 'width', width );
			await expect( image ).toHaveAttribute( 'height', height );
		}
	} );
} );
