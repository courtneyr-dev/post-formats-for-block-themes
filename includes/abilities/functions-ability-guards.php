<?php
/**
 * Shared object-level authorization guard for post-bound abilities.
 *
 * A sitewide capability (e.g. 'read' or 'edit_posts') says nothing about the
 * post_id a caller supplies: a Contributor who can edit their own drafts could
 * pass another user's post_id. Every post-bound ability checks the post twice.
 * Its permission_callback calls pfbt_ability_can_use_post(), so a refusal is
 * core's own permission error, and its execute callback checks again, because
 * PHP code can call that method directly.
 *
 * @package PostFormatsBlockThemes
 * @since 1.1.7
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolve a post and confirm the current user holds the given
 * capability on that specific post.
 *
 * No function_exists() guard: this file is require_once'd exactly once
 * by pfbt_include_files(), so the only thing a guard here could do is
 * let some earlier-loaded, same-named function silently stand in for
 * this security check instead — the opposite of what a guard function
 * should allow.
 *
 * @since 1.1.7
 *
 * @param int    $post_id    Caller-supplied post ID.
 * @param string $capability Meta capability to check against the post,
 *                            'read_post' or 'edit_post'.
 * @return \WP_Post|\WP_Error The post on success, WP_Error otherwise.
 */
function pfbt_ability_post_or_error( int $post_id, string $capability ) {
	// get_post( 0 ) falls back to the global $post (e.g. the current
	// loop post in a template context), which is not what a caller
	// passing an invalid ID meant to resolve.
	if ( $post_id < 1 ) {
		return new \WP_Error(
			'pfbt_not_found',
			__( 'Post not found.', 'post-formats-for-block-themes' ),
			array( 'status' => 404 )
		);
	}

	$post = get_post( $post_id );

	if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type ) {
		return new \WP_Error(
			'pfbt_not_found',
			__( 'Post not found.', 'post-formats-for-block-themes' ),
			array( 'status' => 404 )
		);
	}

	if ( ! pfbt_ability_user_can_post( $post, $capability ) ) {
		return new \WP_Error(
			'pfbt_forbidden',
			__( 'You cannot access this post.', 'post-formats-for-block-themes' ),
			array( 'status' => 403 )
		);
	}

	return $post;
}

/**
 * Whether the current user may run a post-bound ability on the post in its input.
 *
 * For a permission_callback, after its sitewide capability check. Input that
 * names no existing post passes, so the execute callback can answer that the
 * post wasn't found or that the input is missing.
 *
 * @since 1.2.1
 *
 * @param mixed  $input      Ability input.
 * @param string $capability Meta capability to check against the post,
 *                            'read_post' or 'edit_post'.
 * @return bool
 */
function pfbt_ability_can_use_post( $input, string $capability ): bool {
	$post_id = is_array( $input ) ? absint( $input['post_id'] ?? 0 ) : 0;
	$post    = $post_id > 0 ? get_post( $post_id ) : null;

	return ! $post instanceof \WP_Post || pfbt_ability_user_can_post( $post, $capability );
}

/**
 * Whether the current user holds a capability on one post, its password included.
 *
 * @since 1.2.1
 *
 * @param \WP_Post $post       Post.
 * @param string   $capability Meta capability, 'read_post' or 'edit_post'.
 * @return bool
 */
function pfbt_ability_user_can_post( \WP_Post $post, string $capability ): bool {
	if ( ! current_user_can( $capability, $post->ID ) ) {
		return false;
	}

	// 'read_post' maps to the primitive 'read' for any published post and says
	// nothing about a password, so without this any signed-in user could read a
	// password-protected post through an ability. Someone who can edit the post
	// is exempt, as in WP_REST_Posts_Controller::can_access_password_content().
	return 'read_post' !== $capability
		|| ! post_password_required( $post )
		|| current_user_can( 'edit_post', $post->ID );
}
