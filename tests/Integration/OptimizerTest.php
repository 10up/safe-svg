<?php
/**
 * Tests the optimizer's AJAX handler.
 *
 * @package safe-svg
 * @since   x.x.x
 */

namespace SafeSvg\Tests\Integration;

use SafeSVG\Optimizer;
use WP_Ajax_UnitTestCase;
use WPAjaxDieContinueException;
use WPAjaxDieStopException;

/**
 * Covers the safe_svg_optimize AJAX action, which overwrites an SVG with the
 * optimized markup the browser sends.
 *
 * @since x.x.x
 */
class OptimizerTest extends WP_Ajax_UnitTestCase {

	/**
	 * Optimized markup the browser would send, with an external reference.
	 *
	 * @var string
	 */
	const OPTIMIZED = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><image href="https://example.org/image.png" width="10" height="10"/><rect width="10" height="10"/></svg>';

	/**
	 * Original file contents, to tell an untouched file from a rewritten one.
	 *
	 * @var string
	 */
	const ORIGINAL = 'original-contents';

	/**
	 * Turns the optimizer on.
	 *
	 * @since x.x.x
	 */
	public function set_up() {
		parent::set_up();

		add_filter( 'safe_svg_optimizer_enabled', '__return_true' );
	}

	/**
	 * Clears the request and the files the test wrote.
	 *
	 * @since x.x.x
	 */
	public function tear_down() {
		unset( $_GET['optimized_svg'], $_GET['svg_nonce'], $_REQUEST['svg_nonce'] );
		$this->remove_added_uploads();

		foreach ( wp_roles()->role_objects as $role ) {
			$role->remove_cap( 'safe_svg_upload_svg' );
		}

		parent::tear_down();
	}

