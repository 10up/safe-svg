<?php
/**
 * Tests the sanitized SVG markup REST route.
 *
 * @package safe-svg
 * @since   x.x.x
 */

namespace SafeSvg\Tests\Integration;

use WP_REST_Request;
use WP_REST_Response;

/**
 * Covers GET /safe-svg/v1/svg/<id>: who may read an SVG's markup, and what they get.
 *
 * @since x.x.x
 */
class RestTest extends SafeSvgTestCase {

	/**
	 * Starts each test with a fresh REST server, so routes register on this test's hooks.
	 *
	 * @since x.x.x
	 */
	public function set_up() {
		parent::set_up();

		$GLOBALS['wp_rest_server'] = null;
	}

	/**
	 * Drops the REST server the test built.
	 *
	 * @since x.x.x
	 */
	public function tear_down() {
		$GLOBALS['wp_rest_server'] = null;

		parent::tear_down();
	}

	/**
	 * Requests an attachment's markup.
	 *
	 * @since x.x.x
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return WP_REST_Response Response.
	 */
	private function request_markup( int $attachment_id ): WP_REST_Response {
		return rest_do_request( new WP_REST_Request( 'GET', '/safe-svg/v1/svg/' . $attachment_id ) );
	}

	/**
	 * An author can't read an SVG attached to another author's private post.
	 *
	 * @since x.x.x
	 */
	public function test_user_who_cannot_read_the_attachment_is_refused(): void {
		$attachment_id = $this->create_private_svg_attachment();
		$this->log_in_as( 'author' );

		$response = $this->request_markup( $attachment_id );

		$this->assertSame( 403, $response->get_status() );
		$this->assertArrayNotHasKey( 'markup', $response->get_data() );
	}

	/**
	 * A user who can read the attachment but not edit posts is refused.
	 *
	 * @since x.x.x
	 */
	public function test_user_who_cannot_edit_posts_is_refused(): void {
		$attachment_id = $this->create_svg_attachment( 'clean.svg' );
		$this->log_in_as( 'subscriber' );

		$response = $this->request_markup( $attachment_id );

		$this->assertSame( 403, $response->get_status() );
		$this->assertArrayNotHasKey( 'markup', $response->get_data() );
	}

	/**
	 * An editor gets the sanitized markup and the attachment URL.
	 *
	 * @since x.x.x
	 */
	public function test_editor_gets_the_markup_and_url(): void {
		$attachment_id = $this->create_private_svg_attachment( 'disallowed-content.svg' );
		$this->log_in_as( 'editor' );

		$response = $this->request_markup( $attachment_id );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertStringContainsString( '<svg', $data['markup'] );
		$this->assertStringNotContainsString( '<script', strtolower( $data['markup'] ) );

		// Returned so the editor never has to ask /wp/v2/media for it.
		$this->assertSame( wp_get_attachment_url( $attachment_id ), $data['url'] );
	}

	/**
	 * The markup the editor inlines has no XML declaration.
	 *
	 * @since x.x.x
	 */
	public function test_markup_has_no_xml_declaration(): void {
		$attachment_id = $this->create_svg_attachment( 'clean.svg' );
		$this->log_in_as( 'editor' );

		$data = $this->request_markup( $attachment_id )->get_data();

		$this->assertStringNotContainsString( '<?xml', $data['markup'] );
		$this->assertStringContainsString( '<svg', $data['markup'] );
	}

	/**
	 * A site can drop the per-attachment check.
	 *
	 * @since x.x.x
	 */
	public function test_per_attachment_check_can_be_filtered_off(): void {
		$attachment_id = $this->create_private_svg_attachment();
		$this->log_in_as( 'author' );
		add_filter( 'safe_svg_require_read_post', '__return_false' );

		$this->assertSame( 200, $this->request_markup( $attachment_id )->get_status() );
	}

	/**
	 * Filtering off the per-attachment check still leaves users who can't edit posts out.
	 *
	 * @since x.x.x
	 */
	public function test_filtering_off_the_per_attachment_check_still_requires_edit_posts(): void {
		$attachment_id = $this->create_svg_attachment( 'clean.svg' );
		$this->log_in_as( 'subscriber' );
		add_filter( 'safe_svg_require_read_post', '__return_false' );

		$response = $this->request_markup( $attachment_id );

		$this->assertSame( 403, $response->get_status() );
		$this->assertArrayNotHasKey( 'markup', $response->get_data() );
	}

	/**
	 * An ID below 1 is refused.
	 *
	 * @since x.x.x
	 */
	public function test_invalid_id_is_refused(): void {
		$this->log_in_as( 'editor' );

		$response = $this->request_markup( 0 );

		$this->assertGreaterThanOrEqual( 400, $response->get_status() );
		$this->assertArrayNotHasKey( 'markup', $response->get_data() );
	}
}
