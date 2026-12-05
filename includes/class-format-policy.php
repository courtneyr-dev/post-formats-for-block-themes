<?php
/**
 * Format ownership policy per post origin.
 *
 * Decides whether Post Formats may write a post's format (detection and
 * the kind ↔ format bridges), in this order:
 *
 * 1. Eligibility: each caller keeps its existing post type check (the
 *    detector and format → kind bridge act on `post` only).
 * 2. An explicit per-post format (`_pfbt_format_manual`): Post Formats
 *    never overwrites it.
 * 3. The site default for the post's origin. A Daymark Mark (the
 *    `_daymark_is_mark` flag Daymark writes before it sets a Mark's
 *    format and kind) follows `pfbt_daymark_format_policy`; every other
 *    post follows Post Formats.
 * 4. The plugin default, `post-formats`, which is the behavior before
 *    this setting existed.
 *
 * @package PostFormatsBlockThemes
 * @since 1.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Format ownership policy.
 */
class PFBT_Format_Policy {

	/**
	 * Site option holding the Daymark origin's policy.
	 *
	 * @var string
	 */
	const OPTION = 'pfbt_daymark_format_policy';

	/**
	 * Daymark keeps the format it assigns to each Mark.
	 *
	 * @var string
	 */
	const DAYMARK = 'daymark';

	/**
	 * Post Formats classifies Marks from their content, like other posts.
	 *
	 * @var string
	 */
	const POST_FORMATS = 'post-formats';

	/**
	 * Meta Daymark sets on every Mark.
	 *
	 * @var string
	 */
	const DAYMARK_FLAG = '_daymark_is_mark';

	/**
	 * Daymark's single-Mark route.
	 *
	 * @var string
	 */
	const DAYMARK_MARK_ROUTE = '/daymark/v1/marks/(?P<id>\d+)';

	/**
	 * The Mark Daymark is writing right now, or 0.
	 *
	 * @var int
	 */
	private static $daymark_write = 0;

	/**
	 * Hook the explicit-format and Daymark publish handlers.
	 */
	public static function init() {
		// Core fires rest_insert_post before it applies a request's format,
		// on create and on update.
		add_action( 'rest_insert_post', array( __CLASS__, 'record_explicit_rest_format' ), 5, 2 );

		// Daymark's publish() sets the Mark's format and kind, then fires
		// daymark_published (Daymark 0.23.0 class-publisher.php:1006–1027).
		add_action( 'daymark_published', array( __CLASS__, 'classify_published_mark' ), 20 );

		// Daymark's update() resets a Mark's format, then saves it with
		// wp_update_post(); its only caller is the edit handler of the
		// single-Mark route (Daymark 0.23.0 class-publisher.php:1336 then
		// :1394, class-rest-controller.php:4466).
		add_filter( 'rest_endpoints', array( __CLASS__, 'wrap_daymark_update' ) );
	}

	/**
	 * Register the option with the Settings API.
	 */
	public static function register_setting() {
		register_setting(
			'pfbt_settings',
			self::OPTION,
			array(
				'type'              => 'string',
				'description'       => __( 'Who sets the post format of a Daymark Mark: daymark or post-formats.', 'post-formats-for-block-themes' ),
				'default'           => self::POST_FORMATS,
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'show_in_rest'      => array(
					'schema' => array(
						'enum' => array( self::DAYMARK, self::POST_FORMATS ),
					),
				),
			)
		);
	}

	/**
	 * Keep a known policy, or fall back to the plugin default.
	 *
	 * @param mixed $value Raw value.
	 * @return string Policy slug.
	 */
	public static function sanitize( $value ) {
		return in_array( $value, array( self::DAYMARK, self::POST_FORMATS ), true ) ? $value : self::POST_FORMATS;
	}

	/**
	 * The effective policy for Daymark Marks.
	 *
	 * @return string Policy slug.
	 */
	public static function get_daymark_policy() {
		/**
		 * Filters who sets the post format of a Daymark Mark.
		 *
		 * @since 1.2.0
		 *
		 * @param string $policy `daymark` or `post-formats`, from the
		 *                       pfbt_daymark_format_policy option.
		 */
		return self::sanitize( apply_filters( 'pfbt_daymark_format_policy', get_option( self::OPTION, self::POST_FORMATS ) ) );
	}