	/**
	 * Creates an attachment holding the original contents.
	 *
	 * @since x.x.x
	 *
	 * @param string $extension File extension.
	 * @param string $mime      Stored mime type.
	 * @param int    $author    Attachment author. Defaults to the current user.
	 * @return int Attachment ID.
	 */
	private function create_attachment( string $extension = 'svg', string $mime = 'image/svg+xml', int $author = 0 ): int {
		$uploads = wp_upload_dir();
		wp_mkdir_p( $uploads['path'] );
		$path = $uploads['path'] . '/' . wp_unique_filename( $uploads['path'], 'optimized.' . $extension );
		file_put_contents( $path, self::ORIGINAL ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		return self::factory()->attachment->create_object(
			array(
				'file'           => $path,
				'post_mime_type' => $mime,
				'post_author'    => $author ? $author : get_current_user_id(),
			)
		);
	}

	/**
	 * Sends the optimized markup for an attachment, as the admin script does.
	 *
	 * @since x.x.x
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $nonce         Nonce to send. Defaults to a valid one.
	 * @param string $markup        Optimized markup to send. Defaults to valid SVG markup.
	 * @return string The attached file's contents afterwards.
	 */
	private function optimize( int $attachment_id, string $nonce = '', string $markup = self::OPTIMIZED ): string {
		// Hooks the AJAX action only if the optimizer is on at init.
		( new Optimizer() )->init();

		/*
		 * filter_input() can't see $_GET under the CLI, so the handler never gets
		 * the svg_id or svg_url the admin script sends. It falls back to looking the
		 * ID up from the URL, which core lets a filter answer.
		 */
		add_filter(
			'attachment_url_to_postid',
			static function () use ( $attachment_id ) {
				return $attachment_id;
			}
		);

		/*
		 * That lookup is handed null instead of the URL, which PHP 8.1+ reports as
		 * deprecated inside core's attachment_url_to_postid(). A browser request
		 * always sends svg_url, so ignore those notices and pass every other error on.
		 */
		$previous = set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			static function ( $errno, $errstr, $errfile = '', ...$rest ) use ( &$previous ) {
				if (
					E_DEPRECATED === $errno
					&& false !== strpos( $errstr, 'Passing null to parameter' )
					&& '/wp-includes/media.php' === substr( $errfile, -22 )
				) {
					return true;
				}

				return $previous ? $previous( $errno, $errstr, $errfile, ...$rest ) : false;
			}
		);

		$_GET['optimized_svg'] = $markup;
		$_GET['svg_nonce']     = '' !== $nonce ? $nonce : wp_create_nonce( 'safe-svg-optimizer' );
		$_REQUEST['svg_nonce'] = $_GET['svg_nonce'];

		try {
			$this->_handleAjax( 'safe_svg_optimize' );
		} catch ( WPAjaxDieContinueException | WPAjaxDieStopException $e ) {
			unset( $e ); // The handler ends with wp_die() once the file is written.
		} finally {
			restore_error_handler();
		}

		return (string) file_get_contents( get_attached_file( $attachment_id ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/**
	 * An SVG is rewritten with the sanitized, optimized markup.
	 *
	 * @since x.x.x
	 */
	public function test_svg_is_rewritten(): void {
		$this->_setRole( 'administrator' );

		$this->assertStringContainsString( '<rect', $this->optimize( $this->create_attachment() ) );
	}

	/**
	 * The site's setting for external references applies to the optimized markup.
	 *
	 * @since x.x.x
	 */
	public function test_external_references_are_removed_when_the_site_removes_them(): void {
		$this->_setRole( 'administrator' );
		add_filter( 'safe_svg_remove_remote_references', '__return_true' );

		$contents = $this->optimize( $this->create_attachment() );

		$this->assertStringContainsString( '<rect', $contents );
		$this->assertStringNotContainsString( 'example.org', $contents );
	}

	/**
	 * A user outside the SVG upload roles can't write SVG markup, even to a file they can edit.
	 *
	 * @since x.x.x
	 */
	public function test_user_outside_the_upload_roles_cannot_rewrite_svg(): void {
		update_option( 'safe_svg_upload_roles', array( 'administrator' ) );
		$this->_setRole( 'editor' );

		$this->assertSame( self::ORIGINAL, $this->optimize( $this->create_attachment() ) );
	}

	/**
	 * Optimized markup without an SVG root never overwrites the attachment.
	 *
	 * @since x.x.x
	 */
	public function test_markup_without_an_svg_root_is_not_rewritten(): void {
		$this->_setRole( 'administrator' );
		$markup = (string) file_get_contents( __DIR__ . '/fixtures/nonSvgTestOne.svg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		$this->assertSame( self::ORIGINAL, $this->optimize( $this->create_attachment(), '', $markup ) );
	}

	/**
	 * An attachment stored as another type is never overwritten, even with an .svg file.
	 *
	 * @since x.x.x
	 */
	public function test_non_svg_attachment_is_not_rewritten(): void {
		$this->_setRole( 'administrator' );

		$this->assertSame( self::ORIGINAL, $this->optimize( $this->create_attachment( 'svg', 'image/png' ) ) );
	}

	/**
	 * An SVG mime type on a file with another extension is not trusted.
	 *
	 * @since x.x.x
	 */
	public function test_svg_mime_type_on_another_file_type_is_not_rewritten(): void {
		$this->_setRole( 'administrator' );

		$this->assertSame( self::ORIGINAL, $this->optimize( $this->create_attachment( 'png' ) ) );
	}

	/**
	 * A gzipped .svgz file is not overwritten with plain XML.
	 *
	 * @since x.x.x
	 */
	public function test_svgz_is_not_rewritten(): void {
		$this->_setRole( 'administrator' );

		$this->assertSame( self::ORIGINAL, $this->optimize( $this->create_attachment( 'svgz' ) ) );
	}

	/**
	 * A request without a valid nonce doesn't rewrite the file.
	 *
	 * @since x.x.x
	 */
	public function test_request_without_a_valid_nonce_is_refused(): void {
		$this->_setRole( 'administrator' );

		$this->assertSame( self::ORIGINAL, $this->optimize( $this->create_attachment(), 'not-a-nonce' ) );
	}

	/**
	 * A user who may upload SVGs but can't edit this attachment doesn't rewrite it.
	 *
	 * @since x.x.x
	 */
	public function test_user_who_cannot_edit_the_attachment_cannot_rewrite_it(): void {
		$owner         = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$attachment_id = $this->create_attachment( 'svg', 'image/svg+xml', $owner );
		$this->_setRole( 'author' );

		$this->assertSame( self::ORIGINAL, $this->optimize( $attachment_id ) );
	}

	/**
	 * The optimizer stays off while the allowlists are filtered, because it doesn't
	 * honour those changes.
	 *
	 * @since x.x.x
	 */
	public function test_optimizer_is_off_while_the_allowlists_are_filtered(): void {
		$this->_setRole( 'administrator' );
		add_filter(
			'svg_allowed_tags',
			static function ( $tags ) {
				return $tags;
			}
		);

		$this->assertSame( self::ORIGINAL, $this->optimize( $this->create_attachment() ) );
	}
}
