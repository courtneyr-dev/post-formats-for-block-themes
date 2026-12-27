/**
 * E2E tests: what the plugin puts in the editor is still intact after you save and reload.
 *
 * CI runs these on the newest WordPress and on the oldest one the plugin supports.
 */

const { test, expect } = require( '@playwright/test' );
const { goToNewPost, waitForFormatModal } = require( '../accessibility/utils' );

const FORMATS = [
	'aside',
	'audio',
	'chat',
	'gallery',
	'image',
	'link',
	'quote',
	'status',
	'video',
];

/**
 * Every block in the editor, nested ones included.
 *
 * @param {import('@playwright/test').Page} page
 * @return {Promise<{name: string, isValid: boolean}[]>} Each block's name and whether the editor accepts it.
 */
function editorBlocks( page ) {
	return page.evaluate( () => {
		const list = ( blocks ) =>
			blocks.flatMap( ( { name, isValid, innerBlocks } ) => [
				{ name, isValid },
				...list( innerBlocks ),
			] );
		return list( window.wp.data.select( 'core/block-editor' ).getBlocks() );
	} );
}

/**
 * Save the draft, open it again, and check that every block came back valid.
 *
 * @param {import('@playwright/test').Page} page
 */
async function saveReloadAndCheck( page ) {
	const before = await editorBlocks( page );
	expect( before.length ).toBeGreaterThan( 0 );

	const saved = await page.evaluate( async () => {
		const { dispatch, select } = window.wp.data;
		// WordPress won't save a post that has no title and only empty blocks.
		dispatch( 'core/editor' ).editPost( { title: 'Save and reload' } );
		await dispatch( 'core/editor' ).savePost();
		return {
			id: select( 'core/editor' ).getCurrentPostId(),
			ok: select( 'core/editor' ).didPostSaveRequestSucceed(),
		};
	} );
	expect( saved.ok ).toBe( true );

	await page.goto( `/wp-admin/post.php?post=${ saved.id }&action=edit` );
	await page.waitForFunction(
		() =>
			window.wp?.data?.select( 'core/block-editor' )?.getBlocks().length >
			0
	);

	// A block the editor doesn't know comes back as core/missing, so the names must match too.
	expect( await editorBlocks( page ) ).toEqual(
		before.map( ( { name } ) => ( { name, isValid: true } ) )
	);
}

test.describe( 'Editor save and reload', () => {
	// This is about the WordPress version, not the browser, so one browser is enough.
	test.skip(
		( { browserName, isMobile } ) => browserName !== 'chromium' || isMobile,
		'Runs in desktop Chromium only.'
	);

	test.afterEach( async ( { page } ) => {
		await page.evaluate( async () => {
			const id = window.wp?.data
				?.select( 'core/editor' )
				?.getCurrentPostId();
			if ( id ) {
				await window.wp.apiFetch( {
					path: `/wp/v2/posts/${ id }?force=true`,
					method: 'DELETE',
				} );
			}
		} );
	} );

	for ( const format of FORMATS ) {
		test( `the ${ format } starting pattern comes back valid`, async ( {
			page,
		} ) => {
			await goToNewPost( page );
			const modal = await waitForFormatModal( page );
			await modal.locator( `[data-format="${ format }"]` ).click();
			await expect( modal ).not.toBeVisible();

			await saveReloadAndCheck( page );

			expect(
				await page.evaluate( () =>
					window.wp.data
						.select( 'core/editor' )
						.getCurrentPostAttribute( 'format' )
				)
			).toBe( format );
		} );
	}

	test( 'a transcript typed into the Chat Log block comes back', async ( {
		page,
	} ) => {
		const transcript = 'Ada [9:30 AM]\nHello from the oldest WordPress';
		const field = page
			.frameLocator( 'iframe[name="editor-canvas"]' )
			.getByLabel( 'Paste Your Chat Transcript' );

		await goToNewPost( page );
		await (
			await waitForFormatModal( page )
		)
			.locator( '[data-format="chat"]' )
			.click();
		await field.fill( transcript );

		await saveReloadAndCheck( page );

		await expect( field ).toHaveValue( transcript );
	} );

	test( 'every block the plugin adds to the editor comes back valid', async ( {
		page,
	} ) => {
		await goToNewPost( page );
		await (
			await waitForFormatModal( page )
		)
			.locator( '[data-format="standard"]' )
			.click();

		const names = await page.evaluate( () => {
			const { blocks, data } = window.wp;
			const added = blocks
				.getBlockTypes()
				.map( ( { name } ) => name )
				.filter( ( name ) =>
					/^(chatlog|post-formats|post-formats-for-block-themes)\//.test(
						name
					)
				);
			data.dispatch( 'core/block-editor' ).resetBlocks(
				added.map( ( name ) => blocks.createBlock( name ) )
			);
			return added;
		} );
		// Format Badge joins it on WordPress 7.0, which can show PHP-only blocks in the editor.
		expect( names ).toContain( 'chatlog/conversation' );

		await saveReloadAndCheck( page );
	} );

	test( 'the inserter offers Post Format once, and it comes back valid', async ( {
		page,
	} ) => {
		await goToNewPost( page );
		await (
			await waitForFormatModal( page )
		)
			.locator( '[data-format="standard"]' )
			.click();

		await page
			.getByRole( 'button', { name: 'Block Inserter', exact: true } )
			.click();
		await page.getByPlaceholder( 'Search' ).fill( 'format' );
		const option = page.getByRole( 'option', {
			name: 'Post Format',
			exact: true,
		} );
		await expect( option ).toHaveCount( 1 );
		// WordPress's own name for the same variation.
		await expect(
			page.getByRole( 'option', { name: 'Formats', exact: true } )
		).toHaveCount( 0 );
		await option.click();

		await saveReloadAndCheck( page );

		// The name shown for the selected block, in List View and the sidebar.
		expect(
			await page.evaluate( () => {
				const { select } = window.wp.data;
				const block = select( 'core/block-editor' )
					.getBlocks()
					.find( ( { name } ) => name === 'core/post-terms' );
				return {
					term: block.attributes.term,
					title: select( 'core/blocks' ).getActiveBlockVariation(
						block.name,
						block.attributes
					).title,
				};
			} )
		).toEqual( { term: 'post_format', title: 'Post Format' } );
	} );
} );
