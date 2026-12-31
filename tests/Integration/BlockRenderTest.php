<?php
/**
 * Tests the Safe SVG block's front-end markup.
 *
 * @package safe-svg
 * @since   x.x.x
 */

namespace SafeSvg\Tests\Integration;

use SafeSvg\Blocks\SafeSvgBlock as Block;
use SafeSvg\Svg_Sanitizer;

/**
 * Covers the block's render callback: sanitizing the SVG, isolating SVGs that
 * carry a stylesheet in a shadow root, and the link around it.
 *
 * @since x.x.x
 */
class BlockRenderTest extends SafeSvgTestCase {

	/**
	 * Renders the block for an attachment.
	 *
	 * @since x.x.x
	 *
	 * @param int   $attachment_id Attachment ID, or 0.
	 * @param array $attributes    Block attributes to merge in.
	 * @return string Rendered block markup.
	 */
	private function render_attachment( int $attachment_id, array $attributes = array() ): string {
		return render_block(
			array(
				'blockName'    => 'safe-svg/svg-icon',
				'attrs'        => array_merge(
					array(
						'imageID'         => $attachment_id,
						'alignment'       => 'left',
						'dimensionWidth'  => 120,
						'dimensionHeight' => 120,
					),
					$attributes
				),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);
	}

	/**
	 * Renders the block for an SVG fixture.
	 *
	 * @since x.x.x
	 *
	 * @param string $fixture    File name within tests/Integration/fixtures.
	 * @param array  $attributes Block attributes to merge in.
	 * @return string Rendered block markup.
	 */
	private function render( string $fixture, array $attributes = array() ): string {
		return $this->render_attachment( $this->create_svg_attachment( $fixture ), $attributes );
	}

	/**
	 * SVGs that carry a stylesheet are recognised.
	 *
	 * @since x.x.x
	 *
	 * @dataProvider data_svg_has_stylesheet
	 *
	 * @param string $svg SVG markup declaring a stylesheet.
	 */
	public function test_svg_has_stylesheet( string $svg ): void {
		$this->assertTrue( Block\svg_has_stylesheet( $svg ) );
	}

	/**
	 * Data provider for test_svg_has_stylesheet.
	 *
	 * @since x.x.x
	 *
	 * @return array[] Data provider.
	 */
	public static function data_svg_has_stylesheet(): array {
		return array(
			'style element'              => array( '<svg><style>a{fill:red}</style></svg>' ),
			'style element with a type'  => array( '<svg><style type="text/css">a{fill:red}</style></svg>' ),
			'style element within defs'  => array( '<svg><defs><style>a{fill:red}</style></defs></svg>' ),

			// The HTML parser lower-cases tag names and resolves prefixes, so both of
			// these become a style element once the SVG is inlined into the page.
			'upper case style element'   => array( '<svg><STYLE>a{fill:red}</STYLE></svg>' ),
			'prefixed style element'     => array( '<svg><svg:style>a{fill:red}</svg:style></svg>' ),

			// A self closing element still declares a stylesheet.
			'self closing style element' => array( '<svg><style/></svg>' ),
		);
	}

	/**
	 * SVGs without a stylesheet are not mistaken for ones with one.
	 *
	 * @since x.x.x
	 *
	 * @dataProvider data_svg_has_no_stylesheet
	 *
	 * @param string $svg SVG markup declaring no stylesheet.
	 */
	public function test_svg_has_no_stylesheet( string $svg ): void {
		$this->assertFalse( Block\svg_has_stylesheet( $svg ) );
	}

	/**
	 * Data provider for test_svg_has_no_stylesheet.
	 *
	 * @since x.x.x
	 *
	 * @return array[] Data provider.
	 */
	public static function data_svg_has_no_stylesheet(): array {
		return array(
			'no stylesheet'         => array( '<svg><rect fill="red"/></svg>' ),

			// A style attribute only ever applies to the element it sits on.
			'style attributes'      => array( '<svg style="fill:red"><rect style="fill:red"/></svg>' ),

			// Escaped markup in a text node is inert.
			'escaped style element' => array( '<svg><text>&lt;style&gt;</text></svg>' ),

			// Elements that merely start with the same letters are not style elements.
			'element named styles'  => array( '<svg><styles>a{fill:red}</styles></svg>' ),
		);
	}

	/**
	 * An SVG with a stylesheet is rendered inside a shadow root, behind a paint-contained guard.
	 *
	 * @since x.x.x
	 */
	public function test_svg_with_stylesheet_is_isolated(): void {
		$markup = $this->render( 'with-stylesheet.svg' );

		$this->assertStringContainsString( '<span class="safe-svg-shadow-host"', $markup );
		$this->assertStringContainsString( '<template shadowrootmode="open">', $markup );
		$this->assertStringContainsString( '</template>', $markup );

		// The SVG has to sit inside the template to be scoped by it.
		$this->assertMatchesRegularExpression( '#<template shadowrootmode="open">.*<svg#s', $markup );

		// Paint containment on a guard wrapping the host stops CSS in the shadow root
		// repositioning its own host over the rest of the page.
		$this->assertMatchesRegularExpression(
			'#<span class="safe-svg-shadow-guard" style="[^"]*contain: paint;[^"]*"><span class="safe-svg-shadow-host"#',
			$markup
		);
	}

	/**
	 * An SVG whose CSS targets the page around it keeps that CSS, but only inside the shadow root.
	 *
	 * The CSS is kept rather than stripped, so this asserts that every page-level
	 * rule ends up inside the template, where the browser scopes it, and that
	 * nothing is left in the light DOM to apply to the document.
	 *
	 * @since x.x.x
	 */
	public function test_page_level_css_is_confined_to_the_shadow_root(): void {
		$markup = $this->render( 'page-styles.svg' );

		preg_match( '#<template shadowrootmode="open">(.*)</template>#s', $markup, $matches );
		$this->assertNotEmpty( $matches, 'the SVG is rendered inside a template' );

		$in_shadow_root = $matches[1];
		$light_dom      = str_replace( $matches[0], '', $markup );

		foreach ( array( 'body {', 'body *', 'body::before', ':host' ) as $rule ) {
			$this->assertStringContainsString( $rule, $in_shadow_root, "$rule is inside the shadow root" );
			$this->assertStringNotContainsString( $rule, $light_dom, "$rule is not in the light DOM" );
		}

		// Paint containment covers the one thing shadow CSS can still reach: its host.
		$this->assertStringContainsString( 'contain: paint;', $light_dom );
	}

	/**
	 * An SVG without a stylesheet is rendered inline as it always was.
	 *
	 * @since x.x.x
	 */
	public function test_svg_without_stylesheet_is_not_isolated(): void {
		$markup = $this->render( 'clean.svg' );

		$this->assertStringNotContainsString( 'safe-svg-shadow-host', $markup );
		$this->assertStringNotContainsString( 'shadowrootmode', $markup );
		$this->assertStringNotContainsString( 'contain: paint;', $markup );
		$this->assertStringContainsString( '<svg', $markup );
	}

	/**
	 * The shadow root carries the styles the block stylesheet can't reach into it with.
	 *
	 * @since x.x.x
	 */
	public function test_shadow_root_includes_block_styles(): void {
		$markup = $this->render( 'with-stylesheet.svg' );

		$this->assertMatchesRegularExpression(
			'#<template shadowrootmode="open"><style>svg\{[^}]*fill:currentColor[^}]*\}</style>#',
			$markup
		);
	}

	/**
	 * The link stays in the light DOM, outside the shadow root.
	 *
	 * Markup inside a shadow root is not visible to every crawler, and the link is
	 * generated by the block rather than supplied by the SVG, so it gains nothing
	 * from being isolated.
	 *
	 * @since x.x.x
	 */
	public function test_link_is_outside_the_shadow_root(): void {
		$markup = $this->render(
			'with-stylesheet.svg',
			array(
				'href'      => 'https://example.com',
				'linkLabel' => 'Example',
			)
		);

		$this->assertMatchesRegularExpression(
			'#<a href="https://example.com"[^>]*><span class="safe-svg-shadow-guard"#',
			$markup
		);
		$this->assertStringNotContainsString( '<template shadowrootmode="open"><a', $markup );
	}

	/**
	 * A closing template tag in the SVG can't end the shadow root early.
	 *
	 * @since x.x.x
	 */
	public function test_closing_template_tag_is_escaped(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg"><style>/* </template><style>body{display:none}</style> */</style></svg>';

		$markup = Block\wrap_in_shadow_root( $svg, 1 );

		// Exactly one closing tag: the one that ends the shadow root.
		$this->assertSame( 1, substr_count( strtolower( $markup ), '</template>' ) );
		$this->assertStringContainsString( '&lt;/template>', $markup );
	}

	/**
	 * Filtered shadow root styles can't close their own style element.
	 *
	 * @since x.x.x
	 */
	public function test_filtered_shadow_styles_cannot_close_their_element(): void {
		add_filter(
			'safe_svg_inline_shadow_styles',
			static function () {
				return 'svg{fill:red}</style><style>body{display:none}';
			}
		);

		$markup = $this->render( 'with-stylesheet.svg' );

		// One style element for the filtered CSS, one from the SVG itself. What the
		// filter added after the first closing tag survives as inert text.
		preg_match( '#<template shadowrootmode="open"><style>(.*?)</style>#s', $markup, $matches );
		$this->assertNotEmpty( $matches );
		$this->assertStringNotContainsString( '<', $matches[1] );
		$this->assertStringContainsString( 'body{display:none}', $matches[1] );
	}

	/**
	 * A site that styles SVGs from its theme can turn isolation off.
	 *
	 * @since x.x.x
	 */
	public function test_isolation_can_be_filtered_off(): void {
		add_filter( 'safe_svg_inline_use_shadow_dom', '__return_false' );

		$markup = $this->render( 'with-stylesheet.svg' );

		$this->assertStringNotContainsString( 'shadowrootmode', $markup );
		$this->assertStringNotContainsString( 'contain: paint;', $markup );
	}

	/**
	 * Isolation can be turned on for every SVG.
	 *
	 * @since x.x.x
	 */
	public function test_isolation_can_be_filtered_on(): void {
		add_filter( 'safe_svg_inline_use_shadow_dom', '__return_true' );

		$markup = $this->render( 'clean.svg' );

		$this->assertStringContainsString( 'shadowrootmode', $markup );
		$this->assertStringContainsString( 'contain: paint;', $markup );
	}

	/**
	 * An attachment stored as another type renders nothing, even with an .svg file.
	 *
	 * @since x.x.x
	 */
	public function test_non_svg_attachment_renders_nothing(): void {
		$path          = $this->write_upload( $this->fixture_contents( 'clean.svg' ), 'image.svg' );
		$attachment_id = $this->create_attachment( $path, 'image/png' );

		$this->assertSame( '', $this->render_attachment( $attachment_id ) );
	}

	/**
	 * The XML declaration stays out of the page, whether or not the file has one.
	 *
	 * @since x.x.x
	 *
	 * @dataProvider data_xml_declaration_fixtures
	 *
	 * @param string $fixture File name within tests/Integration/fixtures.
	 */
	public function test_markup_has_no_xml_declaration( string $fixture ): void {
		$markup = $this->render( $fixture );

		$this->assertStringNotContainsString( '<?xml', $markup );
		$this->assertStringContainsString( '<svg', $markup );
	}

	/**
	 * Data provider for test_markup_has_no_xml_declaration.
	 *
	 * @since x.x.x
	 *
	 * @return array[] Data provider.
	 */
	public static function data_xml_declaration_fixtures(): array {
		return array(
			'file with a declaration'    => array( 'clean.svg' ),
			'file without a declaration' => array( 'no-xml-declaration.svg' ),
		);
	}

	/**
	 * Markup served from the cache has no XML declaration either.
	 *
	 * @since x.x.x
	 */
	public function test_cached_markup_has_no_xml_declaration(): void {
		$svg           = '<?xml version="1.0" encoding="UTF-8"?><svg xmlns="http://www.w3.org/2000/svg">' . str_repeat( '<rect width="1" height="1"/>', 400 ) . '</svg>';
		$attachment_id = $this->create_attachment( $this->write_upload( $svg, 'large.svg' ) );

		$first  = $this->render_attachment( $attachment_id );
		$cached = get_post_meta( $attachment_id, Svg_Sanitizer::CACHE_META_KEY, true );
		$second = $this->render_attachment( $attachment_id );

		$this->assertNotEmpty( $cached, 'the file is large enough to be cached' );
		$this->assertStringNotContainsString( '<?xml', $first );
		$this->assertStringNotContainsString( '<?xml', $second );
		$this->assertStringContainsString( '<svg', $second );
	}

	/**
	 * A block without an image renders nothing.
	 *
	 * @since x.x.x
	 */
	public function test_missing_image_renders_nothing(): void {
		$this->assertSame( '', $this->render_attachment( 0 ) );
		$this->assertSame( '', Block\render_block_callback( array() ) );
	}

	/**
	 * A file stored without being sanitized loses its script elements and event
	 * handler attributes when rendered.
	 *
	 * @since x.x.x
	 */
	public function test_file_stored_without_sanitizing_is_sanitized_when_rendered(): void {
		$markup = $this->render( 'disallowed-content.svg' );

		$this->assertStringNotContainsString( '<script', strtolower( $markup ) );
		$this->assertStringNotContainsString( 'onload=', strtolower( $markup ) );
		$this->assertStringContainsString( '<svg', $markup );
	}

	/**
	 * Visitors who aren't logged in see the SVG: the read check only guards
	 * editing, never the front end.
	 *
	 * @since x.x.x
	 */
	public function test_logged_out_visitors_see_the_svg(): void {
		$post_id       = self::factory()->post->create();
		$attachment_id = $this->create_svg_attachment( 'clean.svg', array( 'post_parent' => $post_id ) );
		wp_set_current_user( 0 );

		$this->assertStringContainsString( '<svg', $this->render_attachment( $attachment_id ) );
	}

	/**
	 * Spacing values reach the style attribute only when they are one safe CSS value.
	 *
	 * @since x.x.x
	 *
	 * @dataProvider data_spacing_values
	 *
	 * @param string $value    Value saved in the block's spacing attribute.
	 * @param string $expected Value expected in the padding-top declaration.
	 */
	public function test_spacing_values_are_kept_only_when_safe( string $value, string $expected ): void {
		$markup = $this->render(
			'clean.svg',
			array( 'style' => array( 'spacing' => array( 'padding' => array( 'top' => $value ) ) ) )
		);

		$this->assertStringContainsString( 'padding-top: ' . $expected . ';', $markup );
		$this->assertStringNotContainsString( 'color:red', $markup );
	}

	/**
	 * Data provider for test_spacing_values_are_kept_only_when_safe.
	 *
	 * @since x.x.x
	 *
	 * @return array[] Data provider.
	 */
	public static function data_spacing_values(): array {
		return array(
			'length'                    => array( '10px', '10px' ),
			'calc'                      => array( 'calc(1px + 2%)', 'calc(1px + 2%)' ),
			'preset'                    => array( 'var:preset|spacing|20', 'var(--wp--preset--spacing--20)' ),
			'second declaration'        => array( '1px;color:red', '' ),
			'closing brace'             => array( '1px}', '' ),
			'value core does not allow' => array( 'url(x)', '' ),
		);
	}

	/**
	 * Colour attributes only contribute class-name characters to the preset variable.
	 *
	 * @since x.x.x
	 */
	public function test_color_attributes_are_reduced_to_preset_slugs(): void {
		$markup = $this->render(
			'clean.svg',
			array(
				'backgroundColor' => 'vivid-red"><b>x</b>',
				'textColor'       => 'white);color:red',
			)
		);

		$this->assertStringContainsString( 'background-color: var(--wp--preset--color--vivid-redbxb);', $markup );
		$this->assertStringContainsString( 'color: var(--wp--preset--color--whitecolorred);', $markup );
		$this->assertStringNotContainsString( '<b>', $markup );
	}

	/**
	 * An alignment other than left, center or right falls back to left.
	 *
	 * @since x.x.x
	 */
	public function test_unknown_alignment_falls_back_to_left(): void {
		$markup = $this->render( 'clean.svg', array( 'alignment' => 'left;position:fixed' ) );

		$this->assertStringContainsString( 'style="text-align: left;"', $markup );
	}

	/**
	 * The link only keeps URLs with an allowed protocol.
	 *
	 * @since x.x.x
	 */
	public function test_link_keeps_only_allowed_protocols(): void {
		$this->assertStringContainsString( '<a href="https://example.com/page"', $this->render( 'clean.svg', array( 'href' => 'https://example.com/page' ) ) );
		$this->assertStringContainsString( '<a href=""', $this->render( 'clean.svg', array( 'href' => 'javascript:void(0)' ) ) );
	}
}
