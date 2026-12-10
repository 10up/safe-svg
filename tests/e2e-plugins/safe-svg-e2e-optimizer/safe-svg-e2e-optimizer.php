<?php
/**
 * Plugin Name: Safe SVG E2E Optimizer
 * Description: Test-only plugin for the E2E suite. Turns on the SVG optimizer. Loaded only by .wp-env.test.json.
 *
 * @package safe-svg
 */

/**
 * Optimizer and allowed attributes can't be mutually enabled, hence the secondary testing plugin.
 */
add_filter( 'safe_svg_optimizer_enabled', '__return_true' );
