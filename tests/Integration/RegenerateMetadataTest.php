<?php
/**
 * Tests regenerating the metadata for SVG attachments.
 *
 * @package safe-svg
 * @since   x.x.x
 */

namespace SafeSvg\Tests\Integration;

use SafeSvg\safe_svg;

/**
 * Covers safe_svg::regenerate_metadata(), which the WP-CLI command uses.
 *
 * @since x.x.x
 */
class RegenerateMetadataTest extends SafeSvgTestCase {

	/**
	 * The plugin instance under test.
	 *
	 * @since x.x.x
	 *
	 * @var safe_svg
	 */
	private $plugin;

	/**
	 * Starts each test with a plugin instance.
	 *
	 * @since x.x.x
	 */
	public function set_up() {
		parent::set_up();

		$this->plugin = new safe_svg();
	}

	/**
	 * An attachment that is not an SVG is skipped.
	 *
	 * @since x.x.x
	 */
	public function test_non_svg_attachment_is_skipped(): void {
		$file          = wp_upload_dir()['path'] . '/photo.jpg';
		$attachment_id = self::factory()->attachment->create_object(
			array(
				'file'           => $file,
				'post_mime_type' => 'image/jpeg',
			)
		);

		$this->assertFalse( $this->plugin->regenerate_metadata( $attachment_id ) );
	}

	/**
	 * An attachment whose file is missing is skipped.
	 *
	 * @since x.x.x
	 */
	public function test_attachment_with_missing_file_is_skipped(): void {
		$file          = wp_upload_dir()['path'] . '/not-on-disk.svg';
		$attachment_id = self::factory()->attachment->create_object(
			array(
				'file'           => $file,
				'post_mime_type' => 'image/svg+xml',
			)
		);

		$this->assertFalse( $this->plugin->regenerate_metadata( $attachment_id ) );
	}

	/**
	 * A malformed SVG is skipped and its existing metadata is left alone.
	 *
	 * @since x.x.x
	 */
	public function test_malformed_svg_keeps_its_metadata(): void {
		$attachment_id = $this->create_svg_attachment( 'invalid-markup.svg' );
		$metadata      = $this->stale_metadata();

		wp_update_attachment_metadata( $attachment_id, $metadata );

		$this->assertFalse( $this->plugin->regenerate_metadata( $attachment_id ) );
		$this->assertSame( $metadata, wp_get_attachment_metadata( $attachment_id ) );
	}

	/**
	 * An SVG with no dimensions is skipped and its existing metadata is left alone.
	 *
	 * @since x.x.x
	 */
	public function test_svg_without_dimensions_keeps_its_metadata(): void {
		$attachment_id = $this->create_svg_attachment( 'no-dimensions.svg' );
		$metadata      = array(
			'file'  => '2000/01/old.svg',
			'sizes' => array(
				'old-size' => array(
					'width'  => 10,
					'height' => 20,
					'file'   => 'old.svg',
				),
			),
		);

		wp_update_attachment_metadata( $attachment_id, $metadata );

		$this->assertFalse( $this->plugin->regenerate_metadata( $attachment_id ) );
		$this->assertSame( $metadata, wp_get_attachment_metadata( $attachment_id ) );
	}

	/**
	 * A valid SVG gets metadata rebuilt from the current image sizes.
	 *
	 * @since x.x.x
	 */
	public function test_valid_svg_metadata_is_regenerated(): void {
		$attachment_id = $this->create_svg_attachment( 'clean.svg' );

		wp_update_attachment_metadata( $attachment_id, $this->stale_metadata( 600, 600 ) );
		add_image_size( 'safe-svg-test-size', 321, 123, true );

		try {
			$metadata = $this->plugin->regenerate_metadata( $attachment_id );
		} finally {
			remove_image_size( 'safe-svg-test-size' );
		}

		$this->assertIsArray( $metadata );
		$this->assertSame( 600, $metadata['width'] );
		$this->assertSame( 600, $metadata['height'] );
		$this->assertArrayHasKey( 'safe-svg-test-size', $metadata['sizes'] );
		$this->assertSame( 321, $metadata['sizes']['safe-svg-test-size']['width'] );
		$this->assertSame( 123, $metadata['sizes']['safe-svg-test-size']['height'] );
		$this->assertSame( $metadata, wp_get_attachment_metadata( $attachment_id ) );
	}

	/**
	 * Metadata from before the theme changed.
	 *
	 * @since x.x.x
	 *
	 * @param int $width  Stored width.
	 * @param int $height Stored height.
	 * @return array Stale attachment metadata.
	 */
	private function stale_metadata( int $width = 10, int $height = 20 ): array {
		return array(
			'width'  => $width,
			'height' => $height,
			'file'   => '2000/01/old.svg',
			'sizes'  => array(
				'old-size' => array(
					'width'  => 10,
					'height' => 20,
					'file'   => 'old.svg',
				),
			),
		);
	}
}