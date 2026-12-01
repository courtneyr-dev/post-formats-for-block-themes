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
	 * Pop every handler this case pushed and restore logging.
	 */
	public function tear_down() {
		while ( $this->pushed-- > 0 ) {
			restore_error_handler();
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
	 * The error handler currently installed, without changing it.
	 *
	 * @return callable|null
	 */
	private function current_handler() {
		$current = set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			static function () {
				return false;
			}
		);
		restore_error_handler();
		return $current;
	}

	/**
	 * No plugin code installs an error handler for longer than one call:
	 * every set_error_handler() sits in a function that restores it in a
	 * finally block, and nothing installs one on a load hook.
	 */
	public function test_no_global_error_handler() {
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( PFBT_PLUGIN_DIR, FilesystemIterator::SKIP_DOTS ) );
		$found = 0;
		foreach ( $files as $file ) {
			$path = $file->getPathname();
			if ( '.php' !== substr( $path, -4 ) || preg_match( '#/(tests|vendor|node_modules|build)/#', $path ) ) {
				continue;
			}
			$source = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$calls  = preg_match_all( '/(?<![\w>])set_error_handler\(/', $source );
			if ( ! $calls ) {
				continue;
			}
			$found += $calls;
			$this->assertSame( $calls, preg_match_all( '/finally\s*\{\s*restore_error_handler\(\s*\);/', $source ), "{$path}: every set_error_handler() must be undone in a finally block." );
		}
		$this->assertSame( 1, $found, 'Expected exactly one scoped set_error_handler() in plugin code.' );
		$this->assertFalse( has_action( 'after_setup_theme', 'pfbt_maybe_install_format_template_warning_handler' ) );
		$this->assertFalse( function_exists( 'pfbt_install_format_template_warning_handler' ) );
	}

	/**
	 * Off and on, the plugin's template code leaves the earlier handler in place.
	 */
	public function test_template_code_leaves_earlier_handler_in_place() {
		$this->push_recorder();
		$recorder = $this->current_handler();
		$previous = get_stylesheet();
		switch_theme( 'twentytwentyfive' );
		set_current_screen( 'edit' );

		foreach ( array( '__return_false', '__return_true' ) as $cb ) {
			remove_all_filters( 'pfbt_register_format_templates' );
			add_filter( 'pfbt_register_format_templates', $cb );
			PFBT_Format_Styles::add_block_templates( array(), array( 'post_type' => 'post' ), 'wp_template' );
			get_block_templates( array( 'post_type' => 'post' ), 'wp_template' );
			$this->assertSame( $recorder, $this->current_handler(), "{$cb}: the earlier handler was replaced." );
		}

		set_current_screen( 'front' );
		switch_theme( $previous );
		$this->raise_unrelated_warning();
		$this->assertCount( 1, $this->received );
	}

	/**
	 * Inside the scoped window the targeted warning is silenced, any other
	 * warning reaches the earlier handler, and nesting the window is harmless.
	 */
	public function test_scoped_window_suppresses_only_the_targeted_warning() {
		$this->assertTrue( function_exists( 'pfbt_with_template_type_warnings_suppressed' ), 'The suppression must be a scoped helper.' );
		$this->push_recorder();
		$recorder = $this->current_handler();

		$result = pfbt_with_template_type_warnings_suppressed(
			function () {
				$types = array();
				$unused = $types['single-format-aside'];
				return pfbt_with_template_type_warnings_suppressed(
					function () {
						$this->raise_unrelated_warning();
						return 'inner';
					}
				);
			}
		);

		$this->assertSame( 'inner', $result );
		$this->assertCount( 1, $this->received, 'Only the unrelated warning should reach the earlier handler.' );
		$this->assertStringContainsString( 'pfbt-unrelated-key', $this->received[0] );
		$this->assertSame( $recorder, $this->current_handler(), 'The window did not restore the earlier handler.' );

		$this->raise_unrelated_warning();
		$this->assertCount( 2, $this->received );
	}

	/**
	 * A handler that returns nothing still counts as having handled the
	 * warning: the window passes on its result, not (bool) null.
	 */
	public function test_scoped_window_respects_a_void_earlier_handler() {
		$calls = 0;
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			function () use ( &$calls ) {
				++$calls;
			},
			E_WARNING
		);
		++$this->pushed;

		error_clear_last();
		pfbt_with_template_type_warnings_suppressed(
			function () {
				$this->raise_unrelated_warning();
			}
		);

		$this->assertSame( 1, $calls );
		$this->assertNull( error_get_last(), 'PHP\'s own handler ran too: the window turned the void handler\'s null into false.' );
	}

	/**
	 * Dead template code is gone rather than left ungated.
	 */
	public function test_unused_template_assigners_removed() {
		$this->assertFalse( method_exists( 'PFBT_Format_Styles', 'on_format_change' ) );
		$this->assertFalse( method_exists( 'PFBT_Format_Styles', 'auto_assign_template' ) );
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
	 * The template-meta watcher does nothing with templates off, and reports with them on.
	 */
	public function test_meta_watcher_follows_the_opt_in() {
		$messages = array();
		add_action(
			'pfbt_debug_log',
			function ( $message ) use ( &$messages ) {
				$messages[] = $message;
			}
		);
		$watched = function () use ( &$messages ) {
			return array_values(
				array_filter(
					$messages,
					function ( $m ) {
						return 0 === strpos( $m, 'PFBT WATCH' );
					}
				)
			);
		};

		$post_id = self::factory()->post->create();
		add_post_meta( $post_id, '_wp_page_template', 'theme-wide' );
		update_post_meta( $post_id, '_wp_page_template', 'theme-narrow' );
		$off = $watched();

		add_filter( 'pfbt_register_format_templates', '__return_true' );
		update_post_meta( $post_id, '_wp_page_template', 'theme-wide' );
		$on = $watched();

		$this->assertSame( array(), $off );
		$this->assertCount( 1, $on, 'The watcher should report with templates on, or this test proves nothing.' );
	}
}
