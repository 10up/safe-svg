/**
 * ESLint flat config. Extends the `@wordpress/scripts` default config.
 */

/**
 * WordPress dependencies
 */
import defaultConfig from '@wordpress/scripts/config/eslint.config.cjs';

export default [
	{
		ignores: [
			'artifacts/**',
			'dist/**',
			'node_modules/**',
			'release/**',
			'vendor/**',
		],
	},
	...defaultConfig,
	{
		files: [ 'assets/js/**/*.js', 'includes/**/*.js' ],
		languageOptions: {
			globals: {
				MutationObserver: 'readonly',
				Node: 'readonly',
				// wp-includes/js/utils.js, a dependency of the optimizer script.
				wpCookies: 'readonly',
			},
		},
		settings: {
			// Provided by WordPress at runtime (the build marks them as externals).
			'import/core-modules': [
				'@wordpress/api-fetch',
				'@wordpress/block-editor',
				'@wordpress/blocks',
				'@wordpress/components',
				'@wordpress/data',
				'@wordpress/element',
				'@wordpress/i18n',
			],
		},
	},
];
