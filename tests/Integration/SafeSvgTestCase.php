<?php
/**
 * Base class for the Safe SVG integration tests.
 *
 * @package safe-svg
 * @since   x.x.x
 */

namespace SafeSvg\Tests\Integration;

use WP_UnitTestCase;

/**
 * Shared helpers for creating SVG attachments from the fixtures.
 *
 * @since x.x.x
 */
abstract class SafeSvgTestCase extends WP_UnitTestCase {

	/**
	 * Loads the admin media functions the tests call.
	 *
	 * @since x.x.x
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();

		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/post.php';
	}

	/**
	 * Removes the files the test wrote to the uploads directory.
	 *
	 * @since x.x.x
	 */
	public function tear_down() {
		$this->remove_added_uploads();

		// Saving the roles setting grants the capability on the in-memory role objects too.
		foreach ( wp_roles()->role_objects as $role ) {
			$role->remove_cap( 'safe_svg_upload_svg' );
		}

		parent::tear_down();
	}

	/**
	 * Saves the "User Roles" setting.
	 *
	 * Call it before wp_set_current_user(), which loads the user's capabilities.
	 *
	 * @since x.x.x
	 *
	 * @param string[] $roles Role slugs allowed to upload SVGs.
	 */
	protected function set_upload_roles( array $roles ): void {
		update_option( 'safe_svg_upload_roles', $roles );
	}

	/**
	 * Logs in a new user with the given role.
	 *
	 * @since x.x.x
	 *
	 * @param string $role Role slug.
	 * @return int User ID.
	 */
	protected function log_in_as( string $role ): int {
		$user_id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * Absolute path to a fixture.
	 *
	 * @since x.x.x
	 *
	 * @param string $name File name within tests/Integration/fixtures.
	 * @return string Fixture path.
	 */
	protected function fixture_path( string $name ): string {
		return __DIR__ . '/fixtures/' . $name;
	}

	/**
	 * Contents of a fixture.
	 *
	 * @since x.x.x
	 *
	 * @param string $name File name within tests/Integration/fixtures.
	 * @return string Fixture contents.
	 */
	protected function fixture_contents( string $name ): string {
		return (string) file_get_contents( $this->fixture_path( $name ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/**
	 * Writes contents into the uploads directory as they are, without going
	 * through any upload filter, the way files that predate the plugin or were
	 * changed on disk end up there.
	 *
	 * @since x.x.x
	 *
	 * @param string $contents  File contents.
	 * @param string $file_name File name to write.
	 * @return string Path of the written file.
	 */
	protected function write_upload( string $contents, string $file_name ): string {
		$uploads = wp_upload_dir();
		wp_mkdir_p( $uploads['path'] );

		$path = $uploads['path'] . '/' . wp_unique_filename( $uploads['path'], $file_name );
		file_put_contents( $path, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		return $path;
	}

	/**
	 * Creates an attachment for a file already in the uploads directory.
	 *
	 * @since x.x.x
	 *
	 * @param string $path Attached file path.
	 * @param string $mime Stored mime type.
	 * @param array  $args Extra post fields, e.g. post_parent or post_author.
	 * @return int Attachment ID.
	 */
	protected function create_attachment( string $path, string $mime = 'image/svg+xml', array $args = array() ): int {
		$attachment_id = self::factory()->attachment->create_object(
			array_merge(
				array(
					'file'           => $path,
					'post_mime_type' => $mime,
				),
				$args
			)
		);

		wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $path ) );

		return $attachment_id;
	}

	/**
	 * Creates an SVG attachment from a fixture, stored as it is.
	 *
	 * @since x.x.x
	 *
	 * @param string $fixture   File name within tests/Integration/fixtures.
	 * @param array  $args      Extra post fields, e.g. post_parent or post_author.
	 * @param string $file_name File name to store it under. Defaults to the fixture name.
	 * @return int Attachment ID.
	 */
	protected function create_svg_attachment( string $fixture, array $args = array(), string $file_name = '' ): int {
		$path = $this->write_upload( $this->fixture_contents( $fixture ), '' !== $file_name ? $file_name : $fixture );

		return $this->create_attachment( $path, 'image/svg+xml', $args );
	}

	/**
	 * Creates an SVG attachment other authors can't read: one attached to
	 * another author's private post.
	 *
	 * @since x.x.x
	 *
	 * @param string $fixture File name within tests/Integration/fixtures.
	 * @return int Attachment ID.
	 */
	protected function create_private_svg_attachment( string $fixture = 'clean.svg' ): int {
		$owner  = self::factory()->user->create( array( 'role' => 'author' ) );
		$parent = self::factory()->post->create(
			array(
				'post_author' => $owner,
				'post_status' => 'private',
			)
		);

		return $this->create_svg_attachment(
			$fixture,
			array(
				'post_parent' => $parent,
				'post_author' => $owner,
			)
		);
	}
}
