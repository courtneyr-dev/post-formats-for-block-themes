<?php
/**
 * Plugin Name: Post Formats for Block Themes
 * Plugin URI: https://wordpress.org/plugins/post-formats-for-block-themes/
 * Description: Modernizes WordPress post formats for block themes with format-specific patterns, auto-detection, and enhanced editor experience.
 * Version: 1.1.12
 * Requires at least: 6.9
 * Requires PHP: 8.2
 * Author: Courtney Robertson
 * Author URI: https://profiles.wordpress.org/courane01/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: post-formats-for-block-themes
 * Domain Path: /languages
 *
 * @package PostFormatsBlockThemes
 *
 * Accessibility Implementation:
 * - All UI components use semantic HTML and ARIA labels
 * - Modal dialogs support keyboard navigation and focus management
 * - Format selection interface is fully keyboard accessible
 * - Editor components use WordPress accessible components
 * - All strings are translatable with proper text domain
 *
 * Translation Support:
 * - Text Domain: post-formats-for-block-themes
 * - All user-facing strings wrapped in translation functions
 * - JavaScript translations loaded via wp_set_script_translations()
 * - RTL language support included
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin constants
 */
define( 'PFBT_VERSION', '1.1.12' );
define( 'PFBT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PFBT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'PFBT_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Whether the plugin serves its legacy single-format-* templates.
 *
 * A plain function so it works before the plugin's classes load (an
 * opted-in caller at plugins_loaded:1 gets the right answer).
 *
 * @since 1.2.0
 *
 * @return bool
 */
function pfbt_format_templates_enabled() {
	/**
	 * Whether to serve the plugin's `single-format-*` templates.
	 *
	 * @since 1.2.4
	 * @since 1.2.0 Defaults to false.
	 *
	 * @param bool $register Default false. Return true to add the format
	 *                       templates to template queries, serve them by
	 *                       id, and assign them on save.
	 */
	return (bool) apply_filters( 'pfbt_register_format_templates', false );
}

/**
 * Register format template types VERY early to prevent warnings
 *
 * @since 1.0.0
 * @param array $template_types Registered template types.
 * @return array Modified template types.
 */
function pfbt_register_template_types_early( $template_types ) {
	// Legacy format template types exist only while those templates are served (1.2.0+).
	if ( ! pfbt_format_templates_enabled() ) {
		return $template_types;
	}

	$format_types = array(
		'single-format-aside',
		'single-format-gallery',
		'single-format-link',
		'single-format-image',
		'single-format-quote',
		'single-format-status',
		'single-format-video',
		'single-format-audio',
		'single-format-chat',
	);

	foreach ( $format_types as $type ) {
		if ( ! isset( $template_types[ $type ] ) ) {
			$format                  = str_replace( 'single-format-', '', $type );
			$format_name             = ucfirst( $format );
			$template_types[ $type ] = array(
				'title'       => sprintf( '%s Format', $format_name ),
				'description' => sprintf( 'Displays posts with the %s post format', $format_name ),
			);
		}
	}

	return $template_types;
}
add_filter( 'default_template_types', 'pfbt_register_template_types_early', 1 );

/**
 * Hide format templates from template chooser dropdown
 *
 * NOTE: This filtering is handled by the rest_prepare_wp_template filter
 * in includes/class-format-styles.php for block themes.
 * The theme_post_templates filter is only for classic themes and causes
 * conflicts with block theme template handling.
 *
 * @since 1.1.1
 */

/**
 * Suppress core's template-type warning for the legacy format templates.
 *
 * WordPress core's get_block_templates() checks template types before
 * the default_template_types filter runs, causing "Undefined array key"
 * warnings for plugin-registered template types. Only that warning, for
 * a single-format-* type raised in block-template.php while format
 * templates are on, is suppressed. Every other error goes to the
 * handler that was installed before this one (Query Monitor, Sentry,
 * a test runner), or to PHP's own handler when there was none.
 *
 * @since 1.0.0
 * @since 1.2.0 A named function that chains to the previous handler.
 *
 * @param int    $errno   Error level.
 * @param string $errstr  Message.
 * @param string $errfile File.
 * @param int    $errline Line.
 * @return bool True when the error is handled.
 */
