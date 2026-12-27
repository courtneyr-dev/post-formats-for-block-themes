<?php
/**
 * Pattern Manager Class
 *
 * Manages registration and insertion of block patterns for each post format.
 * Patterns are registered in the 'theme' category with postFormats metadata.
 *
 * @package PostFormatsBlockThemes
 * @since 1.0.0
 *
 * Accessibility Implementation:
 * - All patterns use semantic HTML and proper heading hierarchy
 * - Block locking information embedded in pattern metadata
 * - Patterns designed for keyboard navigation compatibility
 */

// phpcs:disable WordPress.Files.FileName.InvalidClassFileName

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pattern Manager class
 *
 * Singleton class that handles block pattern registration and management.
 *
 * @since 1.0.0
 */
class PFBT_Pattern_Manager {

	/**
	 * Post meta on a synced pattern: a fingerprint of what the plugin last
	 * saved, to tell an owner's edit from an untouched pattern.
	 *
	 * @since 1.2.1
	 * @var string
	 */
	const SAVED_META = '_pfbt_pattern_saved';

	/**
	 * Single instance of the class
	 *
	 * @since 1.0.0
	 * @var PFBT_Pattern_Manager|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance
	 *
	 * @since 1.0.0
	 * @return PFBT_Pattern_Manager
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 *
	 * @since 1.0.0
	 */
	private function __construct() {
		// Register custom pattern category.
		add_action( 'init', array( $this, 'register_pattern_category' ), 9 );

		// 2.0: register the new display patterns (archive + single
		// flavors per format) using the pfbt/ namespace. Late priority
		// so the format registry has populated by the time we read it.
		add_action( 'init', array( $this, 'register_v2_display_patterns' ), 11 );
	}

	/**
	 * Register the 2.0 display patterns.
	 *
	 * Each format gets two patterns sharing one PHP base file:
	 *
	 *   pfbt/{slug}-archive — emits Post Excerpt; for use inside Query
	 *                          Loop post-templates
	 *   pfbt/{slug}-single  — emits Post Content; for use inside single
	 *                          post templates
	 *
	 * The base file branches on $pfbt_pattern_variant which the
	 * registrar sets before include. Visual DNA stays identical between
	 * variants; only the content depth differs.
	 *
	 * @since 2.0.0
	 */
	public function register_v2_display_patterns() {
		$formats = PFBT_Format_Registry::get_all_formats();

		foreach ( $formats as $slug => $format ) {
			$base_file = PFBT_PLUGIN_DIR . 'patterns/display/' . $slug . '.php';
			if ( ! file_exists( $base_file ) ) {
				continue;
			}

			foreach ( array( 'archive', 'single' ) as $variant ) {
				$content = $this->load_v2_pattern_file( $base_file, $variant );
				if ( '' === trim( $content ) ) {
					continue;
				}

				$pattern_slug = "pfbt/{$slug}-{$variant}";

				$title = sprintf(
					/* translators: 1: format name (e.g., "Aside"), 2: variant (Archive or Single) */
					__( '%1$s — %2$s', 'post-formats-for-block-themes' ),
					$format['name'],
					'archive' === $variant ? __( 'Archive', 'post-formats-for-block-themes' ) : __( 'Single', 'post-formats-for-block-themes' )
				);

				register_block_pattern(
					$pattern_slug,
					array(
						'title'       => $title,
						'description' => $format['description'],
						'content'     => $content,
						'categories'  => array( 'post-formats' ),
						'postTypes'   => array( 'post' ),
						'postFormats' => 'standard' === $slug ? array() : array( $slug ),
						'keywords'    => array(
							$slug,
							$variant,
							'post-format',
							'pfbt',
							$format['name'],
						),
					)
				);
			}
		}
	}

