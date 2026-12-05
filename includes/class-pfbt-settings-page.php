<?php
/**
 * Post Formats for Block Themes — Admin settings page.
 *
 * Adds Settings → Post Formats. Currently houses one option (icon set
 * picker, v2.3.0). Future settings can extend the same page.
 *
 * Accessibility decisions:
 * - Radio inputs grouped inside a <fieldset> with a <legend> so screen
 *   readers announce the group purpose before each option.
 * - Each option label contains BOTH a visible icon preview AND the
 *   set's human name so users with low vision and users with screen
 *   readers both get a complete description.
 * - Icon preview SVGs are aria-hidden; the accessible name comes from
 *   the label text. Pure decoration shouldn't double-announce.
 * - Form actions go through the WP Settings API (nonce + capability
 *   handled by options.php).
 * - Keyboard-only navigation tested: tab focuses each radio, space
 *   selects, enter submits the form.
 *
 * @package PostFormatsBlockThemes
 * @since 2.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings page for Post Formats for Block Themes.
 */
class PFBT_Settings_Page {

	/**
	 * Settings page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'pfbt-settings';

	/**
	 * Capability required to view + change settings.
	 *
	 * @var string
	 */
	const CAPABILITY = 'manage_options';

	/**
	 * Hook everything up.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu_page' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
	}

	/**
	 * Register the Settings → Post Formats menu entry.
	 */
	public static function add_menu_page() {
		add_options_page(
			__( 'Post Formats', 'post-formats-for-block-themes' ),
			__( 'Post Formats', 'post-formats-for-block-themes' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Hook the Settings API entries.
	 */
	public static function register_settings() {
		PFBT_Icon_Set::register_setting();

		add_settings_section(
			'pfbt_icon_section',
			__( 'Format icons', 'post-formats-for-block-themes' ),
			array( __CLASS__, 'render_icon_section_intro' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			PFBT_Icon_Set::OPTION_KEY,
			__( 'Icon set', 'post-formats-for-block-themes' ),
			array( __CLASS__, 'render_icon_set_picker' ),
			self::PAGE_SLUG,
			'pfbt_icon_section',
			array( 'label_for' => PFBT_Icon_Set::OPTION_KEY . '_hand-drawn' )
		);

		PFBT_Format_Policy::register_setting();

		add_settings_section(
			'pfbt_format_policy_section',
			__( 'Format ownership', 'post-formats-for-block-themes' ),
			array( __CLASS__, 'render_format_policy_intro' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			PFBT_Format_Policy::OPTION,
			__( 'Daymark Marks', 'post-formats-for-block-themes' ),
			array( __CLASS__, 'render_format_policy_field' ),
			self::PAGE_SLUG,
			'pfbt_format_policy_section'
		);
	}

	/**
	 * Explain what the format ownership setting changes.
	 */
	public static function render_format_policy_intro() {
		echo '<p>' . esc_html__( 'Choose who sets the post format of posts created in Daymark. Ordinary posts keep automatic format detection either way. Editing a Mark in Daymark sets its format again, replacing a format picked for it in WordPress.', 'post-formats-for-block-themes' ) . '</p>';
	}

	/**
	 * Render the Daymark format policy radios.
	 */
	public static function render_format_policy_field() {
		$active  = PFBT_Format_Policy::sanitize( get_option( PFBT_Format_Policy::OPTION, PFBT_Format_Policy::POST_FORMATS ) );
		$choices = array(
			PFBT_Format_Policy::POST_FORMATS => __( 'Post Formats: classify each Mark from its first block, so a photo and video Mark becomes Image', 'post-formats-for-block-themes' ),
			PFBT_Format_Policy::DAYMARK      => __( 'Daymark: keep the format Daymark assigns, so a photo and video Mark stays Standard', 'post-formats-for-block-themes' ),
		);
		?>
		<fieldset>
			<legend class="screen-reader-text"><?php esc_html_e( 'Daymark Marks', 'post-formats-for-block-themes' ); ?></legend>
			<?php foreach ( $choices as $value => $label ) : ?>
				<p>
					<label>
						<input type="radio" name="<?php echo esc_attr( PFBT_Format_Policy::OPTION ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $value, $active ); ?> />
						<?php echo esc_html( $label ); ?>
					</label>
				</p>
			<?php endforeach; ?>
		</fieldset>
		<?php
	}

	/**
	 * Section intro paragraph — explains what the Format Icon block uses.
	 */
	public static function render_icon_section_intro() {
		echo '<p>' . esc_html__( 'Pick the icon style used by the Format Icon block. Switching sets is instant; no posts need to be re-saved. Themes that filter icons directly via pfbt_format_badge_icon will continue to override your choice — this picker controls what the plugin renders by default.', 'post-formats-for-block-themes' ) . '</p>';
	}

	/**
	 * Render the icon-set picker — fieldset + radios with previews.
	 */
	public static function render_icon_set_picker() {
		$active = PFBT_Icon_Set::get_active_set_slug();
		$sets   = PFBT_Icon_Set::get_available_sets();
		?>
		<fieldset class="pfbt-icon-set-picker">
			<legend class="screen-reader-text"><?php esc_html_e( 'Select the icon set', 'post-formats-for-block-themes' ); ?></legend>

			<?php foreach ( $sets as $slug => $label ) : ?>
				<?php
				$input_id    = PFBT_Icon_Set::OPTION_KEY . '_' . $slug;
				$sprite_url  = PFBT_Icon_Set::get_sprite_url( $slug );
				$is_selected = ( $slug === $active );
				?>
				<label for="<?php echo esc_attr( $input_id ); ?>" class="pfbt-icon-set-option<?php echo $is_selected ? ' is-selected' : ''; ?>">
					<input
						type="radio"
						id="<?php echo esc_attr( $input_id ); ?>"
						name="<?php echo esc_attr( PFBT_Icon_Set::OPTION_KEY ); ?>"
						value="<?php echo esc_attr( $slug ); ?>"
						<?php checked( $slug, $active ); ?>
					/>
					<span class="pfbt-icon-set-option__label"><?php echo esc_html( $label ); ?></span>
					<span class="pfbt-icon-set-option__preview" aria-hidden="true">
						<?php
						$preview_formats = array( 'aside', 'audio', 'chat', 'gallery', 'image', 'link', 'quote', 'status', 'video' );
						foreach ( $preview_formats as $format ) :
							?>
							<svg viewBox="0 0 24 24" width="28" height="28" focusable="false" aria-hidden="true">
								<use href="<?php echo esc_url( $sprite_url ); ?>#pfbt-format-icon-<?php echo esc_attr( $format ); ?>"></use>
							</svg>
						<?php endforeach; ?>
					</span>
				</label>
			<?php endforeach; ?>
		</fieldset>

		<?php
	}

	/**
	 * Render the page wrapper — calls the WP Settings API to print sections + fields.
	 */
	public static function render_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'post-formats-for-block-themes' ) );
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php settings_errors(); ?>

			<form action="options.php" method="post">
				<?php
				settings_fields( 'pfbt_settings' );
				do_settings_sections( self::PAGE_SLUG );
				submit_button( __( 'Save changes', 'post-formats-for-block-themes' ) );
				?>
			</form>
			<p><a href="<?php echo esc_url( 'https://github.com/courtneyr-dev/indieweb-test-data/tree/main/cases/post-formats' ); ?>"><?php esc_html_e( 'WordPress post format test cases', 'post-formats-for-block-themes' ); ?></a></p>
		</div>
		<?php
	}
}