function pfbt_suppress_format_template_type_warning( $errno, $errstr, $errfile, $errline ) {
	if (
		E_WARNING === $errno &&
		pfbt_format_templates_enabled() &&
		false !== strpos( $errfile, 'block-template.php' ) &&
		false !== strpos( $errstr, 'single-format-' ) &&
		( false !== strpos( $errstr, 'Undefined array key' ) || false !== strpos( $errstr, 'Undefined index' ) )
	) {
		return true;
	}

	$previous = $GLOBALS['pfbt_previous_error_handler'] ?? null;
	if ( is_callable( $previous ) ) {
		return (bool) call_user_func( $previous, $errno, $errstr, $errfile, $errline );
	}
	return false;
}

/**
 * Install the template-type warning handler when format templates are on.
 *
 * Runs on after_setup_theme at priority 0, after the theme's
 * functions.php can opt in, and keeps the handler it replaces so
 * pfbt_suppress_format_template_type_warning() can pass errors on.
 *
 * @since 1.2.0
 *
 * @return bool Whether a handler was installed.
 */
function pfbt_install_format_template_warning_handler() {
	if ( ! pfbt_format_templates_enabled() ) {
		return false;
	}
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Suppresses one core warning; every other error is passed to the previous handler.
	$GLOBALS['pfbt_previous_error_handler'] = set_error_handler( 'pfbt_suppress_format_template_type_warning' );
	return true;
}
/**
 * Install the warning handler after themes can opt in.
 *
 * @since 1.2.0
 *
 * @return void
 */
function pfbt_maybe_install_format_template_warning_handler() {
	pfbt_install_format_template_warning_handler();
}
add_action( 'after_setup_theme', 'pfbt_maybe_install_format_template_warning_handler', 0 );

/**
 * Load plugin text domain for translations
 *
 * Note: WordPress.org automatically loads translations for plugins,
 * so load_plugin_textdomain() is not needed when hosted on WordPress.org.
 *
 * @since 1.0.0
 * @deprecated WordPress handles translations automatically
 */

/**
 * Include required files
 *
 * @since 1.0.0
 */
function pfbt_include_files() {
	require_once PFBT_PLUGIN_DIR . 'includes/class-format-registry.php';
	require_once PFBT_PLUGIN_DIR . 'includes/class-format-detector.php';
	require_once PFBT_PLUGIN_DIR . 'includes/class-pattern-manager.php';
	require_once PFBT_PLUGIN_DIR . 'includes/class-block-locker.php';
	require_once PFBT_PLUGIN_DIR . 'includes/class-repair-tool.php';
	require_once PFBT_PLUGIN_DIR . 'includes/class-media-player-integration.php';
	require_once PFBT_PLUGIN_DIR . 'includes/class-format-styles.php';
	require_once PFBT_PLUGIN_DIR . 'includes/class-format-classes.php';
	require_once PFBT_PLUGIN_DIR . 'includes/class-link-meta.php';
	require_once PFBT_PLUGIN_DIR . 'includes/class-format-helpers.php';
	require_once PFBT_PLUGIN_DIR . 'includes/class-block-templates.php';
	require_once PFBT_PLUGIN_DIR . 'includes/class-format-archive-variations.php';
	require_once PFBT_PLUGIN_DIR . 'includes/class-admin-columns.php';
	require_once PFBT_PLUGIN_DIR . 'includes/class-pfbt-a11y-output.php';

	// Feature flags and Abilities API (v1.2.0+).
	require_once PFBT_PLUGIN_DIR . 'includes/class-pfbt-feature-flags.php';
	require_once PFBT_PLUGIN_DIR . 'includes/class-pfbt-abilities-manager.php';
	require_once PFBT_PLUGIN_DIR . 'includes/class-abilities-formats.php';

	// IndieWeb integrations (v1.2.0+).
	require_once PFBT_PLUGIN_DIR . 'includes/mf2/class-pfbt-format-mf2.php';
	require_once PFBT_PLUGIN_DIR . 'includes/webmention/class-pfbt-webmention-context.php';
	require_once PFBT_PLUGIN_DIR . 'includes/posse/class-pfbt-posse-transformer.php';

	// ActivityPub integration (v1.2.0+).
	require_once PFBT_PLUGIN_DIR . 'includes/activitypub/class-pfbt-activitypub-transformer.php';

	// Post Kinds integration (v1.2.0+).
	require_once PFBT_PLUGIN_DIR . 'includes/post-kinds/class-pfbt-post-kinds-integration.php';

	// Block Bindings source (v1.2.0+).
	require_once PFBT_PLUGIN_DIR . 'includes/class-block-bindings-formats.php';

	// Image + Gallery block style variations (v2.1.0+, opt-in).
	require_once PFBT_PLUGIN_DIR . 'includes/class-pfbt-block-style-registry.php';

	// Icon set picker (v2.3.0+).
	require_once PFBT_PLUGIN_DIR . 'includes/class-pfbt-icon-set.php';
	require_once PFBT_PLUGIN_DIR . 'includes/class-pfbt-settings-page.php';

	// Format Badge block (v1.2.0+).
	require_once PFBT_PLUGIN_DIR . 'blocks/format-badge/format-badge.php';

	// Format Icon block (v2.0+).
	// Registration in index.php; render template in format-icon.php (loaded
	// by WordPress per render via block.json's render directive).
	require_once PFBT_PLUGIN_DIR . 'blocks/format-icon/index.php';

	// Include Chat Log block (integrated).
	// This provides the chatlog/conversation block for the Chat post format.
	require_once PFBT_PLUGIN_DIR . 'blocks/chatlog/chatlog-block.php';

	// Include Post Format Block (integrated).
	// Forked from: https://wordpress.org/plugins/post-format-block/
	// This provides a block variation to display post formats in block themes.
	require_once PFBT_PLUGIN_DIR . 'blocks/post-format-block/post-format-block.php';
}
add_action( 'plugins_loaded', 'pfbt_include_files' );

