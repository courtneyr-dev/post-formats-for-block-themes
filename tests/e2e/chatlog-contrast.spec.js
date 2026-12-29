const path = require( 'node:path' );
const { test, expect } = require( '@playwright/test' );
const { goToNewPost, waitForFormatModal } = require( '../accessibility/utils' );

function textContrast( locator, pseudo = null ) {
	return locator.evaluate( ( element, part ) => {
		const doc = element.ownerDocument;
		const view = doc.defaultView;
		const text = view.getComputedStyle( element, part );
		const ctx = doc.createElement( 'canvas' ).getContext( '2d' );

		const ink = text.webkitTextFillColor || text.color;
		ctx.fillStyle = ink;
		ctx.fillRect( 0, 0, 1, 1 );
		const paintLayer = ( style ) => {
			if ( style.backgroundImage !== 'none' ) {
				throw new Error( 'Expected a solid Chat Log background' );
			}
			ctx.globalCompositeOperation = 'destination-over';
			ctx.fillStyle = style.backgroundColor;
			ctx.fillRect( 0, 0, 2, 1 );
			if ( style.opacity !== '1' ) {
				ctx.globalCompositeOperation = 'destination-in';
				ctx.fillStyle = `rgba(0, 0, 0, ${ style.opacity })`;
				ctx.fillRect( 0, 0, 2, 1 );
			}
		};
		if ( part ) {
			paintLayer( text );
		}
		for ( let node = element; node; node = node.parentElement ) {
			paintLayer( view.getComputedStyle( node ) );
			if ( node.matches( '.chatlog-editor' ) ) {
				break;
			}
		}

		const luminance = ( x ) => {
			const pixel = ctx.getImageData( x, 0, 1, 1 ).data;
			if ( pixel[ 3 ] !== 255 ) {
				throw new Error( 'Expected an opaque Chat Log surface' );
			}
			const [ r, g, b ] = Array.from( pixel, ( channel ) => {
				const v = channel / 255;
				return v <= 0.04045 ? v / 12.92 : ( ( v + 0.055 ) / 1.055 ) ** 2.4;
			} );
			return 0.2126 * r + 0.7152 * g + 0.0722 * b;
		};
		const a = luminance( 0 );
		const b = luminance( 1 );
		return {
			color: ink,
			opacity: Number( text.opacity ),
			ratio: ( Math.max( a, b ) + 0.05 ) / ( Math.min( a, b ) + 0.05 ),
		};
	}, pseudo );
}

for ( const [ scheme, color, background ] of [
	[ 'light', 'rgb(32, 32, 32)', 'rgb(248, 248, 248)' ],
	[ 'dark', 'rgb(248, 248, 248)', 'rgb(32, 32, 32)' ],
] ) {
	test( `Chat Log editor text meets 4.5:1 on a ${ scheme } theme`, async ( { page } ) => {
		await page.emulateMedia( { colorScheme: scheme } );
		await goToNewPost( page );
		const modal = await waitForFormatModal( page );
		await modal.locator( '[data-format="chat"]' ).click();
		await expect( modal ).not.toBeVisible();

		const canvas = page.frameLocator( 'iframe[name="editor-canvas"]' );
		const block = canvas.locator( '.chatlog-editor' );
		const control = block.locator( '.chatlog-transcript-input' );
		const field = control.getByLabel( 'Paste Your Chat Transcript' );
		await expect( field ).toBeVisible();
		await page.frame( { name: 'editor-canvas' } ).addStyleTag( {
			content: `
				.editor-styles-wrapper .chatlog-editor {
					color: ${ color };
					background: ${ background };
				}
				.editor-styles-wrapper textarea::placeholder {
					color: white;
					-webkit-text-fill-color: white;
					opacity: 0.25;
				}
			`,
		} );
		await expect( block ).toHaveCSS( 'background-color', background );
		await expect( block ).toHaveCSS( 'color', color );
		for ( const part of [ 'label', 'help' ] ) {
			const item = control.locator( `.components-base-control__${ part }` );
			await expect( item ).toBeVisible();
			await expect( item ).toHaveText( /\S/ );
			const paint = await textContrast( item );
			expect( paint.ratio, part ).toBeGreaterThanOrEqual( 4.5 );
			expect( paint.color, part ).toBe( color );
		}

		await expect( field ).toHaveAttribute( 'placeholder', /\S/ );
		await expect( control.locator( 'textarea:placeholder-shown' ) ).toBeVisible();
		const placeholder = await textContrast( field, '::placeholder' );
		expect( placeholder.ratio, 'placeholder' ).toBeGreaterThanOrEqual( 4.5 );
		expect( placeholder.opacity ).toBe( 1 );

		const transcript = 'Sam [09:15]\nTest message';
		await field.fill( transcript );
		await expect( field ).toHaveValue( transcript );
		const typed = await textContrast( field );
		expect( typed.ratio, 'typed text' ).toBeGreaterThanOrEqual( 4.5 );
		expect( placeholder.color ).toBe( typed.color );
	} );

	test( `Slack frame keeps names, timestamps and messages readable on a ${ scheme } post`, async ( { page } ) => {
		await page.emulateMedia( { colorScheme: scheme } );
		await goToNewPost( page );
		await waitForFormatModal( page );
		const { rendered } = await page.evaluate( () => window.wp.apiFetch( {
			path: '/wp/v2/block-renderer/chatlog/conversation',
			method: 'POST',
			data: {
				context: 'edit',
				attributes: {
					source: 'slack',
					deviceFrame: 'slack-app',
					showAvatars: false,
					rawTranscript: 'Sam  9:15 AM\nFirst line',
				},
			},
		} ) );

		const preview = await page.context().newPage();
		await preview.emulateMedia( { colorScheme: scheme } );
		await preview.setContent( `<article style="background:${ background };color:${ color }">${ rendered }</article>` );
		const frame = preview.locator( '.chatlog-device-frame--slack-app' );
		for ( const direction of [ 'ltr', 'rtl' ] ) {
			const sheet = direction === 'ltr' ? 'style-index.css' : 'style-index-rtl.css';
			await preview.locator( 'article' ).evaluate( ( node, dir ) => node.dir = dir, direction );
			const style = await preview.addStyleTag( {
				path: path.resolve( __dirname, '../../blocks/chatlog/build', sheet ),
			} );
			const header = await frame.evaluate( ( element ) => {
				const before = window.getComputedStyle( element, '::before' );
				return [ before.display, before.height, before.backgroundColor ];
			} );
			expect( header, direction + ' Slack header' ).toEqual( [ 'block', '50px', 'rgb(74, 21, 75)' ] );
			for ( const [ part, selector ] of [
				[ 'speaker', '.chatlog-speaker' ],
				[ 'timestamp', '.chatlog-timestamp' ],
				[ 'body', '.chatlog-body' ],
				[ 'message', '.chatlog-body p' ],
			] ) {
				const item = frame.locator( selector );
				await expect( item ).toBeVisible();
				await expect( item ).toHaveText( /\S/ );
				const paint = await textContrast( item );
				expect( paint.ratio, direction + ' ' + part ).toBeGreaterThanOrEqual( 4.5 );
			}
			await style.evaluate( ( element ) => element.remove() );
		}
		await preview.close();
	} );
}
