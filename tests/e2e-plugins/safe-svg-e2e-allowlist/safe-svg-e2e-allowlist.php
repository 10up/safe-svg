<?php
/**
 * Plugin Name: Safe SVG E2E Allowlist
 * Description: Test-only plugin for the E2E suite. Adds a custom element and attribute to the sanitizer's allowlists. Loaded only by .wp-env.test.json.
 *
 * @package safe-svg
 */

add_filter(
	'svg_allowed_attributes',
	function ( $attributes ) {
		$attributes[] = 'customTestAttribute'; // This would allow the customTestAttribute="" attribute.
		return $attributes;
	}
);

add_filter(
	'svg_allowed_tags',
	function ( $tags ) {
		$tags[] = 'customTestTag'; // This would allow the <customTestTag> element.
		return $tags;
	}
);