/**
 * Initialize plugin
 *
 * Registers theme support for all 10 post formats and initializes
 * plugin components. Safely merges with existing theme format support
 * to avoid conflicts.
 *
 * @since 1.0.0
 */
function pfbt_init() {
	// Get existing post format support from theme.
	$existing_formats = get_theme_support( 'post-formats' );

	// Plugin's required formats.
	$plugin_formats = array(
		'aside',
		'gallery',
		'link',
		'image',
		'quote',
		'status',
		'video',
		'audio',
		'chat',
	);

	if ( false === $existing_formats ) {
		// Theme has no post format support - add all plugin formats.
		add_theme_support( 'post-formats', $plugin_formats );
	} else {
		// Theme has some post format support - merge with plugin formats.
		$theme_formats  = is_array( $existing_formats[0] ) ? $existing_formats[0] : array();
		$merged_formats = array_unique( array_merge( $theme_formats, $plugin_formats ) );
		add_theme_support( 'post-formats', $merged_formats );
	}

	// Initialize plugin classes.
	PFBT_Format_Registry::instance();
	PFBT_Format_Detector::instance();
	PFBT_Pattern_Manager::instance();
	PFBT_Block_Locker::instance();
	PFBT_Format_Archive_Variations::instance();
	add_action( 'added_term_relationship', array( 'PFBT_Repair_Tool', 'clear_undo_on_format_change' ), 10, 3 );
	add_action( 'deleted_term_relationships', array( 'PFBT_Repair_Tool', 'clear_undo_on_format_change' ), 10, 3 );
	PFBT_Admin_Columns::instance();

	// 1.1.8: front-end-only accessibility output filters.
	PFBT_A11y_Output::instance();

	// 2.0: post + body class additions (replaces the body_class filter
	// in PFBT_Format_Styles::init(), which is now a deprecated stub).
	PFBT_Format_Classes::instance();

	// 2.0: register _pfbt_link_url post meta + Bookmark Card fallback.
	// Wires the external-URL meta that the link display pattern's
	// post-title binds to via Block Bindings (key: link_url).
	PFBT_Link_Meta::instance();

	// 2.0: opt-in single + archive block templates per format. Gated
	// behind the pfbt_use_block_templates option (default false) +
	// matching filter. Inactive when option is off — no hierarchy
	// disruption, no template registrations.
	PFBT_Block_Templates::instance();

	// Initialize Block Bindings source (v1.2.0+).
	if ( PFBT_Feature_Flags::has_block_bindings() ) {
		PFBT_Block_Bindings_Formats::instance();
	}

	// Initialize block style variation registry. The registry serves both
	// the v2.1.0 image+gallery variations and the v2.2.0 quote+pullquote
	// variations. Each set is gated behind its own independent flag inside
	// the registry's register() method, so installs that enable only one
	// pay zero cost for the other.
	if (
		PFBT_Feature_Flags::has_image_gallery_styles() ||
		PFBT_Feature_Flags::has_quote_styles()
	) {
		PFBT_Block_Style_Registry::instance()->init();
	}

	// Initialize Abilities API integration (v1.2.0+).
	if ( PFBT_Feature_Flags::has_abilities_api() ) {
		PFBT_Abilities_Manager::instance();
	}

	// Initialize IndieWeb integration (v1.2.0+).
	if ( PFBT_Feature_Flags::has_indieweb() ) {
		PFBT_Format_Mf2::instance();
	}

	// Initialize ActivityPub integration (v1.2.0+).
	// Works when ActivityPub plugin is installed.
	PFBT_ActivityPub_Transformer::instance();

	// Initialize Post Kinds integration (v1.2.0+).
	// Works when Post Kinds plugin is installed.
	PFBT_Post_Kinds_Integration::instance();

	// Icon set picker (v2.3.0+). Hooks the active set into the existing
	// pfbt_format_icon_sprite_url filter at priority 5 so theme overrides
	// at priority 10+ continue to win. Settings page registers under
	// Settings → Post Formats.
	PFBT_Icon_Set::register_filter();
	PFBT_Settings_Page::init();
}
add_action( 'after_setup_theme', 'pfbt_init', 99 );

