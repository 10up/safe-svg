<?php
/**
 * Tests the "User Roles" and "Large Files" settings.
 *
 * @package safe-svg
 * @since   x.x.x
 */

namespace SafeSvg\Tests\Integration;

use SafeSvg\Svg_Sanitizer;

/**
 * Covers what saving the settings stores and which users it lets upload SVGs.
 *
 * @since x.x.x
 */
class SettingsTest extends SafeSvgTestCase {

	/**
	 * Registers the settings the way the Media Settings screen does on admin_init.
	 *
	 * @since x.x.x
	 */
	public function set_up() {
		parent::set_up();

		foreach ( $GLOBALS['wp_filter']['admin_init']->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( is_array( $callback['function'] ) && 'settings_init' === $callback['function'][1] && $callback['function'][0] instanceof \SafeSvg\safe_svg_settings ) {
					$callback['function'][0]->settings_init();
				}
			}
		}
	}

	/**
	 * Whether the given user may upload SVGs.
	 *
	 * @since x.x.x
	 *
	 * @param string $role Role of a new user to check.
	 * @return bool Whether a new user with that role may upload SVGs.
	 */
	private function role_can_upload( string $role ): bool {
		$this->log_in_as( $role );

		return Svg_Sanitizer::current_user_can_upload();
	}

	/**
	 * Only roles that can upload files are stored; others are dropped.
	 *
	 * @since x.x.x
	 */
	public function test_only_roles_that_can_upload_files_are_stored(): void {
		$this->set_upload_roles( array( 'editor', 'contributor', 'not-a-role' ) );

		$this->assertSame( array( 'editor' ), array_values( (array) get_option( 'safe_svg_upload_roles' ) ) );
		$this->assertTrue( $this->role_can_upload( 'editor' ) );
		$this->assertFalse( $this->role_can_upload( 'contributor' ) );
		$this->assertFalse( $this->role_can_upload( 'administrator' ) );
	}

	/**
	 * Saving no roles stores a marker that lets nobody upload SVGs, rather than
	 * falling back to everyone who can upload files.
	 *
	 * @since x.x.x
	 */
	public function test_saving_no_roles_lets_nobody_upload_svgs(): void {
		$this->set_upload_roles( array() );

		$this->assertSame( 'none', get_option( 'safe_svg_upload_roles' ) );
		$this->assertFalse( $this->role_can_upload( 'administrator' ) );
	}

	/**
	 * Removing a role from the setting takes SVG uploads away from it.
	 *
	 * @since x.x.x
	 */
	public function test_removing_a_role_revokes_its_svg_uploads(): void {
		$this->set_upload_roles( array( 'editor', 'author' ) );
		$this->assertTrue( $this->role_can_upload( 'author' ) );

		$this->set_upload_roles( array( 'editor' ) );

		$this->assertFalse( $this->role_can_upload( 'author' ) );
		$this->assertTrue( $this->role_can_upload( 'editor' ) );
	}

	/**
	 * The `safe_svg_current_user_can_upload` filter has the final say.
	 *
	 * @since x.x.x
	 */
	public function test_upload_permission_can_be_filtered(): void {
		add_filter( 'safe_svg_current_user_can_upload', '__return_false' );

		$this->assertFalse( $this->role_can_upload( 'administrator' ) );
	}

	/**
	 * A gzipped SVG bigger than the default limits is only accepted with "Large Files" on.
	 *
	 * The markup inflates past the default 10 MB cap and holds a text node the
	 * XML parser refuses without its huge-file option.
	 *
	 * @since x.x.x
	 */
	public function test_large_files_setting_lets_bigger_svgs_through(): void {
		$gzipped = gzencode( '<svg xmlns="http://www.w3.org/2000/svg"><desc>' . str_repeat( 'a', (int) ( 1.2 * Svg_Sanitizer::MAX_INFLATED_SIZE ) ) . '</desc></svg>', 9 );

		$this->assertFalse( Svg_Sanitizer::sanitize_markup( $gzipped ) );

		update_option( 'safe_svg_large_svg', 1 );

		$this->assertIsString( Svg_Sanitizer::sanitize_markup( $gzipped ) );
	}

	/**
	 * Changing a setting that changes sanitizing also changes the cache signature,
	 * so cached markup built under the old setting isn't served.
	 *
	 * @since x.x.x
	 */
	public function test_cache_signature_follows_the_sanitizer_settings(): void {
		$default = Svg_Sanitizer::cache_signature();

		update_option( 'safe_svg_large_svg', 1 );
		$large = Svg_Sanitizer::cache_signature();
		$this->assertNotSame( $default, $large );

		add_filter( 'safe_svg_remove_remote_references', '__return_true' );
		$this->assertNotSame( $large, Svg_Sanitizer::cache_signature() );
	}
}
