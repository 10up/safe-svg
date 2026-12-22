<?php
/**
 * Tests which users can upload SVGs and how uploads are sanitized.
 *
 * @package safe-svg
 * @since   x.x.x
 */

namespace SafeSvg\Tests\Integration;

/**
 * Covers the upload filters in safe_svg: the allowed types, the file type
 * check, the upload prefilter and the check after the file is written.
 *
 * @since x.x.x
 */
class UploadTest extends SafeSvgTestCase {

	/**
	 * Sideloads a fixture the way core's REST media endpoint does.
	 *
	 * @since x.x.x
	 *
	 * @param string $fixture   File name within tests/Integration/fixtures.
	 * @param string $file_name Name the upload claims. Defaults to the fixture name.
	 * @return array wp_handle_sideload() result.
	 */
	private function sideload( string $fixture, string $file_name = '' ): array {
		return $this->sideload_contents( $this->fixture_contents( $fixture ), '' !== $file_name ? $file_name : $fixture );
	}

	/**
	 * Sideloads the given contents the way core's REST media endpoint does.
	 *
	 * @since x.x.x
	 *
	 * @param string $contents  File contents.
	 * @param string $file_name Name the upload claims.
	 * @return array wp_handle_sideload() result.
	 */
	private function sideload_contents( string $contents, string $file_name ): array {
		$tmp = wp_tempnam( $file_name );
		file_put_contents( $tmp, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$file   = array(
			'name'     => $file_name,
			'type'     => 'image/svg+xml',
			'tmp_name' => $tmp,
			'error'    => 0,
			'size'     => filesize( $tmp ),
		);
		$result = wp_handle_sideload( $file, array( 'test_form' => false ) );

		if ( file_exists( $tmp ) ) {
			unlink( $tmp );
		}

		return $result;
	}

	/**
	 * SVG files in the current uploads directory, which the E2E site shares.
	 *
	 * @since x.x.x
	 *
	 * @return string[] File paths.
	 */
	private function uploaded_svgs(): array {
		return (array) glob( wp_upload_dir()['path'] . '/*.svg*' );
	}

	/**
	 * The clean fixture as one line, the way the sanitizer minifies it.
	 *
	 * @since x.x.x
	 *
	 * @return string Expected markup.
	 */
	private function expected_clean_markup(): string {
		return str_replace( array( "\r", "\n" ), ' ', $this->fixture_contents( 'clean.svg' ) );
	}

	/**
	 * An uploaded SVG is stored without its script elements, event handler
	 * attributes and other disallowed elements.
	 *
	 * @since x.x.x
	 */
	public function test_uploaded_svg_is_sanitized(): void {
		$this->log_in_as( 'administrator' );

		$result = $this->sideload( 'disallowed-content.svg' );

		$this->assertArrayNotHasKey( 'error', $result );
		$this->assertSame( 'image/svg+xml', $result['type'] );
		$this->assertXmlStringEqualsXmlString( $this->expected_clean_markup(), file_get_contents( $result['file'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/**
	 * A file the sanitizer can't parse is refused and nothing is stored.
	 *
	 * @since x.x.x
	 */
	public function test_svg_that_cannot_be_sanitized_is_refused(): void {
		$this->log_in_as( 'administrator' );

		$before = $this->uploaded_svgs();
		$result = $this->sideload( 'invalid-markup.svg' );

		$this->assertArrayHasKey( 'error', $result );
		$this->assertSame( $before, $this->uploaded_svgs() );
	}

	/**
	 * A non-SVG file uploaded with an .svg extension is refused with the
	 * sanitization error instead of raising an uncaught exception.
	 *
	 * @since x.x.x
	 */
	public function test_non_svg_file_with_svg_extension_is_refused(): void {
		$this->log_in_as( 'administrator' );

		$before = $this->uploaded_svgs();
		$result = $this->sideload_contents( '<html><body><script>alert(1)</script></body></html>', 'faux.svg' );

		$this->assertArrayHasKey( 'error', $result );
		$this->assertSame( $before, $this->uploaded_svgs() );
	}

	/**
	 * A user without `upload_files` gets the SVG-specific error and nothing is stored.
	 *
	 * @since x.x.x
	 */
	public function test_user_who_cannot_upload_files_cannot_upload_svg(): void {
		$this->log_in_as( 'contributor' );

		$before = $this->uploaded_svgs();
		$result = $this->sideload( 'clean.svg' );

		$this->assertSame( 'Sorry, you are not allowed to upload SVG files.', $result['error'] );
		$this->assertSame( $before, $this->uploaded_svgs() );
	}

	/**
	 * Once roles are chosen, a user outside them can't upload SVGs even with `upload_files`.
	 *
	 * @since x.x.x
	 */
	public function test_user_outside_the_chosen_roles_cannot_upload_svg(): void {
		$this->set_upload_roles( array( 'editor' ) );
		$this->log_in_as( 'author' );

		$before = $this->uploaded_svgs();
		$result = $this->sideload( 'clean.svg' );

		$this->assertSame( 'Sorry, you are not allowed to upload SVG files.', $result['error'] );
		$this->assertSame( $before, $this->uploaded_svgs() );
	}

	/**
	 * Users who may upload SVGs get the SVG types on the upload screens.
	 *
	 * @since x.x.x
	 */
	public function test_svg_types_are_allowed_for_users_who_can_upload_svgs(): void {
		$this->log_in_as( 'author' );
		do_action( 'load-upload.php' );

		$types = get_allowed_mime_types();
		$this->assertSame( 'image/svg+xml', $types['svg'] ?? null );
		$this->assertSame( 'image/svg+xml', $types['svgz'] ?? null );

		// With roles chosen, the capability saving them grants is what counts.
		$this->set_upload_roles( array( 'editor' ) );
		$this->log_in_as( 'editor' );

		$types = get_allowed_mime_types();
		$this->assertSame( 'image/svg+xml', $types['svg'] ?? null );
	}

	/**
	 * Users who may not upload SVGs don't get the SVG types.
	 *
	 * @since x.x.x
	 */
	public function test_svg_types_are_not_allowed_for_users_who_cannot_upload_svgs(): void {
		$this->log_in_as( 'subscriber' );
		do_action( 'load-upload.php' );

		$types = get_allowed_mime_types();
		$this->assertArrayNotHasKey( 'svg', $types );
		$this->assertArrayNotHasKey( 'svgz', $types );
	}

	/**
	 * Core's file type check recognises .svg and .svgz files for a user who may upload them.
	 *
	 * @since x.x.x
	 */
	public function test_file_type_check_recognises_svg_and_svgz(): void {
		$this->log_in_as( 'administrator' );
		do_action( 'load-upload.php' );

		$svg = wp_check_filetype_and_ext( $this->fixture_path( 'clean.svg' ), 'clean.svg' );
		$this->assertSame( 'svg', $svg['ext'] );
		$this->assertSame( 'image/svg+xml', $svg['type'] );

		$svgz_path = $this->write_upload( gzencode( $this->fixture_contents( 'clean.svg' ) ), 'clean.svgz' );
		$svgz      = wp_check_filetype_and_ext( $svgz_path, 'clean.svgz' );
		$this->assertSame( 'svgz', $svgz['ext'] );
		$this->assertSame( 'image/svg+xml', $svgz['type'] );
	}

	/**
	 * Core's file type check is not told a file is an SVG for a user who may not upload SVGs.
	 *
	 * @since x.x.x
	 */
	public function test_file_type_check_does_not_recognise_svg_for_user_outside_the_roles(): void {
		$this->set_upload_roles( array( 'administrator' ) );
		$this->log_in_as( 'editor' );
		do_action( 'load-upload.php' );

		$svg = wp_check_filetype_and_ext( $this->fixture_path( 'clean.svg' ), 'clean.svg' );
		$this->assertFalse( $svg['ext'] );
		$this->assertFalse( $svg['type'] );

		$svgz_path = $this->write_upload( gzencode( $this->fixture_contents( 'clean.svg' ) ), 'clean.svgz' );
		$svgz      = wp_check_filetype_and_ext( $svgz_path, 'clean.svgz' );
		$this->assertFalse( $svgz['ext'] );
		$this->assertFalse( $svgz['type'] );
	}

	/**
	 * An SVG written into place without the upload prefilters, as some media
	 * replacement plugins do, is sanitized once core reports the upload.
	 *
	 * @since x.x.x
	 */
	public function test_svg_written_without_the_prefilters_is_sanitized(): void {
		$path   = $this->write_upload( $this->fixture_contents( 'disallowed-content.svg' ), 'replaced.svg' );
		$upload = array(
			'file' => $path,
			'url'  => 'https://example.org/wp-content/uploads/replaced.svg',
			'type' => 'image/svg+xml',
		);

		$this->assertSame( $upload, apply_filters( 'wp_handle_upload', $upload, 'upload' ) );
		$this->assertXmlStringEqualsXmlString( $this->expected_clean_markup(), file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		// Typed by extension only, as some writers report a generic type.
		file_put_contents( $path, $this->fixture_contents( 'disallowed-content.svg' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$upload['type'] = 'application/octet-stream';
		apply_filters( 'wp_handle_upload', $upload, 'upload' );
		$this->assertXmlStringEqualsXmlString( $this->expected_clean_markup(), file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/**
	 * An SVG written into place that can't be sanitized is removed, not left in place.
	 *
	 * @since x.x.x
	 */
	public function test_svg_written_without_the_prefilters_that_cannot_be_sanitized_is_removed(): void {
		$path = $this->write_upload( $this->fixture_contents( 'invalid-markup.svg' ), 'invalid.svg' );

		$result = apply_filters(
			'wp_handle_upload',
			array(
				'file' => $path,
				'url'  => 'https://example.org/wp-content/uploads/invalid.svg',
				'type' => 'image/svg+xml',
			),
			'upload'
		);

		$this->assertArrayHasKey( 'error', $result );
		$this->assertFileDoesNotExist( $path );
	}

	/**
	 * Other uploads, and uploads that already failed, are passed through untouched.
	 *
	 * @since x.x.x
	 */
	public function test_other_uploads_are_left_alone(): void {
		// SVG markup, but not an SVG by type or extension.
		$path   = $this->write_upload( $this->fixture_contents( 'disallowed-content.svg' ), 'image.png' );
		$upload = array(
			'file' => $path,
			'url'  => 'https://example.org/wp-content/uploads/image.png',
			'type' => 'image/png',
		);

		$this->assertSame( $upload, apply_filters( 'wp_handle_upload', $upload, 'upload' ) );
		$this->assertStringEqualsFile( $path, $this->fixture_contents( 'disallowed-content.svg' ) );

		$failed = array( 'error' => 'Upload failed.' );
		$this->assertSame( $failed, apply_filters( 'wp_handle_upload', $failed, 'upload' ) );
	}

	/**
	 * An uploaded .svgz file is sanitized and stored gzipped, as it was uploaded.
	 *
	 * @since x.x.x
	 */
	public function test_uploaded_svgz_is_sanitized_and_stays_gzipped(): void {
		$this->log_in_as( 'administrator' );

		$result = $this->sideload_contents( gzencode( $this->fixture_contents( 'disallowed-content.svg' ) ), 'compressed.svgz' );

		$this->assertArrayNotHasKey( 'error', $result );
		$stored = (string) file_get_contents( $result['file'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertTrue( \SafeSvg\Svg_Sanitizer::is_gzipped( $stored ), 'An .svgz upload is stored gzipped.' );
		$this->assertXmlStringEqualsXmlString( $this->expected_clean_markup(), gzdecode( $stored ) );
	}

	/**
	 * External references are kept by default and removed from uploads when the
	 * site turns on `safe_svg_remove_remote_references`.
	 *
	 * @since x.x.x
	 */
	public function test_external_references_are_removed_when_the_site_removes_them(): void {
		$this->log_in_as( 'administrator' );
		$markup = '<svg xmlns="http://www.w3.org/2000/svg"><image href="https://example.org/image.png" width="10" height="10"/><rect width="10" height="10"/></svg>';

		$kept = $this->sideload_contents( $markup, 'kept.svg' );
		$this->assertStringContainsString( 'https://example.org/image.png', (string) file_get_contents( $kept['file'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		add_filter( 'safe_svg_remove_remote_references', '__return_true' );

		$removed  = $this->sideload_contents( $markup, 'removed.svg' );
		$contents = (string) file_get_contents( $removed['file'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertStringNotContainsString( 'example.org', $contents );
		$this->assertStringContainsString( '<rect', $contents );
	}

	/**
	 * SVG types are only added on the screens that upload media, not site-wide.
	 *
	 * @since x.x.x
	 */
	public function test_svg_types_are_not_allowed_outside_the_upload_screens(): void {
		$this->log_in_as( 'administrator' );

		$this->assertArrayNotHasKey( 'svg', get_allowed_mime_types() );
	}
}