/**
 * Enqueue editor assets
 *
 * Loads JavaScript for the block editor, including:
 * - Format selection modal
 * - Format switcher sidebar
 * - Status paragraph validation
 *
 * @since 1.0.0
 */
function pfbt_enqueue_editor_assets() {
	$screen = get_current_screen();

	// Only load on post editor screens.
	// Check both post_type and base to handle various editor contexts.
	if ( ! $screen ) {
		return;
	}

	// Allow post editor (edit/add), site editor, and block editor contexts for posts.
	$is_post_editor = 'post' === $screen->post_type;
	$is_post_base   = in_array( $screen->base, array( 'post', 'post-new' ), true );

	if ( ! $is_post_editor && ! $is_post_base ) {
		return;
	}

	// Load asset file with dependencies.
	$asset_path = PFBT_PLUGIN_DIR . 'build/index.asset.php';
	if ( ! file_exists( $asset_path ) ) {
		return;
	}
	$asset_file = include $asset_path;
	if ( ! is_array( $asset_file ) ) {
		return;
	}

	// Editor script.
	wp_enqueue_script(
		'pfpu-editor',
		PFBT_PLUGIN_URL . 'build/index.js',
		isset( $asset_file['dependencies'] ) ? $asset_file['dependencies'] : array(),
		isset( $asset_file['version'] ) ? $asset_file['version'] : PFBT_VERSION,
		true
	);

	// Load JavaScript translations.
	wp_set_script_translations(
		'pfpu-editor',
		'post-formats-for-block-themes',
		PFBT_PLUGIN_DIR . 'languages'
	);

	// Get pattern content for all formats.
	$patterns = array();
	foreach ( PFBT_Format_Registry::get_all_formats() as $slug => $format ) {
		$pattern_content = PFBT_Pattern_Manager::get_pattern( $slug );
		if ( $pattern_content ) {
			$patterns[ $slug ] = $pattern_content;
		}
	}

	// Build Post Kinds integration data.
	$post_kinds_data = array(
		'active'       => class_exists( 'PFBT_Post_Kinds_Integration' ) && PFBT_Post_Kinds_Integration::instance()->is_post_kinds_active(),
		'formatToKind' => array(),
		'kindToFormat' => array(),
	);

	if ( $post_kinds_data['active'] ) {
		$post_kinds_data['formatToKind'] = PFBT_Post_Kinds_Integration::instance()->get_all_format_kind_mappings();
		$post_kinds_data['kindToFormat'] = PFBT_Post_Kinds_Integration::instance()->get_all_kind_format_mappings();
	}

	// Pass data to JavaScript.
	wp_localize_script(
		'pfpu-editor',
		'pfbtData',
		array(
			'formats'         => PFBT_Format_Registry::get_all_formats(),
			'patterns'        => $patterns,
			'hasBookmarkCard' => function_exists( 'bookmark_card_register_block' ) || has_block( 'bookmark-card/bookmark-card' ),
			'hasChatLog'      => true, // Chat Log block is now integrated.
			'currentFormat'   => get_post_format() ? get_post_format() : 'standard',
			'postKinds'       => $post_kinds_data,
		)
	);
}
add_action( 'enqueue_block_editor_assets', 'pfbt_enqueue_editor_assets' );

