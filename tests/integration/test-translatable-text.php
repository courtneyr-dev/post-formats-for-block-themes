<?php
/**
 * Every sentence the plugin prints can be translated.
 *
 * PHPCS and `wp i18n audit` only read text that's already inside a translation
 * function. These tests mark each translated string, print the screen, and
 * fail on any words left outside the marks.
 *
 * @package PostFormatsBlockThemes
 */

/**
 * Text on the admin screens and in the Chat Log block.
 */
class Test_Translatable_Text extends WP_UnitTestCase {

	/**
	 * Mark translated text, and sign in as an administrator.
	 */
	public function set_up() {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/admin.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		foreach ( array( 'gettext', 'gettext_with_context', 'ngettext', 'ngettext_with_context' ) as $filter ) {
			add_filter( $filter, array( $this, 'mark' ) );
		}
	}

	/**
	 * Remove the settings and title a test registered.
	 */
	public function tear_down() {
		unset( $GLOBALS['title'], $GLOBALS['wp_settings_sections'][ PFBT_Settings_Page::PAGE_SLUG ], $GLOBALS['wp_settings_fields'][ PFBT_Settings_Page::PAGE_SLUG ] );
		$GLOBALS['wp_settings_errors'] = array();
		unregister_setting( 'pfbt_settings', PFBT_Icon_Set::OPTION_KEY );
		unregister_setting( 'pfbt_settings', PFBT_Format_Policy::OPTION );
		remove_all_filters( 'pfbt_register_format_templates' );
		remove_all_filters( 'pfbt_use_block_templates' );

		parent::tear_down();
	}

	/**
	 * Put marks around text.
	 *
	 * @param string $text Text.
	 * @return string Marked text.
	 */
	public function mark( $text ) {
		return "⟦{$text}⟧";
	}

	/**
	 * Fail if output has words that didn't go through a translation function.
	 *
	 * Code samples, scripts and styles aren't translated, so they don't count.
	 *
	 * @param callable $callback Callback that prints.
	 * @return string What it printed.
	 */
	private function assert_translatable( $callback ) {
		ob_start();
		$callback();
		$html     = (string) ob_get_clean();
		$document = new DOMDocument();
		$document->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>', LIBXML_NOERROR );
		$xpath = new DOMXPath( $document );

		$text = '';
		foreach ( $xpath->query( '//body//text()[not(ancestor::script or ancestor::style or ancestor::code)]' ) as $node ) {
			$text .= $node->nodeValue . "\n";
		}
		foreach ( $xpath->query( '//@aria-label | //@title | //@placeholder | //@alt | //input[@type="submit" or @type="button"]/@value' ) as $attribute ) {
			$text .= $attribute->nodeValue . "\n";
		}
		$this->assertStringContainsString( '⟦', $text, 'Nothing here was translated, so this proves nothing.' );

		do {
			$text = preg_replace( '~⟦[^⟦⟧]*⟧~u', '', $text, -1, $removed );
		} while ( $removed );

		preg_match_all( '~^.*\p{L}.*$~mu', $text, $untranslated );
		$this->assertSame( array(), array_map( 'trim', $untranslated[0] ), 'Wrap this text in a translation function.' );

		return $html;
	}

	/**
	 * Settings > Post Formats.
	 */
	public function test_settings_screen() {
		$GLOBALS['title'] = $this->mark( 'Post Formats' );
		PFBT_Settings_Page::register_settings();

		$this->assert_translatable( array( PFBT_Settings_Page::class, 'render_page' ) );
	}

	/**
	 * Tools > Post Format Templates.
	 */
	public function test_block_templates_screen() {
		$this->assert_translatable( array( PFBT_Block_Templates::instance(), 'render_admin_page' ) );
	}

	/**
	 * Tools > Post Format Repair, with nothing to repair.
	 */
	public function test_repair_screen_when_empty() {
		$this->assert_translatable( array( PFBT_Repair_Tool::class, 'render_page' ) );
	}