	/**
	 * Load a 2.0 display pattern file with a variant variable.
	 *
	 * Includes the file inside an output buffer with $pfbt_pattern_variant
	 * set so the file can branch on archive vs single. Wrapped in a
	 * scope-isolating closure so the included file does not leak local
	 * variables into the calling scope.
	 *
	 * @since 2.0.0
	 *
	 * @param string $file_path Absolute path to the pattern PHP file.
	 * @param string $variant   'archive' or 'single'.
	 * @return string Rendered pattern markup (block grammar).
	 */
	private function load_v2_pattern_file( $file_path, $variant ) {
		$render = static function () use ( $file_path, $variant ) {
			$pfbt_pattern_variant = $variant; // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable
			ob_start();
			include $file_path;
			return ob_get_clean();
		};
		return $render();
	}

	/**
	 * Register custom pattern category for post formats
	 *
	 * @since 1.0.0
	 */
	public function register_pattern_category() {
		register_block_pattern_category(
			'post-formats',
			array(
				'label'       => __( 'Post formats', 'post-formats-for-block-themes' ),
				'description' => __( 'Patterns for different post format types', 'post-formats-for-block-themes' ),
			)
		);
	}

	/**
	 * Register all patterns
	 *
	 * Creates synced reusable blocks for each pattern.
	 * Only synced blocks are created to avoid duplicates.
	 *
	 * PERFORMANCE FIX: Only runs on plugin activation or when patterns
	 * are missing. Uses a transient to avoid checking on every page load.
	 *
	 * @since 1.0.0
	 */
	public static function register_all_patterns() {
		// PERFORMANCE: Skip on front-end entirely.
		if ( ! is_admin() && ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		// PERFORMANCE: Use transient to avoid running on every admin page load.
		// Patterns only need to be created once, then they persist in the database.
		$patterns_version = PFBT_VERSION;
		$cached_version   = get_transient( 'pfbt_patterns_registered' );

		// Skip if patterns were already registered for this plugin version.
		if ( $cached_version === $patterns_version ) {
			return;
		}

		$instance = self::instance();
		$formats  = PFBT_Format_Registry::get_all_formats();

		foreach ( $formats as $slug => $format ) {
			// Only create synced patterns, no regular patterns.
			$instance->create_synced_pattern( $slug, $format );
		}

		// Mark patterns as registered for 1 week (they persist in database anyway).
		set_transient( 'pfbt_patterns_registered', $patterns_version, WEEK_IN_SECONDS );
	}

	/**
	 * Force re-registration of patterns
	 *
	 * Called on plugin activation to ensure patterns are up to date.
	 *
	 * @since 1.1.3
	 */
	public static function force_register_patterns() {
		delete_transient( 'pfbt_patterns_registered' );
		self::register_all_patterns();
	}

	/**
	 * Create or update synced reusable block for pattern
	 *
	 * Creates a wp_block post type (reusable block) for the pattern.
	 * This allows the pattern to be synced - when admin edits it,
	 * all instances update automatically.
	 *
	 * An existing pattern is updated only while it's untouched. One the
	 * site owner edited or renamed is never overwritten.
	 *
	 * @since 1.0.0
	 *
	 * @param string $slug   Format slug.
	 * @param array  $format Format definition.
	 */
	private function create_synced_pattern( $slug, $format ) {
		$pattern_file = PFBT_PLUGIN_DIR . 'patterns/' . $slug . '.php';

		if ( ! file_exists( $pattern_file ) ) {
			return;
		}

		// Load pattern content.
		$pattern_content = $this->load_pattern_file( $pattern_file );

		if ( empty( $pattern_content ) ) {
			return;
		}

		// Create unique slug for the reusable block.
		$block_slug = 'pfpu-' . $slug . '-pattern';

		// Check if reusable block already exists.
		$existing_block = get_page_by_path( $block_slug, OBJECT, 'wp_block' );

		$block_title = sprintf(
			/* translators: %s: Format name */
			__( 'PFBT %s Post Format', 'post-formats-for-block-themes' ),
			$format['name']
		);

		if ( $existing_block ) {
			if ( ! $this->is_untouched( $existing_block, $slug, $block_title ) ) {
				return;
			}

			$block_id = $existing_block->ID;

			// PERFORMANCE: Only update if something changed, so no needless
			// revision is created. Status and slug aren't sent, so an
			// unpublished pattern stays unpublished.
			if ( trim( $existing_block->post_content ) !== trim( $pattern_content ) || $existing_block->post_title !== $block_title ) {
				wp_update_post(
					array(
						'ID'           => $block_id,
						'post_title'   => $block_title,
						'post_content' => $pattern_content,
					)
				);
			}
		} else {
			// Create new reusable block.
			$block_data = array(
				'post_title'   => $block_title,
				'post_content' => $pattern_content,
				'post_status'  => 'publish',
				'post_type'    => 'wp_block',
				'post_name'    => $block_slug,
			);
			$block_id   = wp_insert_post( $block_data );

			if ( ! $block_id ) {
				return;
			}

			// Add metadata to identify this as a post format pattern.
			update_post_meta( $block_id, '_pfpu_post_format', $slug );

			// Only a new pattern gets the category. After that it's the owner's choice.
			$this->assign_pattern_category( $block_id );
		}

		// Read the pattern back: WordPress can change text as it saves it.
		update_post_meta( $block_id, self::SAVED_META, $this->fingerprint( get_post( $block_id ) ) );
	}

	/**
	 * Whether a synced pattern is still exactly what the plugin saved
	 *
	 * Unknown counts as edited, so the owner's version is kept.
	 *
	 * @since 1.2.1
	 *
	 * @param WP_Post $block       Synced pattern.
	 * @param string  $slug        Format slug.
	 * @param string  $block_title Title the plugin gives this pattern.
	 * @return bool
	 */
	private function is_untouched( $block, $slug, $block_title ) {
		$saved = get_post_meta( $block->ID, self::SAVED_META, true );

		if ( $saved ) {
			return $this->fingerprint( $block ) === $saved;
		}

		// Releases up to 1.2.0 kept no record. Only an exact match with text
		// one of them saved proves that nobody edited this pattern. Its dates
		// don't: importing a pattern sets both to the same time.
		$released = require PFBT_PLUGIN_DIR . 'includes/released-pattern-hashes.php';

		return $block->post_title === $block_title
			&& in_array( md5( trim( $block->post_content ) ), $released[ $slug ] ?? array(), true );
	}

	/**
	 * Fingerprint of a synced pattern's title and content
	 *
	 * @since 1.2.1
	 *
	 * @param WP_Post $block Synced pattern.
	 * @return string
	 */
	private function fingerprint( $block ) {
		return md5( $block->post_title . "\n" . trim( $block->post_content ) );
	}

	/**
	 * Put a new synced pattern in the Post formats category
	 *
	 * @since 1.2.1
	 *
	 * @param int $block_id Synced pattern ID.
	 */
	private function assign_pattern_category( $block_id ) {
		$category_term = get_term_by( 'slug', 'post-formats', 'wp_pattern_category' );

		if ( ! $category_term ) {
			$category_term = wp_insert_term(
				__( 'Post formats', 'post-formats-for-block-themes' ),
				'wp_pattern_category',
				array( 'slug' => 'post-formats' )
			);
		}

		if ( ! is_wp_error( $category_term ) ) {
			$term_id = is_array( $category_term ) ? $category_term['term_id'] : $category_term->term_id;
			wp_set_object_terms( $block_id, $term_id, 'wp_pattern_category' );
		}
	}

	/**
	 * Load pattern file
	 *
	 * Includes the pattern PHP file and returns the rendered content.
	 *
	 * @since 1.0.0
	 *
	 * @param string $file_path Path to pattern file.
	 * @return string Pattern content.
	 */
	private function load_pattern_file( $file_path ) {
		ob_start();
		include $file_path;
		return ob_get_clean();
	}

	/**
	 * Get pattern content
	 *
	 * Returns the rendered content for a specific pattern.
	 *
	 * @since 1.0.0
	 *
	 * @param string $slug Format slug.
	 * @return string|false Pattern content or false if not found.
	 */
	public static function get_pattern( $slug ) {
		$instance = self::instance();

		$pattern_file = PFBT_PLUGIN_DIR . 'patterns/' . $slug . '.php';

		if ( file_exists( $pattern_file ) ) {
			return $instance->load_pattern_file( $pattern_file );
		}

		return false;
	}

	/**
	 * Insert pattern blocks into post
	 *
	 * Helper method to programmatically insert pattern blocks
	 * into post content. Used by format switcher.
	 *
	 * @since 1.0.0
	 *
	 * @param string $pattern_content Pattern HTML/block markup.
	 * @param string $existing_content Existing post content (optional).
	 * @param string $mode 'replace' or 'prepend'. Default 'replace'.
	 * @return string New post content.
	 */
	public static function insert_pattern( $pattern_content, $existing_content = '', $mode = 'replace' ) {
		if ( 'replace' === $mode ) {
			return $pattern_content;
		}

		if ( 'prepend' === $mode ) {
			return $pattern_content . "\n\n" . $existing_content;
		}

		return $existing_content;
	}

	/**
	 * Check if pattern has locked blocks
	 *
	 * Analyzes pattern content to determine if it contains locked blocks.
	 *
	 * @since 1.0.0
	 *
	 * @param string $pattern_content Pattern HTML/block markup.
	 * @return bool True if pattern contains locked blocks.
	 */
	public static function has_locked_blocks( $pattern_content ) {
		return strpos( $pattern_content, '"lock"' ) !== false;
	}

	/**
	 * Get all registered pattern names
	 *
	 * @since 1.0.0
	 * @return array Array of pattern names (prefixed with 'pfpu/').
	 */
	public static function get_pattern_names() {
		$formats = PFBT_Format_Registry::get_all_formats();
		$names   = array();

		foreach ( $formats as $slug => $format ) {
			$names[] = 'pfpu/' . $slug;
		}

		return $names;
	}

	/**
	 * Get synced pattern block ID for a format
	 *
	 * Returns the wp_block post ID for a synced pattern.
	 *
	 * @since 1.0.0
	 *
	 * @param string $slug Format slug.
	 * @return int|false Block ID or false if not found.
	 */
	public static function get_synced_pattern_id( $slug ) {
		$block_slug = 'pfpu-' . $slug . '-pattern';
		$block      = get_page_by_path( $block_slug, OBJECT, 'wp_block' );

		return $block ? $block->ID : false;
	}

	/**
	 * Get synced pattern block reference markup
	 *
	 * Returns the block markup to reference a synced pattern.
	 *
	 * @since 1.0.0
	 *
	 * @param string $slug Format slug.
	 * @return string|false Block reference markup or false if not found.
	 */
	public static function get_synced_pattern_reference( $slug ) {
		$block_id = self::get_synced_pattern_id( $slug );

		if ( ! $block_id ) {
			return false;
		}

		return sprintf( '<!-- wp:block {"ref":%d} /-->', $block_id );
	}

	/**
	 * Clean up old pattern registrations and categories
	 *
	 * Removes old category terms and unregisters regular patterns.
	 *
	 * @since 1.0.0
	 */
	public static function cleanup_old_patterns() {
		// Unregister old category with uppercase 'F'.
		unregister_block_pattern_category( 'pfbt-post-formats' );

		// Delete old taxonomy term if it exists.
		$old_term = get_term_by( 'slug', 'pfbt-post-formats', 'wp_pattern_category' );
		if ( $old_term ) {
			wp_delete_term( $old_term->term_id, 'wp_pattern_category' );
		}

		// Unregister regular patterns (they're registered as 'pfpu/{slug}').
		$formats = PFBT_Format_Registry::get_all_formats();
		foreach ( $formats as $slug => $format ) {
			unregister_block_pattern( 'pfpu/' . $slug );
		}
	}
}
