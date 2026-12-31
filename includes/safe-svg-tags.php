<?php
/**
 * Safe SVG allowed tags
 *
 * @package safe-svg
 */

namespace SafeSvg\SafeSvgTags;

/**
 * SVG Allowed Tags class.
 */
class safe_svg_tags extends \enshrined\svgSanitize\data\AllowedTags {

	/**
	 * Returns an array of tags
	 *
	 * @return string[]
	 */
	public static function getTags() {

		/**
		 * Filters the SVG tags that are allowed.
		 *
		 * @param array $tags Tags that are allowed.
		 */
		return apply_filters( 'svg_allowed_tags', parent::getTags() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public filter name; renaming it would break existing callbacks.
	}
}