	/**
	 * Tools > Post Format Repair with a wrong format, a wrong template and a
	 * repair to undo. The text differs with format templates off and on.
	 *
	 * @dataProvider data_format_templates
	 *
	 * @param string $enabled Callback for the opt-in filter.
	 */
	public function test_repair_screen_with_problems( $enabled ) {
		$post    = array(
			'post_title'   => $this->mark( 'Title' ),
			'post_content' => '<!-- wp:quote --><blockquote class="wp-block-quote"><p>Hi</p></blockquote><!-- /wp:quote -->',
		);
		$wrong   = self::factory()->post->create( $post );
		$changed = self::factory()->post->create( $post );
		set_post_format( $wrong, 'aside' );
		update_post_meta( $wrong, '_wp_page_template', 'single-format-video' );
		set_post_format( $changed, 'aside' );
		( new ReflectionMethod( PFBT_Repair_Tool::class, 'apply_format_change' ) )->invoke( null, $changed, 'quote', false );
		add_filter( 'pfbt_register_format_templates', $enabled );

		$html = $this->assert_translatable( array( PFBT_Repair_Tool::class, 'render_page' ) );

		foreach ( array( 'apply_single', 'fix_single_template', 'undo_format' ) as $action ) {
			$this->assertStringContainsString( "value=\"{$action}\"", $html, 'A section of the page is missing, so its text was not checked.' );
		}
	}

	/**
	 * Format templates off and on.
	 *
	 * @return array[]
	 */
	public function data_format_templates() {
		return array(
			'templates off' => array( '__return_false' ),
			'templates on'  => array( '__return_true' ),
		);
	}

	/**
	 * Template names in the Site Editor.
	 */
	public function test_template_names() {
		add_filter( 'pfbt_register_format_templates', '__return_true' );
		$types = pfbt_register_template_types_early( array() );
		$this->assertCount( 9, $types );

		$this->assert_translatable(
			static function () use ( $types ) {
				foreach ( $types as $slug => $type ) {
					$template = PFBT_Format_Styles::get_block_file_template( null, "post-formats-for-block-themes//{$slug}", 'wp_template' );
					echo esc_html( "{$type['title']}\n{$type['description']}\n{$template->title}\n" );
				}
			}
		);
	}

	/**
	 * Template names use WordPress's own translated name for the format.
	 *
	 * The test above can't tell: an English "Quote" inside a translated
	 * sentence has marks around it too. Only WordPress's own string gets the
	 * "core:" mark, because a copy in this plugin's text domain would stay
	 * English until someone translates it again.
	 */
	public function test_template_names_translate_the_format() {
		add_filter(
			'gettext_with_context',
			static function ( $translation, $text, $context, $domain ) {
				return 'default' === $domain && 'Post format' === $context ? "⟦core:{$text}⟧" : $translation;
			},
			20,
			4
		);
		add_filter( 'pfbt_register_format_templates', '__return_true' );
		add_filter( 'pfbt_use_block_templates', '__return_true' );
		$types    = pfbt_register_template_types_early( array() );
		$registry = WP_Block_Templates_Registry::get_instance();
		PFBT_Block_Templates::instance()->register_templates();

		$text = array();
		foreach ( PFBT_Block_Templates::FORMATS as $format ) {
			$legacy = PFBT_Format_Styles::get_block_file_template( null, "post-formats-for-block-themes//single-format-{$format}", 'wp_template' );

			$text[ $format ] = array( $types[ "single-format-{$format}" ]['title'], $types[ "single-format-{$format}" ]['description'], $legacy->title );
			foreach ( array( "single-post-{$format}", "archive-post-format-{$format}" ) as $slug ) {
				$name     = PFBT_Block_Templates::TEMPLATE_NAMESPACE . '//' . $slug;
				$template = $registry->get_registered( $name );
				$registry->unregister( $name );
				array_push( $text[ $format ], $template->title, $template->description );
			}
		}

		foreach ( $text as $format => $lines ) {
			$this->assertCount( 7, $lines );
			foreach ( $lines as $line ) {
				$this->assertStringContainsString( $this->mark( 'core:' . ucfirst( $format ) ), $line, 'Use get_post_format_string() for the name of the format.' );
			}
		}
	}

	/**
	 * The Chat Log block. Names, times and messages come from the person.
	 */
	public function test_chat_log() {
		$message = array(
			'speaker'   => $this->mark( 'Ada' ),
			'timestamp' => '10:00',
			'body'      => $this->mark( 'Hello' ),
		);

		$this->assert_translatable(
			static function () use ( $message ) {
				// The second conversation on a page gets a numbered label.
				foreach ( array( 1, 2 ) as $ignored ) {
					echo chatlog_render_messages( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The block's own output.
						array( $message, array_merge( $message, array( 'is_thread' => true ) ) ),
						array(
							'show_participant_list' => true,
							'collapse_threads'      => true,
						)
					);
				}
			}
		);
	}
}
