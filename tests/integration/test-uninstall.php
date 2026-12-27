<?php
/**
 * Deleting the plugin removes its settings and notes, and keeps people's work.
 *
 * @package PostFormatsBlockThemes
 */

/**
 * Runs uninstall.php against data the plugin wrote.
 */
class Test_Uninstall extends WP_UnitTestCase {

	/**
	 * Post meta that uninstall keeps, for the reasons in uninstall.php.
	 */
	const KEPT_META = array(
		'_pfbt_format_applied',
		'_pfbt_format_manual',
		'_pfbt_link_url',
		'_pfbt_manual_template',
		'_pfbt_manual_template_slug',
		'_pfbt_pattern_saved',
	);

	/**
	 * Use a block theme and an admin screen, which activation and the
	 * synced patterns need.
	 */
	public function set_up() {
		parent::set_up();

		switch_theme( 'twentytwentyfive' );
		set_current_screen( 'dashboard' );
	}

	/**
	 * Leave the admin screen. The test transaction restores the theme.
	 */
	public function tear_down() {
		set_current_screen( 'front' );

		parent::tear_down();
	}

	/**
	 * Run the uninstall file the way WordPress does.
	 */
	private function uninstall() {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', PFBT_PLUGIN_BASENAME );
		}

		include PFBT_PLUGIN_DIR . 'uninstall.php';
		wp_cache_flush();
	}

	/**
	 * Names of the plugin's rows in a table, read from the database.
	 *
	 * @param string $table  Table name.
	 * @param string $column Column that holds the name.
	 * @return string[] Sorted unique names.
	 */
	private function stored_names( $table, $column ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$names = $wpdb->get_col( "SELECT DISTINCT {$column} FROM {$table} WHERE {$column} REGEXP '(pfbt|pfpu)_' ORDER BY {$column}" );

		return $names;
	}

	/**
	 * Every option and transient goes; only the documented post meta stays.
	 */
	public function test_uninstall_leaves_only_the_documented_meta() {
		global $wpdb;

		pfbt_activate();
		PFBT_Pattern_Manager::force_register_patterns();
		update_option( 'pfbt_version', PFBT_VERSION );
		update_option( PFBT_Icon_Set::OPTION_KEY, 'dashicons' );
		update_option( PFBT_Format_Policy::OPTION, 'daymark' );
		update_option( PFBT_Block_Templates::OPTION_KEY, '1' );
		PFBT_Feature_Flags::set_flag( 'abilities_api', true );
		set_transient( 'pfbt_repair_message', array( 'message' => 'Done' ), HOUR_IN_SECONDS );
		set_transient( 'pfbt_bookmark_card_available', 1, HOUR_IN_SECONDS );
		set_transient( 'pfbt_chatlog_block_available', 1, HOUR_IN_SECONDS );

		$post_id = self::factory()->post->create( array( 'post_content' => '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->' ) );
		foreach ( self::KEPT_META as $key ) {
			update_post_meta( $post_id, $key, 'kept' );
		}
		update_post_meta( $post_id, '_pfbt_format_repaired', '2026-12-26 10:00:00' );
		update_post_meta( $post_id, '_pfbt_format_repair_undo', array( 'token' => 'abc' ) );

		$this->assertContains( 'pfbt_activated_time', $this->stored_names( $wpdb->options, 'option_name' ) );
		$this->assertContains( '_pfpu_post_format', $this->stored_names( $wpdb->postmeta, 'meta_key' ) );
		$this->assertContains( '_pfbt_format_detected', $this->stored_names( $wpdb->postmeta, 'meta_key' ) );

		$this->uninstall();

		$this->assertSame( array(), $this->stored_names( $wpdb->options, 'option_name' ), 'Uninstall left options or transients behind.' );
		$this->assertSame( self::KEPT_META, $this->stored_names( $wpdb->postmeta, 'meta_key' ), 'Uninstall kept the wrong post meta.' );
	}

	/**
	 * A post that embeds a synced pattern still shows it.
	 */
	public function test_uninstall_keeps_synced_patterns_that_posts_embed() {
		PFBT_Pattern_Manager::force_register_patterns();
		$pattern_id = PFBT_Pattern_Manager::get_synced_pattern_id( 'quote' );
		$this->assertNotFalse( $pattern_id );

		wp_update_post(
			array(
				'ID'           => $pattern_id,
				'post_content' => '<!-- wp:paragraph --><p>My own words</p><!-- /wp:paragraph -->',
			)
		);

		$this->uninstall();

		$this->assertStringContainsString( 'My own words', do_blocks( '<!-- wp:block {"ref":' . $pattern_id . '} /-->' ) );
	}

	/**
	 * After a reinstall, saving an old post keeps the format a person chose.
	 */
	public function test_chosen_format_survives_uninstall_and_reinstall() {
		$post_id = self::factory()->post->create( array( 'post_content' => '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->' ) );
		set_post_format( $post_id, 'quote' );
		PFBT_Format_Detector::mark_as_manual( $post_id );

		$this->uninstall();
		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => 'Edited after a reinstall',
			)
		);

		$this->assertSame( 'quote', get_post_format( $post_id ) );
	}
}