/**
 * Enqueue the status counter stylesheet in the post editor canvas.
 */
function pfbt_enqueue_status_counter_styles() {
	if ( ! is_admin() ) {
		return;
	}

	$screen = get_current_screen();
	if ( ! $screen || 'post' !== $screen->base || ! $screen->is_block_editor() ) {
		return;
	}

	$stylesheet = 'styles/status-counter-editor.css';
	$path       = PFBT_PLUGIN_DIR . $stylesheet;
	if ( ! is_file( $path ) ) {
		return;
	}

	wp_enqueue_style(
		'pfbt-status-counter-editor',
		PFBT_PLUGIN_URL . $stylesheet,
		array(),
		(string) filemtime( $path )
	);
}
add_action( 'enqueue_block_assets', 'pfbt_enqueue_status_counter_styles' );

/**
 * Enqueue frontend styles
 *
 * Loads format-specific styles that use CSS custom properties
 * from theme.json for consistent theming.
 *
 * Themes that ship their own format styling can opt out by returning
 * false from the `pfbt_enqueue_format_styles` filter:
 *
 *     add_filter( 'pfbt_enqueue_format_styles', '__return_false' );
 *
 * The plugin's stylesheet ships with stock WordPress fallback colors
 * (#0073aa, #f0f0f1, #cccccc, etc.) that override branded child-theme
 * palettes when both target the same `.format-X` body-class selectors.
 *
 * @since 1.0.0
 * @since 1.2.3 Added `pfbt_enqueue_format_styles` filter for opt-out.
 */
function pfbt_enqueue_frontend_assets() {
	/**
	 * Whether to enqueue the plugin's frontend format styles.
	 *
	 * Gates BOTH the legacy format-styles.css (1.x stock-color baseline)
	 * AND the 2.0 format-tokens.css (contract-compliant tokens +
	 * structural CSS). Themes that ship their own format styling end-to-end
	 * can opt out of both with one filter.
	 *
	 * @since 1.2.3
	 *
	 * @param bool $enqueue Default true. Return false to skip the enqueues
	 *                      so a child theme's own format styles win.
	 */
	if ( ! apply_filters( 'pfbt_enqueue_format_styles', true ) ) {
		return;
	}

	// 2.0 contract-compliant tokens + structural CSS. Wrapped in
	// @layer pfbt-format-tokens so theme styles always win the cascade.
	// This is the only frontend stylesheet the plugin enqueues — the
	// legacy 1.x format-styles.css was retired in 2.0 (themes own
	// paint; the plugin contributes only structure). Sites upgrading
	// from 1.x see no visible color regression because the tokens
	// default to neutral inheritance — formats inherit normal theme
	// styling unless the theme paints them.
	wp_enqueue_style(
		'pfbt-format-tokens',
		PFBT_PLUGIN_URL . 'styles/format-tokens.css',
		array(),
		PFBT_VERSION
	);
}
add_action( 'wp_enqueue_scripts', 'pfbt_enqueue_frontend_assets' );

/**
 * Add admin menu for repair tool
 *
 * Creates a menu item under Tools for the Post Format Repair tool.
 *
 * @since 1.0.0
 */
function pfbt_add_admin_menu() {
	$hook = add_management_page(
		__( 'Post Format Repair', 'post-formats-for-block-themes' ),
		__( 'Post Format Repair', 'post-formats-for-block-themes' ),
		PFBT_Repair_Tool::CAPABILITY,
		PFBT_Repair_Tool::PAGE_SLUG,
		array( 'PFBT_Repair_Tool', 'render_page' )
	);
	if ( $hook ) {
		add_action( 'load-' . $hook, array( 'PFBT_Repair_Tool', 'handle_submission' ) );
	}
}
add_action( 'admin_menu', 'pfbt_add_admin_menu' );

/**
 * Register the navigation command after Core enqueues the Command Palette.
 */
