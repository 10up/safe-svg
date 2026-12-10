<?php
/**
 * Tests the sizes WordPress reports for SVG attachments.
 *
 * @package safe-svg
 * @since   x.x.x
 */

namespace SafeSvg\Tests\Integration;

/**
 * Covers the image source, media library and featured image filters in safe_svg.
 *
 * @since x.x.x
 */
class MediaDisplayTest extends SafeSvgTestCase {

	/**
	 * Image sources use the SVG's own dimensions, whatever size is asked for.
	 *
	 * @since x.x.x
	 */
	public function test_image_src_uses_the_svg_dimensions(): void {
		$attachment_id = $this->create_svg_attachment( 'clean.svg' );

		$thumbnail = wp_get_attachment_image_src( $attachment_id, 'thumbnail' );
		$this->assertSame( array( 600, 600 ), array_map( 'intval', array( $thumbnail[1], $thumbnail[2] ) ) );

		$custom = wp_get_attachment_image_src( $attachment_id, array( 500, 500 ) );
		$this->assertSame( array( 600, 600 ), array_map( 'intval', array( $custom[1], $custom[2] ) ) );
	}

	/**
	 * An SVG with no width, height or viewBox is given a 100 by 100 default.
	 *
	 * @since x.x.x
	 */
	public function test_image_src_falls_back_to_a_default_size(): void {
		$attachment_id = $this->create_svg_attachment( 'no-dimensions.svg' );

		$image = wp_get_attachment_image_src( $attachment_id, 'thumbnail' );

		$this->assertSame( array( 100, 100 ), array( $image[1], $image[2] ) );
	}

	/**
	 * The media library gets the SVG's dimensions for its preview, even without
	 * stored metadata to take them from.
	 *
	 * @since x.x.x
	 */
	public function test_media_library_preview_has_the_svg_dimensions(): void {
		$attachment_id = self::factory()->attachment->create_object(
			array(
				'file'           => $this->write_upload( $this->fixture_contents( 'clean.svg' ), 'clean.svg' ),
				'post_mime_type' => 'image/svg+xml',
			)
		);

		$response = wp_prepare_attachment_for_js( $attachment_id );

		$this->assertSame( 600, intval( $response['width'] ) );
		$this->assertSame( 600, intval( $response['height'] ) );
	}

	/**
	 * An SVG featured image is wrapped so the admin stylesheet can size it; other images are not.
	 *
	 * @since x.x.x
	 */
	public function test_featured_image_box_wraps_svg_thumbnails(): void {
		$post_id = self::factory()->post->create();
		$svg_id  = $this->create_svg_attachment( 'clean.svg' );

		$this->assertSame( '<span class="svg">test</span>', apply_filters( 'admin_post_thumbnail_html', 'test', $post_id, $svg_id ) );
		$this->assertSame( 'test', apply_filters( 'admin_post_thumbnail_html', 'test', $post_id, null ) );
	}
}
