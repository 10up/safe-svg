/**
 * Runs once before the E2E suite.
 *
 * Logs in as admin and saves the storage state every spec reuses, then resets
 * the site to a known state. The specs that need the allowlist or optimizer
 * test plugins activate them themselves.
 */

/**
 * External dependencies
 */
import { request } from '@playwright/test';
import type { FullConfig } from '@playwright/test';

/**
 * WordPress dependencies
 */
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { ALLOWLIST_PLUGIN, OPTIMIZER_PLUGIN } from '../utils/helpers';

async function globalSetup( config: FullConfig ) {
	const { storageState, baseURL } = config.projects[ 0 ].use;
	const storageStatePath =
		typeof storageState === 'string' ? storageState : undefined;

	const requestContext = await request.newContext( { baseURL } );
	const requestUtils = new RequestUtils( requestContext, {
		storageStatePath,
	} );

	// Authenticate and save the storageState to disk.
	await requestUtils.setupRest();

	// Reset the test environment before running the tests.
	await Promise.all( [
		requestUtils.deleteAllPosts(),
		requestUtils.deleteAllMedia(),
		requestUtils.resetPreferences(),
	] );

	// wp-env activates every plugin it maps; both change what the sanitizer does.
	await requestUtils.deactivatePlugin( ALLOWLIST_PLUGIN );
	await requestUtils.deactivatePlugin( OPTIMIZER_PLUGIN );

	await requestContext.dispose();
}

export default globalSetup;