function pfbt_enqueue_repair_review_command() {
	if ( ! current_user_can( PFBT_Repair_Tool::CAPABILITY ) || ! wp_script_is( 'wp-core-commands', 'enqueued' ) ) {
		return;
	}

	$command = wp_json_encode(
		array(
			'label' => __( 'Open Post Format Repair Review', 'post-formats-for-block-themes' ),
			'url'   => admin_url( 'tools.php?page=' . PFBT_Repair_Tool::PAGE_SLUG ) . '#pfbt-repair-scan-results',
		),
		JSON_HEX_TAG
	);

	wp_add_inline_script(
		'wp-core-commands',
		'(function (config) {'
			. 'wp.data.dispatch(wp.commands.store).registerCommand({'
			. "name: 'post-formats/open-repair-review',"
			. 'label: config.label,'
			. "category: 'view',"
			. 'callback: function (options) { options.close(); window.location.assign(config.url); }'
			. '});'
			. '})(' . $command . ');'
	);
}
add_action( 'admin_enqueue_scripts', 'pfbt_enqueue_repair_review_command', 20 );

/**
 * Enqueue admin styles for repair tool page
 *
 * Properly enqueues styles using the admin_enqueue_scripts hook.
 *
 * @since 1.0.0
 *
 * @param string $hook_suffix The current admin page hook suffix.
 */
function pfbt_enqueue_repair_tool_styles( $hook_suffix ) {
	PFBT_Repair_Tool::enqueue_styles( $hook_suffix );
}
add_action( 'admin_enqueue_scripts', 'pfbt_enqueue_repair_tool_styles' );

/**
 * Register block patterns on activation or upgrade
 *
 * This is the ONLY place patterns are (re)created as synced wp_block
 * posts. pfbt_activate() deliberately does not call this: an activation
 * hook runs via an include_once() of the plugin's main file at the exact
 * moment WordPress activates it, which can happen before this same
 * request's own 'plugins_loaded' has fired pfbt_include_files() again —
 * so PFBT_Pattern_Manager is not guaranteed to be loaded yet at
 * activation time. Storing pfbt_version at activation would also be
 * wrong on its own: PFBT_Pattern_Manager::register_all_patterns() no-ops
 * outside admin/ajax/REST context, so a WP-CLI or Playground activation
 * would record the version without ever creating a pattern, and this
 * function would then never retry.
 *
 * Runs on admin_init — by then classes are loaded via the normal
 * 'plugins_loaded' → pfbt_include_files() path, and is_admin() is true —
 * rather than on every front-end 'init' request, since a DB write should
 * not be triggered by an untrusted, unauthenticated request context.
 *
 * The is_admin() check below is not redundant with the admin_init hook
 * name: a third party can fire 'admin_init' outside wp-admin (WP-CLI's
 * bootstrap does, and so does this plugin's own test suite unless a
 * test explicitly calls set_current_screen()). PFBT_Pattern_Manager::
 * register_all_patterns() already no-ops in that case, so without this
 * check pfbt_version would still get recorded — stranding the site on a
 * version number with no patterns actually created for it, and with
 * pfbt_maybe_upgrade() then skipping every future admin_init because
 * the version already "matches".
 *
 * @since 1.1.7
 */
function pfbt_maybe_upgrade() {
	if ( ! is_admin() ) {
		return;
	}

	if ( get_option( 'pfbt_version' ) === PFBT_VERSION ) {
		return;
	}

	PFBT_Pattern_Manager::force_register_patterns();
	update_option( 'pfbt_version', PFBT_VERSION );
}
add_action( 'admin_init', 'pfbt_maybe_upgrade' );

/**
 * Deprecated: pattern registration moved to pfbt_maybe_upgrade()
 * (admin_init) and no longer runs from a named, callable trigger at
 * activation. Kept only so a third party still calling this function by
 * name does not fatal.
 *
 * Guards on class_exists() rather than assuming PFBT_Pattern_Manager is
 * loaded: a caller invoking this function by name has no guarantee
 * they're doing so from a point in the request where pfbt_include_files()
 * has already run, which is the exact loading hazard this whole fix is
 * about — this wrapper existing to prevent a fatal shouldn't itself risk
 * one. Calls register_all_patterns(), not force_register_patterns(): the
 * latter unconditionally deletes the pfbt_patterns_registered transient
 * before running, so every call — regardless of whether patterns are
 * already current — forces a full re-registration pass. That's a
 * behavior change from this function's original, transient-gated body,
 * not something a caller reaching for the old name would expect.
 *
 * @since 1.0.0
 * @deprecated 1.1.7 Use PFBT_Pattern_Manager::register_all_patterns().
 */
