<?php
/**
 * Global runtime hooks follow the format-template opt-in.
 *
 * The template-type warning handler installs only with templates on,
 * after themes can opt in, and passes every other error to the handler
 * that was there before it. The opt-in check works before the plugin's
 * classes load. The template-meta watcher does nothing with templates off.
 *
 * @package PostFormatsBlockThemes
 */

/**
 * Class Test_Template_Runtime_Hooks
 */
class Test_Template_Runtime_Hooks extends WP_UnitTestCase {

	/**
	 * Warnings the earlier handler received.
	 *
	 * @var string[]
	 */
	private $received = array();

	/**
	 * Handlers this case pushed, to pop in tear_down().
	 *
	 * @var int
	 */
	private $pushed = 0;

	/**
	 * error_log ini value before the case.
	 *
	 * @var string|false
	 */
	private $previous_error_log = false;

	/**
	 * Pop every handler this case pushed and restore logging.
	 */
	public function tear_down() {
		while ( $this->pushed-- > 0 ) {
			restore_error_handler();
		}
		if ( false !== $this->previous_error_log ) {
			ini_set( 'error_log', $this->previous_error_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		}
		remove_all_filters( 'pfbt_register_format_templates' );
		parent::tear_down();
	}

	/**
	 * Install a recording handler, as Query Monitor or Sentry would.
	 */
	private function push_recorder() {
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			function ( $errno, $errstr ) {
				$this->received[] = $errstr;
				return true;
			}
		);
		++$this->pushed;
	}

	/**
	 * Raise a real E_WARNING unrelated to templates.
	 */
	private function raise_unrelated_warning() {
		$empty = array();
		return $empty['pfbt-unrelated-key'];
	}

	/**
	 * Install the plugin's handler the way the plugin does, counting it if it pushed one.
	 */
	private function install_plugin_handler() {
		$this->assertTrue( function_exists( 'pfbt_install_format_template_warning_handler' ), 'The handler must install from a named function, not at file scope.' );
		if ( pfbt_install_format_template_warning_handler() ) {
			++$this->pushed;
		}
	}

	/**
	 * Off: nothing installs, and the earlier handler gets the warning.
	 */
	public function test_off_earlier_handler_receives_warning() {
		$this->push_recorder();
		$this->install_plugin_handler();

		$this->raise_unrelated_warning();

		$this->assertCount( 1, $this->received );
		$this->assertStringContainsString( 'pfbt-unrelated-key', $this->received[0] );
	}

	/**
	 * On: the plugin's handler passes an unrelated warning to the earlier one.
	 */
	public function test_on_earlier_handler_still_receives_warning() {
		add_filter( 'pfbt_register_format_templates', '__return_true' );
		$this->push_recorder();
		$this->install_plugin_handler();
		$this->assertSame( 2, $this->pushed, 'With templates on, the plugin handler should install.' );

		$this->raise_unrelated_warning();

		$this->assertCount( 1, $this->received );
		$this->assertStringContainsString( 'pfbt-unrelated-key', $this->received[0] );
	}

	/**
	 * The handler isn't installed while the plugin file loads.
	 */
	public function test_handler_installs_after_themes_load() {
		$this->assertNotFalse( has_action( 'after_setup_theme', 'pfbt_install_format_template_warning_handler' ) );
		$this->assertDoesNotMatchRegularExpression(
			'/^set_error_handler\(/m',
			file_get_contents( PFBT_PLUGIN_DIR . 'post-formats-for-block-themes.php' ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			'set_error_handler() still runs at file scope.'
		);
	}

	/**
	 * The opt-in check is a plain function, usable before the plugin's classes load.
	 */
	public function test_opt_in_check_needs_no_class() {
		$this->assertTrue( function_exists( 'pfbt_format_templates_enabled' ) );
		$this->assertFalse( pfbt_format_templates_enabled() );
		add_filter( 'pfbt_register_format_templates', '__return_true' );
		$this->assertTrue( pfbt_format_templates_enabled() );

		$source = ( new ReflectionFunction( 'pfbt_register_template_types_early' ) )->getFileName();
		$body   = implode( '', array_slice( file( $source ), ( new ReflectionFunction( 'pfbt_register_template_types_early' ) )->getStartLine() - 1, 8 ) );
		$this->assertStringNotContainsString( 'PFBT_Format_Styles', $body );
	}

	/**
	 * The template-meta watcher writes nothing with templates off, and logs with them on.
	 */
	public function test_meta_watcher_follows_the_opt_in() {
		$this->assertTrue( defined( 'WP_DEBUG' ) && WP_DEBUG, 'The test suite must run with WP_DEBUG on.' );
		if ( ! defined( 'WP_DEBUG_LOG' ) ) {
			define( 'WP_DEBUG_LOG', true );
		}
		$this->assertTrue( WP_DEBUG_LOG, 'WP_DEBUG_LOG must be on for the watcher to write.' );
		$log                      = wp_tempnam( 'pfbt-watch' );
		$this->previous_error_log = ini_get( 'error_log' );
		ini_set( 'error_log', $log ); // phpcs:ignore WordPress.PHP.IniSet.Risky

		$post_id = self::factory()->post->create();
		add_post_meta( $post_id, '_wp_page_template', 'theme-wide' );
		update_post_meta( $post_id, '_wp_page_template', 'theme-narrow' );
		$off = (string) file_get_contents( $log ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		add_filter( 'pfbt_register_format_templates', '__return_true' );
		update_post_meta( $post_id, '_wp_page_template', 'theme-wide' );
		$on = (string) file_get_contents( $log ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		wp_delete_file( $log );

		$this->assertStringNotContainsString( 'PFBT WATCH', $off );
		$this->assertStringContainsString( 'PFBT WATCH', $on, 'The watcher should log with templates on, or this test proves nothing.' );
	}
}
