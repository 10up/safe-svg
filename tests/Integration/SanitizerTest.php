<?php
/**
 * Tests reading sanitized markup from SVG attachments.
 *
 * @package safe-svg
 * @since   x.x.x
 */

namespace SafeSvg\Tests\Integration;

use SafeSvg\Svg_Sanitizer;
use WP_Error;

/**
 * Covers Svg_Sanitizer: the attachment checks, gzip handling and the markup cache.
 *
 * @since x.x.x
 */
class SanitizerTest extends SafeSvgTestCase {

	/**
	 * Markup the sanitizer keeps as it is.
	 *
	 * @var string
	 */
	const RECT = '<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>';

	/**
	 * Creates an SVG attachment large enough for its markup to be cached.
	 *
	 * @since x.x.x
	 *
	 * @param string $contents File contents, padded past the cache threshold.
	 * @return int Attachment ID.
	 */
	private function create_large_attachment( string $contents ): int {
		$padding = Svg_Sanitizer::CACHE_MIN_FILESIZE - strlen( $contents );

		if ( $padding > 0 ) {
			$contents .= str_repeat( '<!-- pad -->', (int) ceil( $padding / 12 ) );
		}

		return $this->create_attachment( $this->write_upload( $contents, 'large.svg' ) );
	}

	/**
	 * Stores a cache entry for an attachment.
	 *
	 * @since x.x.x
	 *
	 * @param int   $attachment_id Attachment ID.
	 * @param array $overrides     Entry fields to replace.
	 */
	private function store_cache_entry( int $attachment_id, array $overrides = array() ): void {
		$path = get_attached_file( $attachment_id );

		update_post_meta(
			$attachment_id,
			Svg_Sanitizer::CACHE_META_KEY,
			array_merge(
				array(
					'markup'    => '<svg data-from-cache="1"></svg>',
					'mtime'     => filemtime( $path ),
					'size'      => filesize( $path ),
					'signature' => Svg_Sanitizer::cache_signature(),
				),
				$overrides
			)
		);
	}

	/**
	 * A valid SVG attachment is returned as markup.
	 *
	 * @since x.x.x
	 */
	public function test_svg_attachment_is_returned_as_markup(): void {
		$markup = Svg_Sanitizer::from_attachment( $this->create_svg_attachment( 'clean.svg' ) );

		$this->assertIsString( $markup );
		$this->assertStringContainsString( '<svg', $markup );
	}

	/**
	 * A file stored without being sanitized loses its script elements and event handler attributes.
	 *
	 * @since x.x.x
	 */
	public function test_file_stored_without_sanitizing_is_sanitized_on_read(): void {
		$markup = Svg_Sanitizer::from_attachment( $this->create_svg_attachment( 'disallowed-content.svg' ) );

		$this->assertIsString( $markup );
		$this->assertStringNotContainsString( '<script', strtolower( $markup ) );
		$this->assertStringNotContainsString( 'onload=', strtolower( $markup ) );
		$this->assertStringContainsString( '<svg', $markup );
	}

	/**
	 * A post that isn't an attachment, or no post at all, is refused.
	 *
	 * @since x.x.x
	 */
	public function test_non_attachment_is_refused(): void {
		$result = Svg_Sanitizer::from_attachment( self::factory()->post->create() );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'safe_svg_invalid_attachment', $result->get_error_code() );