function pfbt_register_patterns() {
	_deprecated_function( __FUNCTION__, '1.1.7', 'PFBT_Pattern_Manager::register_all_patterns()' );

	if ( ! class_exists( 'PFBT_Pattern_Manager' ) ) {
		return;
	}

	PFBT_Pattern_Manager::register_all_patterns();
}

/**
 * Activation hook
 *
 * Runs when the plugin is activated. Checks for minimum requirements
 * and sets up initial options.
 *
 * @since 1.0.0
 */
function pfbt_activate() {
	// Check WordPress version.
	if ( version_compare( get_bloginfo( 'version' ), '6.9', '<' ) ) {
		deactivate_plugins( PFBT_PLUGIN_BASENAME );
		wp_die(
			esc_html__( 'Post Formats for Block Themes requires WordPress 6.9 or higher.', 'post-formats-for-block-themes' ),
			esc_html__( 'Plugin Activation Error', 'post-formats-for-block-themes' ),
			array( 'back_link' => true )
		);
	}

	// Check for block theme.
	if ( ! wp_is_block_theme() ) {
		deactivate_plugins( PFBT_PLUGIN_BASENAME );
		wp_die(
			esc_html__( 'Post Formats for Block Themes requires a block theme. Classic themes are not supported.', 'post-formats-for-block-themes' ),
			esc_html__( 'Plugin Activation Error', 'post-formats-for-block-themes' ),
			array( 'back_link' => true )
		);
	}

	// Set default options. Deliberately not pfbt_version: pattern
	// creation and the version write both happen in pfbt_maybe_upgrade()
	// on the first admin_init after this request — see that function's
	// docblock for why activation itself cannot safely do either.
	add_option( 'pfbt_activated_time', time() );
}
register_activation_hook( __FILE__, 'pfbt_activate' );

/**
 * Deactivation hook
 *
 * Runs when the plugin is deactivated. Cleanup tasks.
 *
 * @since 1.0.0
 */
function pfbt_deactivate() {
	// Cleanup transients.
	delete_transient( 'pfbt_bookmark_card_available' );
	delete_transient( 'pfbt_chatlog_block_available' );
	delete_transient( 'pfbt_patterns_registered' );

	// Force pfbt_maybe_upgrade() to re-register patterns on the next
	// admin_init after reactivation, so a synced pattern the site owner
	// hand-deleted while the plugin was off gets restored — the same
	// outcome 1.1.6 got from clearing the (then version-agnostic)
	// pfbt_patterns_registered transient above. Since 1.1.7 gates
	// registration on pfbt_version rather than that transient, clearing
	// the transient alone wouldn't trigger a re-run if the version was
	// already current; clearing the version option is what reproduces
	// the trigger.
	delete_option( 'pfbt_version' );
}
register_deactivation_hook( __FILE__, 'pfbt_deactivate' );

/**
 * Add plugin action links
 *
 * Adds a "Settings" link to the plugin's row on the Plugins page
 * that links to the Post Format Repair tool.
 *
 * @since 1.1.3
 *
 * @param array $links Existing plugin action links.
 * @return array Modified plugin action links.
 */
function pfbt_plugin_action_links( $links ) {
	$settings_link = sprintf(
		'<a href="%s">%s</a>',
		esc_url( admin_url( 'tools.php?page=pfbt-repair-tool' ) ),
		esc_html__( 'Settings', 'post-formats-for-block-themes' )
	);
	array_unshift( $links, $settings_link );
	return $links;
}
add_filter( 'plugin_action_links_' . PFBT_PLUGIN_BASENAME, 'pfbt_plugin_action_links' );

/**
 * Limit revisions for wp_block post type
 *
 * Synced patterns are stored as wp_block posts. Limit revisions
 * to prevent database bloat from pattern updates.
 *
 * @since 1.1.3
 *
 * @param int     $num  Number of revisions to keep.
 * @param WP_Post $post The post object.
 * @return int Modified number of revisions.
 */
function pfbt_limit_wp_block_revisions( $num, $post ) {
	if ( 'wp_block' === $post->post_type ) {
		return 3;
	}
	return $num;
}
add_filter( 'wp_revisions_to_keep', 'pfbt_limit_wp_block_revisions', 10, 2 );
