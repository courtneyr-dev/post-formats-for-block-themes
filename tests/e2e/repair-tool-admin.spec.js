/**
 * Post Format Repair: remaining wave 9 admin review findings.
 *
 * - PFBT-02: each row's Apply button names its post, and the screen says
 *   row actions don't honor dry run.
 * - PFBT-03: no Dashicons or inline <style> on the screen.
 * - PFBT-04: headings and buttons are in sentence case.
 *
 * Seeds its own mismatch: a quote-format post whose first block is a
 * paragraph, so the scan suggests Standard.
 */

const { test, expect } = require( '@playwright/test' );

const TITLE = `Repair review ${ Date.now() }`;

/**
 * Fail if any <style> in the document, head included, carries plugin
 * rules, or if the enqueued admin stylesheet is missing.
 *
 * @param {import('@playwright/test').Page} page Page.
 */
async function expectNoPluginInlineStyles( page ) {
	const inline = await page.evaluate( () =>
		Array.from( document.querySelectorAll( 'style' ) )
			.map( ( el ) => el.textContent )
			.filter( ( css ) => /pfbt/.test( css ) )
	);
	expect( inline, 'no inline <style> with plugin rules' ).toEqual( [] );
	await expect(
		page.locator( 'link[rel="stylesheet"][href*="styles/admin.css"]' )
	).toHaveCount( 1 );
}

test.describe( 'Post Format Repair admin review', () => {
	let apiContext;
	let postId;

	test.beforeAll( async ( { playwright } ) => {
		apiContext = await playwright.request.newContext( {
			baseURL: process.env.WP_BASE_URL || 'http://localhost:8888',
			storageState: { cookies: [], origins: [] },
			extraHTTPHeaders: {
				Authorization: `Basic ${ Buffer.from(
					`admin:${ process.env.WP_APP_PASSWORD || 'password' }`
				).toString( 'base64' ) }`,
			},
		} );
		const response = await apiContext.post( '/wp-json/wp/v2/posts', {
			data: {
				title: TITLE,
				content:
					'<!-- wp:paragraph --><p>Not a quote.</p><!-- /wp:paragraph -->',
				status: 'publish',
				format: 'quote',
			},
		} );
		expect( response.ok(), 'fixture post created' ).toBeTruthy();
		const post = await response.json();
		postId = post.id;
		expect( post.format, 'fixture keeps its explicit format' ).toBe(
			'quote'
		);
	} );

	test.afterAll( async () => {
		if ( postId ) {
			await apiContext.delete(
				`/wp-json/wp/v2/posts/${ postId }?force=true`
			);
		}
		await apiContext.dispose();
	} );

	test( 'row buttons name their post, and copy and icons follow the rubric', async ( {
		page,
	} ) => {
		const response = await page.goto(
			'/wp-admin/tools.php?page=pfbt-repair-tool'
		);
		expect( response.status() ).toBe( 200 );
		const wrap = page.locator( '#wpbody-content .wrap' ).first();
		await expect(
			wrap.getByRole( 'heading', {
				level: 1,
				name: 'Post format repair tool',
				exact: true,
			} )
		).toBeVisible();

		const apply = wrap.getByRole( 'button', {
			name: `Apply Standard format to ${ TITLE } (ID ${ postId })`,
			exact: true,
		} );
		// Count, not visibility: at mobile widths core's list table can
		// collapse the Action column behind its row toggle.
		await expect( apply ).toHaveCount( 1 );
		await expect(
			wrap.locator( '.pfbt-mismatches > p.description' )
		).toHaveText(
			"Each row's Apply button changes its post right away. Dry run applies only to Apply all suggestions."
		);

		for ( const name of [
			'Scan results',
			'Bulk actions',
			'Detected mismatches',
			'Template assignments',
			'How format detection works',
		] ) {
			await expect(
				wrap.getByRole( 'heading', { name, exact: true } )
			).toHaveCount( 1 );
		}
		await expect(
			wrap.getByRole( 'button', {
				name: 'Apply all suggestions',
				exact: true,
			} )
		).toHaveCount( 1 );

		await expect( wrap.locator( '.dashicons' ) ).toHaveCount( 0 );
		await expectNoPluginInlineStyles( page );
	} );

	test( 'settings screen loads the admin stylesheet and prints no inline styles', async ( {
		page,
	} ) => {
		const response = await page.goto(
			'/wp-admin/options-general.php?page=pfbt-settings'
		);
		expect( response.status() ).toBe( 200 );
		await expect(
			page.locator( '.pfbt-icon-set-option' ).first()
		).toBeVisible();
		await expectNoPluginInlineStyles( page );
	} );

	test( 'the selected icon set card follows the checked radio', async ( {
		page,
	} ) => {
		await page.goto( '/wp-admin/options-general.php?page=pfbt-settings' );
		const cards = page.locator( '.pfbt-icon-set-option' );
		expect( await cards.count(), 'at least two icon sets' ).toBeGreaterThan(
			1
		);
		const checked = page.locator( '.pfbt-icon-set-option:has(input:checked)' );
		await expect( checked ).toHaveCount( 1 );
		const before = await checked.getAttribute( 'for' );
		const other = page
			.locator( '.pfbt-icon-set-option:not(:has(input:checked))' )
			.first();
		const otherFor = await other.getAttribute( 'for' );
		const width = ( loc ) =>
			loc.evaluate( ( el ) => getComputedStyle( el ).borderTopWidth );

		expect( await width( other ) ).toBe( '2px' );
		await page.locator( `#${ otherFor }` ).check();
		await expect( page.locator( `.pfbt-icon-set-option[for="${ otherFor }"]` ) ).toHaveCSS(
			'border-top-width',
			'3px'
		);
		await expect( page.locator( `.pfbt-icon-set-option[for="${ before }"]` ) ).toHaveCSS(
			'border-top-width',
			'2px'
		);
	} );
} );