	/**
	 * Whether the post is a Daymark Mark.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_daymark_mark( $post_id ) {
		return '1' === (string) get_post_meta( (int) $post_id, self::DAYMARK_FLAG, true );
	}

	/**
	 * Whether the origin's site default lets Post Formats write the format
	 * or derive a kind from it.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function origin_allows_classification( $post_id ) {
		return ! self::is_daymark_mark( $post_id ) || self::POST_FORMATS === self::get_daymark_policy();
	}

	/**
	 * Whether this save reclassifies the post from its content.
	 *
	 * Daymark resets a Mark's format on each publish and edit, so under the
	 * Post Formats policy the detector reapplies its result after Daymark
	 * instead of applying once. Other saves of a Mark (wp-admin, Quick
	 * Edit, WP-CLI, or any save once Daymark is off) apply once, so they
	 * keep a format someone picked there.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function reclassifies_on_save( $post_id ) {
		return (int) $post_id === self::$daymark_write && self::is_daymark_mark( $post_id ) && self::POST_FORMATS === self::get_daymark_policy();
	}

	/**
	 * Run Daymark's edit handler (POST, PUT, PATCH) as a Daymark write.
	 *
	 * Wrapping the callback, rather than pairing the before and after
	 * callback filters, keeps the write scoped to that call: a nested REST
	 * request can't end it early, and an exception can't leave it set. The
	 * route's DELETE handler trashes the Mark and isn't wrapped.
	 *
	 * @param array $endpoints Registered routes and their handlers.
	 * @return array Routes, with Daymark's edit handler wrapped.
	 */
	public static function wrap_daymark_update( $endpoints ) {
		if ( empty( $endpoints[ self::DAYMARK_MARK_ROUTE ] ) || ! is_array( $endpoints[ self::DAYMARK_MARK_ROUTE ] ) ) {
			return $endpoints;
		}

		foreach ( $endpoints[ self::DAYMARK_MARK_ROUTE ] as $key => $handler ) {
			if ( ! is_int( $key ) || ! is_array( $handler ) || empty( $handler['callback'] ) || ! isset( $handler['methods'] ) ) {
				continue;
			}

			$methods = is_array( $handler['methods'] ) ? $handler['methods'] : explode( ',', (string) $handler['methods'] );
			$methods = array_map( 'strtoupper', array_map( 'trim', $methods ) );

			if ( ! array_intersect( $methods, array( 'POST', 'PUT', 'PATCH' ) ) ) {
				continue;
			}

			$callback = $handler['callback'];

			$endpoints[ self::DAYMARK_MARK_ROUTE ][ $key ]['callback'] = static function ( $request ) use ( $callback ) {
				return self::as_daymark_write( (int) $request['id'], $callback, $request );
			};
		}

		return $endpoints;
	}

	/**
	 * Call a function while Daymark writes a Mark, then restore the Mark
	 * an outer Daymark write had set.
	 *
	 * @param int      $post_id  Mark ID.
	 * @param callable $callback Function to call.
	 * @param mixed    ...$args  Arguments for the function.
	 * @return mixed The function's return value.
	 */
	private static function as_daymark_write( $post_id, $callback, ...$args ) {
		$previous            = self::$daymark_write;
		self::$daymark_write = (int) $post_id;

		try {
			return call_user_func_array( $callback, $args );
		} finally {
			self::$daymark_write = $previous;
		}
	}

	/**
	 * Record a format sent in a REST request as the post's explicit choice
	 * when it changes the post's format. Core applies the request's format
	 * after this action, so get_post_format() still returns the old one.
	 * Sending the current format, Standard included, changes nothing.
	 *
	 * @param WP_Post         $post    Inserted or updated post.
	 * @param WP_REST_Request $request Request.
	 */
	public static function record_explicit_rest_format( $post, $request ) {
		if ( ! $post instanceof WP_Post || 'post' !== $post->post_type || ! $request->has_param( 'format' ) ) {
			return;
		}

		$current = get_post_format( $post );

		if ( ( $current ? $current : 'standard' ) !== (string) $request['format'] ) {
			PFBT_Format_Detector::mark_as_manual( $post->ID );
		}
	}

	/**
	 * Apply Post Formats classification once Daymark has written a Mark's
	 * format and kind.
	 *
	 * @param int $post_id Mark ID.
	 */
	public static function classify_published_mark( $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post instanceof WP_Post ) {
			return;
		}

		self::as_daymark_write(
			$post->ID,
			static function () use ( $post ) {
				if ( self::reclassifies_on_save( $post->ID ) ) {
					PFBT_Format_Detector::instance()->detect_and_set_format( $post->ID, $post, true );
				}
			}
		);
	}
}
