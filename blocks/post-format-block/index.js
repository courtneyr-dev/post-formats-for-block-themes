/**
 * Post Format Block - Block variation
 *
 * Names the post format variation of core/post-terms.
 *
 * Forked from: Post Format Block by Aaron Jorbin
 * Original Plugin URI: https://wordpress.org/plugins/post-format-block/
 * License: GPL-2.0-or-later
 *
 * @package PostFormatsBlockThemes
 * @since 1.0.0
 */

import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

/**
 * Shows the post format variation of core/post-terms as "Post Format".
 *
 * WordPress makes its own post_format variation, called "Formats", because this plugin shows the
 * taxonomy in REST. A variation registered under the same name loses to it, so this changes
 * WordPress's one. It adds one only when WordPress has none.
 *
 * @param {Object} settings Block type settings.
 * @param {string} name     Block type name.
 * @return {Object} Block type settings.
 */
function namePostFormatVariation( settings, name ) {
	if ( name !== 'core/post-terms' ) {
		return settings;
	}

	const labels = {
		title: __( 'Post Format', 'post-formats-for-block-themes' ),
		description: __( "Display a post's format", 'post-formats-for-block-themes' ),
	};
	const variations = settings.variations || [];

	if ( variations.some( ( variation ) => variation.name === 'post_format' ) ) {
		return {
			...settings,
			variations: variations.map( ( variation ) =>
				variation.name === 'post_format' ? { ...variation, ...labels } : variation
			),
		};
	}

	return {
		...settings,
		variations: [
			...variations,
			{
				name: 'post_format',
				...labels,
				icon: 'tag',
				isDefault: false,
				attributes: { term: 'post_format' },
				isActive: ( blockAttributes ) => blockAttributes.term === 'post_format',
				scope: [ 'inserter', 'transform' ],
			},
		],
	};
}

addFilter(
	'blocks.registerBlockType',
	'post-formats-for-block-themes/post-format-variation',
	namePostFormatVariation
);
