<?php
/**
 * Stand-in for the RSS Chat Routing router's publish window.
 *
 * RSS Chat Routing (courtneyr-dev/rss-chat-routing, main at ac45890c)
 * tells its parent plugin to syndicate a post by making that post read as
 * the Chat format, for one post only, while the parent decides. It opens
 * the window at `wp_after_insert_post` priority 9 and closes it at
 * priority 11 (includes/class-router.php:55-56). Inside the window it adds
 * a `get_the_terms` filter that answers `post_format` lookups with a chat
 * term built in memory (includes/class-router.php:236-301). Nothing is
 * written: the stored format must survive the window unchanged.
 *
 * This class copies that mechanism so PFBT can be tested against it
 * without loading RSS Chat Routing or its parent plugin. It covers the
 * "send" decision only, the one that makes a non-chat post read as chat.
 *
 * @package PostFormatsBlockThemes
 */

/**
 * Opens and closes a routing window around one published post.
 */
class PFBT_RSS_Chat_Router_Stand_In {

	/**
	 * Post the window is open for, or 0 when closed.
	 *
	 * @var int
	 */
	private $post_id = 0;

	/**
	 * Formats `get_post_format()` returned inside the window, keyed by post ID.
	 *
	 * Lets a test prove the window engaged, so a passing assertion can't
	 * come from a window that never opened.
	 *
	 * @var array<int, string|false>
	 */
	public $formats_seen_in_window = array();

	/**
	 * Hook the window the way the router does.
	 */
	public function attach() {
		add_action( 'wp_after_insert_post', array( $this, 'open' ), 9, 2 );
		add_action( 'wp_after_insert_post', array( $this, 'observe' ), 10, 1 );
		add_action( 'wp_after_insert_post', array( $this, 'close' ), 11, 0 );
	}

	/**
	 * Remove every hook this stand-in added.
	 */
	public function detach() {
		$this->close();
		remove_action( 'wp_after_insert_post', array( $this, 'open' ), 9 );
		remove_action( 'wp_after_insert_post', array( $this, 'observe' ), 10 );
		remove_action( 'wp_after_insert_post', array( $this, 'close' ), 11 );
	}

	/**
	 * Open the window for a published post that doesn't already read as chat.
	 *
	 * Mirrors Router::open() and Router::engage() with a "send" decision.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function open( $post_id, $post ) {
		if ( ! $post instanceof WP_Post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		// The router stays out of the way when the parent would already send.
		if ( 'chat' === get_post_format( $post_id ) ) {
			return;
		}

		$this->post_id = (int) $post_id;
		add_filter( 'get_the_terms', array( $this, 'answer' ), 10, 3 );
	}

	/**
	 * Record what the parent plugin would read inside the window.
	 *
	 * Registered after the plugins load, so it runs after their own
	 * priority-10 callbacks (Post Kinds' kind sync among them).
	 *
	 * @param int $post_id Post ID.
	 */
	public function observe( $post_id ) {
		if ( (int) $post_id === $this->post_id ) {
			$this->formats_seen_in_window[ (int) $post_id ] = get_post_format( $post_id );
		}
	}

	/**
	 * Close the window. Mirrors Router::close().
	 */
	public function close() {
		remove_filter( 'get_the_terms', array( $this, 'answer' ), 10 );
		$this->post_id = 0;
	}

	/**
	 * Answer post_format lookups with a chat term, for the routed post only.
	 *
	 * Mirrors Router::answer() and Router::chat_term().
	 *
	 * @param mixed  $terms    Terms attached to the post.
	 * @param int    $post_id  Post ID.
	 * @param string $taxonomy Taxonomy name.
	 * @return mixed
	 */
	public function answer( $terms, $post_id, $taxonomy ) {
		if ( 'post_format' !== $taxonomy || (int) $post_id !== $this->post_id ) {
			return $terms;
		}

		$term = get_term_by( 'slug', 'post-format-chat', 'post_format' );

		if ( ! $term instanceof WP_Term ) {
			$term = new WP_Term(
				(object) array(
					'term_id'          => 0,
					'name'             => 'chat',
					'slug'             => 'post-format-chat',
					'term_group'       => 0,
					'term_taxonomy_id' => 0,
					'taxonomy'         => 'post_format',
					'description'      => '',
					'parent'           => 0,
					'count'            => 0,
					'filter'           => 'raw',
				)
			);
		}

		return array( $term );
	}

	/**
	 * Read the stored format without any `get_the_terms` filter.
	 *
	 * `wp_get_object_terms()` queries the database and skips the
	 * `get_the_terms` filter, so this shows what was written, not what
	 * the window reports.
	 *
	 * @param int $post_id Post ID.
	 * @return string[] Stored post_format term slugs.
	 */
	public static function stored_format_slugs( $post_id ) {
		clean_object_term_cache( $post_id, 'post' );

		return wp_get_object_terms( $post_id, 'post_format', array( 'fields' => 'slugs' ) );
	}
}
