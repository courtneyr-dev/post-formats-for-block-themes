<?php
/**
 * Uninstall handler
 *
 * Runs when someone deletes the plugin. Removes the plugin's settings,
 * caches and working notes, and keeps what a person made or chose.
 *
 * Kept on purpose:
 * - Post formats and post templates, which are core data.
 * - `_pfbt_link_url`, the link a person typed for a Link post.
 * - The synced patterns and their category. Posts embed a synced pattern by
 *   ID, so deleting one would leave a hole in every post that uses it.
 * - `_pfbt_pattern_saved` on those patterns. It tells a reinstalled plugin
 *   which ones the owner edited, so it can update the rest.
 * - `_pfbt_format_manual`, `_pfbt_format_applied`, `_pfbt_manual_template`
 *   and `_pfbt_manual_template_slug`. Without them, a reinstalled plugin
 *   would pick a new format the next time someone saves an old post.
 *
 * @package PostFormatsBlockThemes
 * @since 1.2.1
 */

// Abort if not called by WordPress.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$pfbt_site_ids = is_multisite()
	? get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	)
	: array( get_current_blog_id() );

foreach ( $pfbt_site_ids as $pfbt_site_id ) {
	if ( is_multisite() ) {
		switch_to_blog( $pfbt_site_id );
	}

	$pfbt_options = array(
		'pfbt_version',
		'pfbt_activated_time',
		'pfbt_icon_set',
		'pfbt_daymark_format_policy',
		'pfbt_use_block_templates',
	);

	// Each feature flag has its own option, named after the flag.
	$pfbt_flags = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
			$wpdb->esc_like( 'pfbt_feature_' ) . '%'
		)
	);

	foreach ( array_merge( $pfbt_options, $pfbt_flags ) as $pfbt_option ) {
		delete_option( $pfbt_option );
	}

	delete_transient( 'pfbt_patterns_registered' );
	delete_transient( 'pfbt_bookmark_card_available' );
	delete_transient( 'pfbt_chatlog_block_available' );
	delete_transient( 'pfbt_repair_message' );

	delete_post_meta_by_key( '_pfbt_format_detected' );
	delete_post_meta_by_key( '_pfbt_format_repaired' );
	delete_post_meta_by_key( '_pfbt_format_repair_undo' );
	delete_post_meta_by_key( '_pfpu_post_format' );

	if ( is_multisite() ) {
		restore_current_blog();
	}
}
