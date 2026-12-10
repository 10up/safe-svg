/**
 * Helpers shared by the E2E specs.
 */

/**
 * External dependencies
 */
import { execFileSync } from 'child_process';
import path from 'path';

/**
 * WordPress dependencies
 */
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

/** Slug of the test plugin that adds a custom element and attribute to the allowlists. */
export const ALLOWLIST_PLUGIN = 'safe-svg-e2e-allowlist';

/** Slug of the test plugin that turns the optimizer on. */
export const OPTIMIZER_PLUGIN = 'safe-svg-e2e-optimizer';

/**
 * Absolute path to an E2E fixture.
 *
 * @param name File name within tests/e2e/fixtures.
 * @return The fixture's path.
 */
export function fixture( name: string ): string {
	return path.join( __dirname, '..', 'fixtures', name );
}

/**
 * Runs a WP-CLI command in the test environment's cli container.
 *
 * @param args WP-CLI arguments, without the leading `wp`.
 * @return The command's standard output.
 */
export function wpCli( args: string[] ): string {
	return execFileSync(
		'npm',
		[ 'run', '--silent', 'wp-env:test', '--', 'run', 'cli', 'wp', ...args ],
		{ encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'pipe' ] }
	);
}

/** An uploaded attachment, as the REST API returns it. */
export type Media = {
	id: number;
	source_url: string;
};

/**
 * Uploads a fixture through the REST API.
 *
 * @param requestUtils Request utils fixture.
 * @param name         File name within tests/e2e/fixtures.
 * @return The created attachment.
 */
export async function uploadFixture(
	requestUtils: RequestUtils,
	name: string
): Promise< Media > {
	return ( await requestUtils.uploadMedia( fixture( name ) ) ) as Media;
}

/**
 * Publishes a post holding one Safe SVG block for the attachment.
 *
 * @param requestUtils Request utils fixture.
 * @param title        Post title.
 * @param attachmentId Attachment the block shows.
 * @return The created post.
 */
export async function publishPostWithBlock(
	requestUtils: RequestUtils,
	title: string,
	attachmentId: number
): Promise< { id: number; link: string } > {
	return requestUtils.createPost( {
		title,
		status: 'publish',
		content: `<!-- wp:safe-svg/svg-icon {"imageID":${ attachmentId },"dimensionWidth":120,"dimensionHeight":120} /-->`,
	} );
}