		$result = Svg_Sanitizer::from_attachment( 0 );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'safe_svg_invalid_attachment', $result->get_error_code() );
	}

	/**
	 * An attachment stored as another type is refused, even with an .svg file.
	 *
	 * @since x.x.x
	 */
	public function test_non_svg_attachment_is_refused(): void {
		$path = $this->write_upload( $this->fixture_contents( 'clean.svg' ), 'image.svg' );

		$result = Svg_Sanitizer::from_attachment( $this->create_attachment( $path, 'image/png' ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'safe_svg_not_svg', $result->get_error_code() );
	}

	/**
	 * An attachment whose file is gone is refused.
	 *
	 * @since x.x.x
	 */
	public function test_attachment_with_missing_file_is_refused(): void {
		$attachment_id = $this->create_svg_attachment( 'clean.svg' );
		unlink( get_attached_file( $attachment_id ) );

		$result = Svg_Sanitizer::from_attachment( $attachment_id );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'safe_svg_unreadable', $result->get_error_code() );
	}

	/**
	 * An attachment stored as an SVG whose file has another extension is refused.
	 *
	 * The stored mime type isn't always the file's: XML-RPC uploads set it from the request.
	 *
	 * @since x.x.x
	 */
	public function test_svg_mime_type_on_another_file_type_is_refused(): void {
		$path = $this->write_upload( $this->fixture_contents( 'clean.svg' ), 'image.png' );

		$result = Svg_Sanitizer::from_attachment( $this->create_attachment( $path ) );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'safe_svg_not_svg', $result->get_error_code() );
	}

	/**
	 * An upper-case extension is still an SVG.
	 *
	 * @since x.x.x
	 */
	public function test_upper_case_extension_is_accepted(): void {
		// Written directly: wp_unique_filename() lower-cases extensions.
		$path  = $this->write_upload( $this->fixture_contents( 'clean.svg' ), 'clean.svg' );
		$upper = substr( $path, 0, -3 ) . 'SVG';
		rename( $path, $upper ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename

		$markup = Svg_Sanitizer::from_attachment( $this->create_attachment( $upper ) );

		$this->assertIsString( $markup );
		$this->assertStringContainsString( '<svg', $markup );
	}

	/**
	 * Gzipped markup that inflates past the limit is refused rather than inflated.
	 *
	 * The limit is lowered through its filter so that markup the XML parser
	 * accepts can exceed it. zlib only checks the limit between output chunks,
	 * so overshoot it clearly.
	 *
	 * @since x.x.x
	 */
	public function test_gzip_that_inflates_past_the_limit_is_refused(): void {
		$gzipped = gzencode( '<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/>' . str_repeat( ' ', 100000 ) . '</svg>', 9 );

		// Within the default limit it decodes.
		$this->assertIsString( Svg_Sanitizer::sanitize_markup( $gzipped ) );

		add_filter(
			'safe_svg_max_inflated_size',
			static function () {
				return 1024;
			}
		);

		$this->assertFalse( Svg_Sanitizer::sanitize_markup( $gzipped ) );
	}

	/**
	 * Gzipped markup is decoded, and returned as plain XML.
	 *
	 * @since x.x.x
	 */
	public function test_gzipped_markup_is_decoded(): void {
		$clean = Svg_Sanitizer::sanitize_markup( gzencode( $this->fixture_contents( 'clean.svg' ) ) );

		$this->assertIsString( $clean );
		$this->assertFalse( Svg_Sanitizer::is_gzipped( $clean ) );
		$this->assertStringContainsString( '<svg', $clean );
	}

	/**
	 * The XML declaration can be left out, for markup that goes inside HTML.
	 *
	 * @since x.x.x
	 */
	public function test_xml_declaration_can_be_removed(): void {
		$clean = Svg_Sanitizer::sanitize_markup( $this->fixture_contents( 'clean.svg' ), true );

		$this->assertIsString( $clean );
		$this->assertStringNotContainsString( '<?xml', $clean );
		$this->assertStringContainsString( '<svg', $clean );
	}

	/**
	 * By default the declaration is kept, as in files rewritten on upload.
	 *
	 * @since x.x.x
	 */
	public function test_xml_declaration_is_kept_by_default(): void {
		$clean = Svg_Sanitizer::sanitize_markup( $this->fixture_contents( 'clean.svg' ) );

		$this->assertIsString( $clean );
		$this->assertStringStartsWith( '<?xml', $clean );
	}

	/**
	 * Elements that aren't on the allowlist are removed.
	 *
	 * @since x.x.x
	 */
	public function test_disallowed_element_is_removed(): void {
		$clean = Svg_Sanitizer::sanitize_markup( '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10"/><this>nope</this></svg>' );

		$this->assertIsString( $clean );
		$this->assertStringContainsString( '<rect', $clean );
		$this->assertStringNotContainsString( '<this', $clean );
	}

	/**
	 * Elements and attributes added to the allowlists through their filters are kept.
	 *
	 * @since x.x.x
	 */
	public function test_allowlist_filters_keep_added_elements_and_attributes(): void {
		$dirty = '<svg xmlns="http://www.w3.org/2000/svg"><customTestTag customTestAttribute="1"/></svg>';

		$this->assertStringNotContainsString( 'customTestTag', Svg_Sanitizer::sanitize_markup( $dirty ) );

		add_filter(
			'svg_allowed_tags',
			static function ( $tags ) {
				$tags[] = 'customTestTag';
				return $tags;
			}
		);
		add_filter(
			'svg_allowed_attributes',
			static function ( $attributes ) {
				$attributes[] = 'customTestAttribute';
				return $attributes;
			}
		);

		$clean = Svg_Sanitizer::sanitize_markup( $dirty );
		$this->assertStringContainsString( '<customTestTag', $clean );
		$this->assertStringContainsString( 'customTestAttribute="1"', $clean );
	}

	/**
	 * A fresh cache entry is served without sanitizing the file again.
	 *
	 * @since x.x.x
	 */
	public function test_fresh_cache_entry_is_served(): void {
		// Contents that could never survive sanitization, so markup rather than
		// an error proves the file was not read through the sanitizer.
		$attachment_id = $this->create_large_attachment( 'this is not xml at all' );
		$this->store_cache_entry( $attachment_id );

		$this->assertSame( '<svg data-from-cache="1"></svg>', Svg_Sanitizer::from_attachment( $attachment_id ) );
	}

	/**
	 * A cache entry built under different sanitizer settings is replaced.
	 *
	 * @since x.x.x
	 */
	public function test_cache_entry_with_another_signature_is_replaced(): void {
		$attachment_id = $this->create_large_attachment( self::RECT );
		$this->store_cache_entry( $attachment_id, array( 'signature' => 'built-under-different-rules' ) );

		$markup = Svg_Sanitizer::from_attachment( $attachment_id );

		$this->assertStringNotContainsString( 'data-from-cache', $markup );
		$this->assertStringContainsString( '<rect', $markup );

		$cached = get_post_meta( $attachment_id, Svg_Sanitizer::CACHE_META_KEY, true );
		$this->assertSame( Svg_Sanitizer::cache_signature(), $cached['signature'] );
		$this->assertSame( $markup, $cached['markup'] );
	}

	/**
	 * A cache entry for an older version of the file is not served.
	 *
	 * @since x.x.x
	 */
	public function test_cache_entry_for_a_changed_file_is_not_served(): void {
		$attachment_id = $this->create_large_attachment( self::RECT );
		$this->store_cache_entry( $attachment_id, array( 'mtime' => filemtime( get_attached_file( $attachment_id ) ) - 1 ) );

		$this->assertStringNotContainsString( 'data-from-cache', Svg_Sanitizer::from_attachment( $attachment_id ) );
	}

	/**
	 * An allowlist entry can't pass for the boundary between two entries.
	 *
	 * @since x.x.x
	 */
	public function test_cache_signature_tells_allowlist_entries_apart(): void {
		$filter = static function () {
			return array( 'a|b' );
		};
		add_filter( 'svg_allowed_tags', $filter );
		$joined = Svg_Sanitizer::cache_signature();
		remove_filter( 'svg_allowed_tags', $filter );

		add_filter(
			'svg_allowed_tags',
			static function () {
				return array( 'a', 'b' );
			}
		);
		$split = Svg_Sanitizer::cache_signature();

		$this->assertNotSame( $joined, $split );
	}

	/**
	 * A nested allowlist still produces a usable signature.
	 *
	 * @since x.x.x
	 */
	public function test_cache_signature_handles_a_nested_allowlist(): void {
		add_filter(
			'svg_allowed_attributes',
			static function () {
				return array( 'svg' => array( 'width', 'height' ) );
			}
		);

		$this->assertMatchesRegularExpression( '/^[0-9a-f]{32}$/', Svg_Sanitizer::cache_signature() );
	}

	/**
	 * An allowlist JSON can't encode gives no signature, rather than one every such list shares.
	 *
	 * @since x.x.x
	 */
	public function test_cache_signature_is_empty_when_the_allowlist_cannot_be_encoded(): void {
		add_filter(
			'svg_allowed_attributes',
			static function () {
				return array( INF );
			}
		);

		$this->assertSame( '', Svg_Sanitizer::cache_signature() );
	}

	/**
	 * Without a signature the cache is neither served nor written.
	 *
	 * @since x.x.x
	 */
	public function test_cache_is_skipped_without_a_signature(): void {
		$attachment_id = $this->create_large_attachment( self::RECT );
		$this->store_cache_entry( $attachment_id, array( 'signature' => '' ) );

		/*
		 * Only the signature, built first, gets the list JSON can't encode. The
		 * sanitizer then gets the default list: it lower-cases every entry.
		 */
		$calls = 0;
		add_filter(
			'svg_allowed_attributes',
			static function ( $attributes ) use ( &$calls ) {
				return 1 === ++$calls ? array( INF ) : $attributes;
			}
		);

		$this->assertStringNotContainsString( 'data-from-cache', Svg_Sanitizer::from_attachment( $attachment_id ) );
		$this->assertSame( '<svg data-from-cache="1"></svg>', get_post_meta( $attachment_id, Svg_Sanitizer::CACHE_META_KEY, true )['markup'] );
	}

	/**
	 * Files below the size threshold are neither served from nor written to the cache.
	 *
	 * @since x.x.x
	 */
	public function test_small_files_are_not_cached(): void {
		$attachment_id = $this->create_svg_attachment( 'clean.svg' );
		$this->store_cache_entry( $attachment_id );

		$markup = Svg_Sanitizer::from_attachment( $attachment_id );

		$this->assertStringContainsString( '<line', $markup );
		$this->assertSame( '<svg data-from-cache="1"></svg>', get_post_meta( $attachment_id, Svg_Sanitizer::CACHE_META_KEY, true )['markup'] );
	}
}
