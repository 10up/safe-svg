<?php
/**
 * Safe SVG allowed attributes.
 *
 * @package safe-svg
 */

namespace SafeSvg\SafeSvgAttr;

/**
 * SVG Allowed Attributes lass.
 */
class safe_svg_attributes extends \enshrined\svgSanitize\data\AllowedAttributes {

	/**
	 * Returns an array of attributes
	 *
	 * @return string[]
	 */
	public static function getAttributes() {

		/**
		 * Filters the SVG attributes that are allowed.
		 *
		 * @param array $attributes Attributes that are allowed.
		 */
		return apply_filters( 'svg_allowed_attributes', parent::getAttributes() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public filter name; renaming it would break existing callbacks.
	}
}
