<?php
/**
 * Tests the metadata WordPress stores for SVG attachments.
 *
 * @package safe-svg
 * @since   x.x.x
 */

namespace SafeSvg\Tests\Integration;

/**
 * Covers the attachment metadata filters in safe_svg.
 *
 * @since x.x.x
 */
class MetadataTest extends SafeSvgTestCase {

	/**
	 * Sizes registered without dimensions are skipped, while sizes that set
	 * only one dimension are kept.
	 *
	 * @since x.x.x
	 */
	public function test_sizes_without_dimensions_are_skipped(): void {
		add_image_size( 'safe_svg_zero_size', 0, 0, false );
		add_image_size( 'safe_svg_width_only', 768, 0, false );

		try {
			$attachment_id = $this->create_svg_attachment( 'clean.svg' );
			$metadata      = wp_get_attachment_metadata( $attachment_id );

			$this->assertArrayNotHasKey( 'safe_svg_zero_size', $metadata['sizes'] );
			$this->assertArrayHasKey( 'safe_svg_width_only', $metadata['sizes'] );
			$this->assertSame( 768, $metadata['sizes']['safe_svg_width_only']['width'] );
			$this->assertSame( 0, $metadata['sizes']['safe_svg_width_only']['height'] );
		} finally {
			remove_image_size( 'safe_svg_zero_size' );
			remove_image_size( 'safe_svg_width_only' );
		}
	}
}