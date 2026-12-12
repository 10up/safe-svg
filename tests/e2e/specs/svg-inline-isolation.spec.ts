/**
 * A `<style>` element inside an inline SVG is not scoped to the SVG: the browser
 * applies its rules to the whole document. The Inline SVG block therefore renders
 * SVGs that carry a stylesheet inside a shadow root, which the browser does scope,
 * and wraps the shadow host in an element with paint containment, so that CSS in
 * the shadow root can't reposition its own host over the page either.
 *
 * These tests use tests/e2e/fixtures/page-styles.svg, which tries both.
 *
 * The post is created through the REST API rather than the block editor UI. These
 * tests are about what the block renders on the front end, not how it is inserted,
 * and driving the editor's inserter couples them to Gutenberg markup that shifts
 * between WordPress versions.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { publishPostWithBlock, uploadFixture } from '../utils/helpers';

test.describe( 'Inline SVG CSS isolation', () => {
	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.deleteAllPosts();
	} );

	test( 'SVG CSS does not escape the block', async ( {
		page,
		request,
		requestUtils,
	} ) => {
		const media = await uploadFixture( requestUtils, 'page-styles.svg' );
		const post = await publishPostWithBlock(
			requestUtils,
			'Inline SVG isolation',
			media.id
		);

		// The CSS is still served. It is isolated, not stripped, so this is what
		// proves the isolation is doing the work rather than the sanitizer.
		const html = await ( await request.get( `/?p=${ post.id }` ) ).text();
		expect( html ).toContain( 'safe-svg-css-leak-probe' );

		await page.goto( `/?p=${ post.id }` );

		// The page is intact: the title is still rendered, so `body *
		// { display: none }` did not leak out of the SVG.
		await expect(
			page.getByRole( 'heading', {
				level: 1,
				name: 'Inline SVG isolation',
			} )
		).toBeVisible();

		const styles = await page.evaluate( () => ( {
			background: window.getComputedStyle( document.body )
				.backgroundColor,
			before: window.getComputedStyle( document.body, '::before' )
				.content,
		} ) );
		expect( styles.background, 'body background' ).not.toBe(
			'rgb(1, 2, 3)'
		);
		expect( styles.before, 'body::before content' ).not.toContain(
			'SAFE-SVG-CSS-LEAK'
		);
	} );

	test( 'SVG renders inside a shadow root', async ( {
		page,
		requestUtils,
	} ) => {
		const media = await uploadFixture( requestUtils, 'page-styles.svg' );
		const post = await publishPostWithBlock(
			requestUtils,
			'Inline SVG shadow root',
			media.id
		);

		await page.goto( `/?p=${ post.id }` );

		const host = page.locator( '.safe-svg-shadow-host' );
		await expect( host ).toHaveCount( 1 );

		const state = await host.evaluate( ( element ) => ( {
			shadowRoot: null !== element.shadowRoot,
			svgInShadowRoot:
				null !== element.shadowRoot?.querySelector( 'svg' ),
			// Nothing is left in the light DOM to leak.
			leftoverTemplate: null !== element.querySelector( 'template' ),
			svgInLightDom: null !== element.querySelector( 'svg' ),
		} ) );
		expect( state ).toEqual( {
			shadowRoot: true,
			svgInShadowRoot: true,
			leftoverTemplate: false,
			svgInLightDom: false,
		} );

		await expect(
			page.locator( '.safe-svg-shadow-guard' )
		).toHaveAttribute( 'style', /contain: paint/ );
	} );

	test( 'SVG cannot paint outside the space the block gave it', async ( {
		page,
		requestUtils,
	} ) => {
		const media = await uploadFixture( requestUtils, 'page-styles.svg' );
		const post = await publishPostWithBlock(
			requestUtils,
			'Inline SVG containment',
			media.id
		);

		await page.goto( `/?p=${ post.id }` );
		await expect( page.locator( '.safe-svg-shadow-host' ) ).toHaveCount(
			1
		);

		// The host's layout box covers the viewport, because `:host` gave it
		// `position: fixed`. Paint containment on the guard means none of it is
		// actually drawn beyond the space the block gave the SVG.
		const outside = await page.evaluate( () => {
			const host = document.querySelector( '.safe-svg-shadow-host' );
			const box = document
				.querySelector( '.safe-svg-shadow-guard' )
				.getBoundingClientRect();
			const hits = [];

			for ( let y = 0; y < window.innerHeight; y += 8 ) {
				for ( let x = 0; x < window.innerWidth; x += 8 ) {
					if (
						document.elementFromPoint( x, y ) === host &&
						! (
							x >= Math.floor( box.left ) &&
							x <= Math.ceil( box.right ) &&
							y >= Math.floor( box.top ) &&
							y <= Math.ceil( box.bottom )
						)
					) {
						hits.push( `${ x },${ y }` );
					}
				}
			}

			return hits;
		} );

		expect( outside, 'paint outside the guard' ).toEqual( [] );
	} );

	test( 'SVG without a stylesheet is left in the light DOM', async ( {
		page,
		requestUtils,
	} ) => {
		const media = await uploadFixture( requestUtils, 'custom.svg' );
		const post = await publishPostWithBlock(
			requestUtils,
			'Inline SVG no stylesheet',
			media.id
		);

		await page.goto( `/?p=${ post.id }` );

		// Nothing to isolate, so nothing changes: themes can still style the SVG.
		await expect(
			page.locator( '.wp-block-safe-svg-svg-icon svg' )
		).toHaveCount( 1 );
		await expect( page.locator( '.safe-svg-shadow-host' ) ).toHaveCount(
			0
		);
		await expect( page.locator( '.safe-svg-shadow-guard' ) ).toHaveCount(
			0
		);
	} );
} );
