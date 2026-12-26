<?php
/**
 * The plugin's screens and blocks hold up when core functions change.
 *
 * Each test names the core function or class it guards, and checks what a
 * person or a browser gets, not the function's own return value.
 *
 * @package PostFormatsBlockThemes
 */

/**
 * Escaping, settings, notices, script dependencies and theme.json.
 */
class Test_Core_Functions_In_Use extends WP_UnitTestCase {

	/**
	 * Text that would run as HTML if the plugin printed it unescaped.
	 */
	const HOSTILE = '<img src=x onerror=alert(1)>" onmouseover="alert(2)';

	/**
	 * Admin functions and an administrator for the screens under test.
	 */
	public function set_up() {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/admin.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Clear notices and settings that a test registered.
	 */
	public function tear_down() {
		$GLOBALS['wp_settings_errors'] = array();
		unset( $GLOBALS['title'] );
		unregister_setting( 'pfbt_settings', PFBT_Icon_Set::OPTION_KEY );
		unregister_setting( 'pfbt_settings', PFBT_Format_Policy::OPTION );
		unregister_setting( 'pfbt_block_templates_group', PFBT_Block_Templates::OPTION_KEY );
		set_current_screen( 'front' );

		parent::tear_down();
	}

	/**
	 * Capture what a callback prints.
	 *
	 * @param callable $callback Callback that prints.
	 * @return string Output.
	 */
	private function output( $callback ) {
		ob_start();
		$callback();
		return (string) ob_get_clean();
	}

	/**
	 * A Chat Log shows a hostile name, time and message as text: esc_html(), esc_attr().
	 */
	public function test_chatlog_prints_pasted_markup_as_text() {
		$html = chatlog_render_messages(
			array(
				array(
					'speaker'   => self::HOSTILE,
					'timestamp' => self::HOSTILE,
					'body'      => self::HOSTILE,
				),
			),
			array( 'show_participant_list' => true )
		);

		$tags = new WP_HTML_Tag_Processor( $html );
		$time = null;
		while ( $tags->next_tag() ) {
			$this->assertNotSame( 'IMG', $tags->get_tag() );
			$this->assertNull( $tags->get_attribute( 'onmouseover' ) );
			if ( 'TIME' === $tags->get_tag() ) {
				$time = $tags->get_attribute( 'datetime' );
			}
		}

		$this->assertSame( self::HOSTILE, $time );
		$this->assertSame( 5, substr_count( html_entity_decode( $html, ENT_QUOTES ), self::HOSTILE ), 'The name shows twice, the time twice and the message once.' );
	}

	/**
	 * A thread's starting state reaches the browser: wp_interactivity_data_wp_context().
	 */
	public function test_chatlog_thread_context_is_readable_json() {
		$message = array(
			'speaker'   => 'Ada',
			'timestamp' => '10:00',
			'body'      => 'Reply',
			'is_thread' => true,
		);
		$tags    = new WP_HTML_Tag_Processor( chatlog_render_messages( array( $message ), array( 'collapse_threads' => true ) ) );

		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'chatlog-thread-group' ) ) );
		$this->assertSame(
			array(
				'isThreadExpanded' => true,
				'collapseOnInit'   => true,
			),
			json_decode( $tags->get_attribute( 'data-wp-context' ), true )
		);
	}

	/**
	 * The posts list keeps the icon's class and hides it from screen readers: wp_kses().
	 */
	public function test_format_column_keeps_the_icon_markup() {
		$post_id = self::factory()->post->create();
		set_post_format( $post_id, 'quote' );
		$column = ( new ReflectionClass( PFBT_Admin_Columns::class ) )->newInstanceWithoutConstructor();

		$tags = new WP_HTML_Tag_Processor(
			$this->output(
				static function () use ( $column, $post_id ) {
					$column->render_format_column( 'format', $post_id );
				}
			)
		);

		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'dashicons-format-quote' ) ) );
		$this->assertSame( 'true', $tags->get_attribute( 'aria-hidden' ) );
	}

	/**
	 * The Repair Tool names the post in each button as text, and a translation
	 * can't break its script: wp_kses(), esc_js().
	 */
	public function test_repair_tool_page_escapes_titles_and_translations() {
		$post_id = self::factory()->post->create( array( 'post_content' => '<!-- wp:quote --><blockquote class="wp-block-quote"><p>Hi</p></blockquote><!-- /wp:quote -->' ) );
		set_post_format( $post_id, 'aside' );
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_title' => self::HOSTILE ), array( 'ID' => $post_id ) );
		clean_post_cache( $post_id );

		$translate = static function ( $translation, $text ) {
			return 'Applying...' === $text ? "L'envoi</script><b>" : $translation;
		};
		add_filter( 'gettext', $translate, 10, 2 );
		$html = $this->output( array( PFBT_Repair_Tool::class, 'render_page' ) );
		remove_filter( 'gettext', $translate, 10 );

		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$this->assertNotSame( 'IMG', $tags->get_tag() );
			$this->assertNull( $tags->get_attribute( 'onmouseover' ) );
		}
		$this->assertStringContainsString( '<span class="screen-reader-text"> Quote format to ', $html );
		$this->assertStringContainsString( ".text('L\\'envoi&lt;/script&gt;&lt;b&gt;')", $html );
		$this->assertSame( 1, substr_count( $html, '</script>' ) );
	}

	/**
	 * A saved notice shows once on Settings > Post Formats: settings_errors().
	 *
	 * Core prints notices above every page under Settings, from options-head.php.
	 */
	public function test_settings_page_shows_the_saved_notice_once() {
		set_current_screen( 'settings_page_pfbt-settings' );
		$GLOBALS['title'] = 'Post Formats';
		add_settings_error( 'general', 'settings_updated', 'Settings saved.', 'success' );

		$html = $this->output(
			static function () {
				require ABSPATH . 'wp-admin/options-head.php';
				PFBT_Settings_Page::render_page();
			}
		);

		$this->assertSame( 1, substr_count( $html, 'Settings saved.' ) );
		$this->assertMatchesRegularExpression( '~class=[\'"][^\'"]*notice-success~', $html );
	}

	/**
	 * A Repair Tool notice shows once, as an error: settings_errors().
	 */
	public function test_repair_tool_page_shows_its_notice_once() {
		add_settings_error( 'pfbt_repair', 'pfbt_failed', 'The repair failed.', 'error' );

		$html = $this->output( array( PFBT_Repair_Tool::class, 'render_page' ) );

		$this->assertSame( 1, substr_count( $html, 'The repair failed.' ) );
		$this->assertMatchesRegularExpression( '~<div [^>]*class=[\'"][^\'"]*notice-error[^>]*>\s*<p><strong>The repair failed\.~', $html );
	}

	/**
	 * The settings forms can save each option, and a bad value falls back: register_setting().
	 */
	public function test_settings_save_and_refuse_unknown_values() {
		PFBT_Settings_Page::register_settings();
		PFBT_Block_Templates::instance()->register_setting();

		$allowed = apply_filters( 'allowed_options', array() );
		$this->assertContains( PFBT_Icon_Set::OPTION_KEY, $allowed['pfbt_settings'] );
		$this->assertContains( PFBT_Format_Policy::OPTION, $allowed['pfbt_settings'] );
		$this->assertContains( PFBT_Block_Templates::OPTION_KEY, $allowed['pfbt_block_templates_group'] );

		$this->assertSame( PFBT_Icon_Set::DEFAULT_SET, get_option( PFBT_Icon_Set::OPTION_KEY ) );
		update_option( PFBT_Icon_Set::OPTION_KEY, self::HOSTILE );
		$this->assertSame( PFBT_Icon_Set::DEFAULT_SET, get_option( PFBT_Icon_Set::OPTION_KEY ) );

		update_option( PFBT_Format_Policy::OPTION, 'daymark' );
		$this->assertSame( 'daymark', get_option( PFBT_Format_Policy::OPTION ) );
		update_option( PFBT_Format_Policy::OPTION, self::HOSTILE );
		$this->assertSame( PFBT_Format_Policy::POST_FORMATS, get_option( PFBT_Format_Policy::OPTION ) );
	}

	/**
	 * A post ID sent as text, as a URL or form sends it, finds that post: absint().
	 */
	public function test_ability_accepts_a_post_id_sent_as_text() {
		$post_id = self::factory()->post->create();
		set_post_format( $post_id, 'quote' );

		$result = wp_get_ability( 'post-formats/get-post-format' )->execute( array( 'post_id' => (string) $post_id ) );

		$this->assertIsArray( $result );
		$this->assertSame( 'quote', $result['format'] );
	}

	/**
	 * Each repair gets its own undo token, so an old Undo button can't undo a
	 * newer repair: wp_generate_uuid4().
	 */
	public function test_each_repair_gets_its_own_undo_token() {
		$post_id = self::factory()->post->create();
		$apply   = new ReflectionMethod( PFBT_Repair_Tool::class, 'apply_format_change' );
		$undo    = new ReflectionMethod( PFBT_Repair_Tool::class, 'undo_format_change' );

		$this->assertTrue( $apply->invoke( null, $post_id, 'audio', false ) );
		$old = get_post_meta( $post_id, '_pfbt_format_repair_undo', true )['token'];
		$this->assertTrue( $apply->invoke( null, $post_id, 'video', false ) );
		$new = get_post_meta( $post_id, '_pfbt_format_repair_undo', true )['token'];

		$this->assertFalse( $undo->invoke( null, $post_id, $old ) );
		$this->assertSame( 'video', get_post_format( $post_id ) );
		$this->assertTrue( $undo->invoke( null, $post_id, $new ) );
		$this->assertSame( 'audio', get_post_format( $post_id ) );
	}

	/**
	 * Every built editor script asks for each package it reads, and WordPress has it.
	 *
	 * @wordpress/compose stopped loading React in WordPress 7.2, so a script
	 * that counted on compose for React would break.
	 */
	public function test_editor_scripts_ask_for_every_package_they_read() {
		$scripts = array(
			'build/index.js',
			'build/format-archive-variations.js',
			'blocks/chatlog/build/index.js',
		);

		foreach ( $scripts as $script ) {
			$asset = include PFBT_PLUGIN_DIR . str_replace( '.js', '.asset.php', $script );
			$code  = file_get_contents( PFBT_PLUGIN_DIR . $script );

			preg_match_all( '~window\.wp\.([a-zA-Z0-9]+)|window\.(ReactJSXRuntime|ReactDOM|React)\b|window\.wp\["([a-zA-Z0-9]+)"\]~', $code, $matches, PREG_SET_ORDER );
			$this->assertNotEmpty( $matches, "{$script} reads no packages. Has the build format changed?" );

			foreach ( $matches as $match ) {
				$names  = array(
					'ReactJSXRuntime' => 'react-jsx-runtime',
					'ReactDOM'        => 'react-dom',
					'React'           => 'react',
				);
				$name   = end( $match );
				$handle = $names[ $name ] ?? 'wp-' . strtolower( preg_replace( '~([a-z])([A-Z])~', '$1-$2', $name ) );

				$this->assertContains( $handle, $asset['dependencies'], "{$script} reads {$name} but doesn't ask for {$handle}." );
				$this->assertTrue( wp_script_is( $handle, 'registered' ), "WordPress has no {$handle} script for {$script}." );
			}
		}
	}

	/**
	 * The plugin's theme.json leaves the theme's presets, settings and styles alone.
	 *
	 * Guards WP_Theme_JSON::PRESETS_METADATA, ::PROPERTIES_METADATA,
	 * ::VALID_SETTINGS and ::VALID_STYLES: core reads both files through them.
	 */
	public function test_theme_json_merge_keeps_the_theme_as_it_is() {
		switch_theme( 'twentytwentyfive' );
		$filter = array( 'PFBT_Format_Styles', 'merge_theme_json' );
		$read   = static function () {
			WP_Theme_JSON_Resolver::clean_cached_data();
			wp_clean_theme_json_cache();
			return array(
				'settings' => wp_get_global_settings(),
				'styles'   => wp_get_global_styles(),
				'css'      => wp_get_global_stylesheet(),
			);
		};

		$this->assertNotFalse( has_filter( 'wp_theme_json_data_theme', $filter ) );
		$with = $read();
		remove_filter( 'wp_theme_json_data_theme', $filter );
		$without = $read();
		add_filter( 'wp_theme_json_data_theme', $filter );

		$this->assertNotEmpty( $without['settings']['color']['palette']['theme'] );
		$this->assertSame( $without, $with );
	}
}
