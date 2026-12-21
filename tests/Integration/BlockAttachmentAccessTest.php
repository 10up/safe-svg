<?php
/**
 * Tests that the Safe SVG block only shows attachments its editor may read.
 *
 * @package safe-svg
 * @since   x.x.x
 */

namespace SafeSvg\Tests\Integration;

use WP_Error;
use WP_REST_Block_Renderer_Controller;
use WP_REST_Request;

/**
 * Covers dropping unreadable attachment IDs from saved posts and from block
 * renderer requests.
 *
 * @since x.x.x
 */
class BlockAttachmentAccessTest extends SafeSvgTestCase {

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
	 * Block markup for an attachment.
	 *
	 * @since x.x.x
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string Serialized block.
	 */
	private function block( int $attachment_id ): string {
		return '<!-- wp:safe-svg/svg-icon {"imageID":' . $attachment_id . '} /-->';
	}

	/**
	 * Saves a post as the current user and returns its stored content.
	 *
	 * The content is slashed, as it is on every path into wp_insert_post().
	 *
	 * @since x.x.x
	 *
	 * @param string $content Post content.
	 * @return string Stored post content.
	 */
	private function save( string $content ): string {
		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_title'   => 'SVG block',
					'post_content' => $content,
					'post_status'  => 'draft',
				)
			)
		);

		return get_post( $post_id )->post_content;
	}

	/**
	 * Runs core's pre-callback filter for a block renderer request.
	 *
	 * @since x.x.x
	 *
	 * @param WP_REST_Request $request  Request.
	 * @param mixed           $response Response so far.
	 * @param bool            $renderer Whether the handler is core's block renderer.
	 * @return mixed Filtered response.
	 */
	private function before_callbacks( WP_REST_Request $request, $response = null, bool $renderer = true ) {
		$handler = array(
			'callback' => $renderer ? array( new WP_REST_Block_Renderer_Controller(), 'get_item' ) : '__return_empty_string',
		);

		return apply_filters( 'rest_request_before_callbacks', $response, $handler, $request );
	}

	/**
	 * A block renderer request for a block with the given attributes.
	 *
	 * @since x.x.x
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $name       Block name.
	 * @return WP_REST_Request Request.
	 */
	private function renderer_request( array $attributes, string $name = 'safe-svg/svg-icon' ): WP_REST_Request {
		$request = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/' . $name );
		$request->set_param( 'name', $name );
		$request->set_param( 'attributes', $attributes );

		return $request;
	}

	/**
	 * An attachment the saving user can't read is dropped from the saved block.
	 *
	 * @since x.x.x
	 */
	public function test_save_drops_attachment_the_user_cannot_read(): void {
		$attachment_id = $this->create_private_svg_attachment();
		$this->log_in_as( 'author' );

		$this->assertSame( $this->block( 0 ), $this->save( $this->block( $attachment_id ) ) );
	}

	/**
	 * An unreadable attachment is dropped whatever whitespace the delimiter uses.
	 *
	 * @since x.x.x
	 *
	 * @dataProvider data_nonstandard_delimiters
	 *
	 * @param string $markup Block markup with a %s placeholder for the attributes.
	 */
	public function test_save_drops_attachment_with_nonstandard_delimiter( string $markup ): void {
		$attachment_id = $this->create_private_svg_attachment();

		// KSES re-serializes blocks and normalizes the delimiter, so only a user
		// with unfiltered_html reaches the filter with the original markup. The
		// capability is added before logging in, so kses_init() sees it.
		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		get_user_by( 'id', $user_id )->add_cap( 'unfiltered_html' );
		wp_set_current_user( $user_id );

		$content = sprintf( $markup, '{"imageID":' . $attachment_id . '}' );

		$this->assertSame( $this->block( 0 ), $this->save( $content ) );
	}

	/**
	 * Data provider for test_save_drops_attachment_with_nonstandard_delimiter.
	 *
	 * @since x.x.x
	 *
	 * @return array[] Data provider.
	 */
	public static function data_nonstandard_delimiters(): array {
		return array(
			'tab after comment opener' => array( "<!--\twp:safe-svg/svg-icon %s /-->" ),
			'two spaces after opener'  => array( '<!--  wp:safe-svg/svg-icon %s /-->' ),
			'newline after opener'     => array( "<!--\nwp:safe-svg/svg-icon %s /-->" ),
			'tab after block name'     => array( "<!-- wp:safe-svg/svg-icon\t%s /-->" ),
		);
	}

	/**
	 * An attachment the saving user can read is kept.
	 *
	 * @since x.x.x
	 */
	public function test_save_keeps_attachment_the_user_can_read(): void {
		$attachment_id = $this->create_svg_attachment( 'clean.svg' );
		$this->log_in_as( 'author' );

		$this->assertSame( $this->block( $attachment_id ), $this->save( $this->block( $attachment_id ) ) );
	}

	/**
	 * An unreadable attachment nested inside another block is still dropped.
	 *
	 * @since x.x.x
	 */
	public function test_save_drops_unreadable_attachment_inside_inner_blocks(): void {
		$attachment_id = $this->create_private_svg_attachment();
		$this->log_in_as( 'author' );

		$saved = $this->save( '<!-- wp:group --><div class="wp-block-group">' . $this->block( $attachment_id ) . '</div><!-- /wp:group -->' );

		$this->assertSame( '<!-- wp:group --><div class="wp-block-group">' . $this->block( 0 ) . '</div><!-- /wp:group -->', $saved );
	}

	/**
	 * Other blocks, and classic content between blocks, are left as they were.
	 *
	 * @since x.x.x
	 */
	public function test_save_leaves_other_blocks_and_classic_content_alone(): void {
		$readable   = $this->create_svg_attachment( 'clean.svg' );
		$unreadable = $this->create_private_svg_attachment();
		$this->log_in_as( 'author' );

		$content = "<p>Classic.</p>\n\n" . $this->block( $readable ) . "\n\n" . '<!-- wp:image {"imageID":' . $unreadable . '} /-->';

		$this->assertSame( $content, $this->save( $content ) );
	}

	/**
	 * Classic content survives when a reference is dropped and the post is re-serialized.
	 *
	 * @since x.x.x
	 */
	public function test_save_keeps_classic_content_when_dropping_a_reference(): void {
		$attachment_id = $this->create_private_svg_attachment();
		$this->log_in_as( 'author' );

		$saved = $this->save( "<p>Classic.</p>\n\n" . $this->block( $attachment_id ) );

		$this->assertSame( "<p>Classic.</p>\n\n" . $this->block( 0 ), $saved );
	}

	/**
	 * A save without a user, such as an import, cron or WP-CLI, keeps every reference.
	 *
	 * Every capability check would fail for them, stripping references that were
	 * perfectly valid.
	 *
	 * @since x.x.x
	 */
	public function test_save_without_a_user_keeps_references(): void {
		$attachment_id = $this->create_private_svg_attachment();
		wp_set_current_user( 0 );

		$this->assertSame( $this->block( $attachment_id ), $this->save( $this->block( $attachment_id ) ) );
	}

	/**
	 * Content without the block is stored as it was.
	 *
	 * @since x.x.x
	 */
	public function test_save_leaves_content_without_the_block_alone(): void {
		$this->log_in_as( 'author' );

		$this->assertSame( '<p>Nothing here.</p>', $this->save( '<p>Nothing here.</p>' ) );
	}

	/**
	 * The block renderer renders nothing for an attachment the requesting user can't read.
	 *
	 * @since x.x.x
	 */
	public function test_block_renderer_renders_nothing_for_unreadable_attachment(): void {
		$attachment_id = $this->create_private_svg_attachment();
		$this->log_in_as( 'author' );

		$request = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/safe-svg/svg-icon' );
		$request->set_param( 'context', 'edit' );
		$request->set_param( 'attributes', array( 'imageID' => $attachment_id ) );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '', $response->get_data()['rendered'] );
	}

	/**
	 * The block renderer renders an attachment the requesting user can read.
	 *
	 * @since x.x.x
	 */
	public function test_block_renderer_renders_readable_attachment(): void {
		$attachment_id = $this->create_svg_attachment( 'clean.svg' );
		$this->log_in_as( 'author' );

		$request = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/safe-svg/svg-icon' );
		$request->set_param( 'context', 'edit' );
		$request->set_param( 'attributes', array( 'imageID' => $attachment_id ) );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( '<svg', $response->get_data()['rendered'] );
	}

	/**
	 * An unreadable attachment ID given as a string is dropped too.
	 *
	 * @since x.x.x
	 */
	public function test_block_renderer_drops_unreadable_string_id(): void {
		$attachment_id = $this->create_private_svg_attachment();
		$this->log_in_as( 'author' );
		$request = $this->renderer_request( array( 'imageID' => (string) $attachment_id ) );

		// The response itself is passed through; only the request changes.
		$this->assertNull( $this->before_callbacks( $request ) );
		$this->assertSame( array( 'imageID' => 0 ), $request['attributes'] );
	}

	/**
	 * Requests for other blocks are left alone.
	 *
	 * @since x.x.x
	 */
	public function test_block_renderer_requests_for_other_blocks_are_left_alone(): void {
		$attachment_id = $this->create_private_svg_attachment();
		$this->log_in_as( 'author' );
		$request = $this->renderer_request( array( 'imageID' => $attachment_id ), 'core/archives' );

		$this->before_callbacks( $request );

		$this->assertSame( array( 'imageID' => $attachment_id ), $request['attributes'] );
	}

	/**
	 * Routes other than the block renderer are left alone.
	 *
	 * This is what keeps the front end, and the REST responses that render post
	 * content for headless sites, rendering saved blocks as normal.
	 *
	 * @since x.x.x
	 */
	public function test_other_routes_are_left_alone(): void {
		$attachment_id = $this->create_private_svg_attachment();
		$this->log_in_as( 'author' );
		$request = $this->renderer_request( array( 'imageID' => $attachment_id ) );

		$this->before_callbacks( $request, null, false );

		$this->assertSame( array( 'imageID' => $attachment_id ), $request['attributes'] );
	}

	/**
	 * A request another filter already refused is passed through untouched.
	 *
	 * @since x.x.x
	 */
	public function test_request_already_refused_is_left_alone(): void {
		$attachment_id = $this->create_private_svg_attachment();
		$this->log_in_as( 'author' );
		$request = $this->renderer_request( array( 'imageID' => $attachment_id ) );
		$error   = new WP_Error( 'refused', 'Refused.' );

		$this->assertSame( $error, $this->before_callbacks( $request, $error ) );
		$this->assertSame( array( 'imageID' => $attachment_id ), $request['attributes'] );
	}

	/**
	 * A request without an image is left alone, and the response is passed through.
	 *
	 * @since x.x.x
	 */
	public function test_request_without_an_image_is_left_alone(): void {
		$this->log_in_as( 'author' );
		$request = $this->renderer_request( array( 'href' => 'https://example.com' ) );

		$this->assertNull( $this->before_callbacks( $request ) );
		$this->assertSame( array( 'href' => 'https://example.com' ), $request['attributes'] );
	}
}
