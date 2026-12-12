<?php
/**
 * Plugin Name: Safe SVG E2E Helpers
 * Description: Test-only plugin for the E2E suite. Prints image markup for an attachment on the front end. Loaded only by .wp-env.test.json.
 *
 * @package safe-svg
 */

/*
 * Prints the attachment given in the safe_svg_e2e_image query argument through
 * wp_get_attachment_image() and get_image_tag(), at several sizes.
 */
add_action(
	'wp_body_open',
	function () {
		$attachment_id = isset( $_GET['safe_svg_e2e_image'] ) ? absint( $_GET['safe_svg_e2e_image'] ) : 0;

		if ( ! $attachment_id ) {
			return;
		}

		echo wp_get_attachment_image( $attachment_id, 'thumbnail', false, [ 'id' => 'thumbnail-image' ] );
		echo wp_get_attachment_image( $attachment_id, 'medium', false, [ 'id' => 'medium-image' ] );
		echo wp_get_attachment_image( $attachment_id, 'large', false, [ 'id' => 'large-image' ] );
		echo wp_get_attachment_image( $attachment_id, 'full', false, [ 'id' => 'full-image' ] );
		echo wp_get_attachment_image( $attachment_id, [ 100, 120 ], false, [ 'id' => 'custom-image' ] );
		echo get_image_tag( $attachment_id, '', '', '', 'thumbnail' );
		echo get_image_tag( $attachment_id, '', '', '', 'medium' );
		echo get_image_tag( $attachment_id, '', '', '', 'large' );
		echo get_image_tag( $attachment_id, '', '', '', 'full' );
		echo get_image_tag( $attachment_id, '', '', '', [ 100, 120 ] );
	}
);
