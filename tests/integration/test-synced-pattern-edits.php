<?php
/**
 * A synced pattern the site owner edited stays theirs; an untouched one still gets updates.
 *
 * @package PostFormatsBlockThemes
 */

/**
 * Runs the real deactivate, uninstall and upgrade code against edited and untouched patterns.
 */
class Test_Synced_Pattern_Edits extends WP_UnitTestCase {

	/**
	 * Blocks an owner might save.
	 */
	const OWNER_CONTENT = '<!-- wp:paragraph --><p>My own words</p><!-- /wp:paragraph -->';

	/**
	 * The Status pattern exactly as 1.1.3 to 1.1.6 saved it.
	 */
	const STATUS_1_1_6 = "<!-- wp:paragraph {\"className\":\"status-paragraph\",\"fontSize\":\"large\"} -->\n<p class=\"status-paragraph has-large-font-size\"></p>\n<!-- /wp:paragraph -->";

	/**
	 * Patterns are only created on an admin screen of a site with a block theme.
	 */
	public function set_up() {
		parent::set_up();

		switch_theme( 'twentytwentyfive' );
		set_current_screen( 'dashboard' );
		delete_option( 'pfbt_version' );
		delete_transient( 'pfbt_patterns_registered' );
	}

	/**
	 * Leave the admin screen. The test transaction restores the rest.
	 */
	public function tear_down() {
		set_current_screen( 'front' );

		parent::tear_down();
	}

	/**
	 * The three ways the plugin comes back to patterns it already saved.
	 *
	 * @return array<string, array{string}>
	 */
	public function returns() {
		return array(
			'reactivate' => array( 'reactivate' ),
			'reinstall'  => array( 'reinstall' ),
			'update'     => array( 'update' ),
		);
	}

	/**
	 * Leave the plugin and come back, ending with the first admin visit.
	 *
	 * @param string $how One of returns().
	 */
	private function come_back( $how ) {
		if ( 'update' === $how ) {
			update_option( 'pfbt_version', '0.0.1' );
		} else {
			do_action( 'deactivate_' . PFBT_PLUGIN_BASENAME );
		}

		if ( 'reinstall' === $how ) {
			if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
				define( 'WP_UNINSTALL_PLUGIN', PFBT_PLUGIN_BASENAME );
			}
			include PFBT_PLUGIN_DIR . 'uninstall.php';
			wp_cache_flush();
		}

		pfbt_maybe_upgrade();
	}

	/**
	 * Install the plugin's patterns and return one of them.
	 *
	 * @param string $slug Format slug.
	 * @return WP_Post
	 */
	private function install( $slug ) {
		pfbt_maybe_upgrade();

		return get_post( PFBT_Pattern_Manager::get_synced_pattern_id( $slug ) );
	}

	/**
	 * Make a pattern look the way releases before this record saved it.
	 *
	 * @param int $id Pattern ID.
	 */
	private function forget_record( $id ) {
		foreach ( array_keys( get_post_meta( $id ) ) as $key ) {
			if ( '_pfpu_post_format' !== $key ) {
				delete_post_meta( $id, $key );
			}
		}
	}

	/**
	 * The pattern's text as the plugin's file has it now.
	 *
	 * @param string $slug Format slug.
	 * @return string
	 */
	private function shipped( $slug ) {
		return trim( PFBT_Pattern_Manager::get_pattern( $slug ) );
	}

	/**
	 * Edited content survives, on new installs and on ones with no record.
	 *
	 * @dataProvider returns
	 * @param string $how How the plugin comes back.
	 */
	public function test_edited_content_is_kept( $how ) {
		$recorded = $this->install( 'quote' )->ID;
		$legacy   = $this->install( 'status' )->ID;
		$this->forget_record( $legacy );

		foreach ( array( $recorded, $legacy ) as $id ) {
			wp_update_post(
				array(
					'ID'           => $id,
					'post_content' => self::OWNER_CONTENT,
				)
			);
		}

		// Twice, so a first pass can't quietly mark the edit as the plugin's own text.
		$this->come_back( $how );
		$this->come_back( $how );

		$this->assertSame( self::OWNER_CONTENT, get_post( $recorded )->post_content );
		$this->assertSame( self::OWNER_CONTENT, get_post( $legacy )->post_content );
	}

	/**
	 * A renamed pattern keeps its name, on new installs and on ones with no record.
	 *
	 * @dataProvider returns
	 * @param string $how How the plugin comes back.
	 */
	public function test_renamed_pattern_keeps_its_name( $how ) {
		$recorded = $this->install( 'quote' )->ID;
		$legacy   = $this->install( 'status' )->ID;
		$this->forget_record( $legacy );

		foreach ( array( $recorded, $legacy ) as $id ) {
			wp_update_post(
				array(
					'ID'         => $id,
					'post_title' => 'My house style',
				)
			);
		}

		$this->come_back( $how );

		$this->assertSame( 'My house style', get_post( $recorded )->post_title );
		$this->assertSame( 'My house style', get_post( $legacy )->post_title );
	}

	/**
	 * A pattern moved to another category stays there, edited or not.
	 */
	public function test_owner_category_is_kept() {
		$id   = $this->install( 'quote' )->ID;
		$mine = self::factory()->term->create(
			array(
				'taxonomy' => 'wp_pattern_category',
				'slug'     => 'mine',
			)
		);
		wp_set_object_terms( $id, array( $mine ), 'wp_pattern_category' );

		$this->come_back( 'reactivate' );

		$this->assertSame( array( 'mine' ), wp_get_object_terms( $id, 'wp_pattern_category', array( 'fields' => 'slugs' ) ) );
	}

	/**
	 * A pattern the owner unpublished isn't published again by an update.
	 */
	public function test_update_leaves_an_unpublished_pattern_unpublished() {
		$id = $this->install( 'status' )->ID;
		$this->forget_record( $id );
		wp_update_post(
			array(
				'ID'           => $id,
				'post_content' => self::STATUS_1_1_6,
				'post_status'  => 'draft',
			)
		);

		$this->come_back( 'update' );

		$this->assertSame( $this->shipped( 'status' ), trim( get_post( $id )->post_content ) );
		$this->assertSame( 'draft', get_post( $id )->post_status );
	}

	/**
	 * An untouched pattern with a record gets the plugin's new text and name.
	 *
	 * The record is made by saving other text through the plugin's own code:
	 * the Gallery pattern has a second version for WordPress 7.1 and later.
	 *
	 * @dataProvider returns
	 * @param string $how How the plugin comes back.
	 */
	public function test_untouched_pattern_is_updated( $how ) {
		$gallery  = WP_Block_Type_Registry::get_instance()->get_registered( 'core/gallery' );
		$supports = $gallery->supports;
		$rename   = static function ( $text, $source ) {
			return 'PFBT %s Post Format' === $source ? 'Old name for %s' : $text;
		};

		try {
			add_filter( 'gettext', $rename, 10, 2 );
			$gallery->supports['layout']['allowEditing'] = false;
			$id  = $this->install( 'gallery' )->ID;
			$old = get_post( $id );

			remove_filter( 'gettext', $rename, 10 );
			$gallery->supports['layout']['allowEditing'] = true;
			$new = $this->shipped( 'gallery' );
			$this->come_back( $how );
		} finally {
			remove_filter( 'gettext', $rename, 10 );
			$gallery->supports = $supports;
		}

		$this->assertSame( 'Old name for Gallery', $old->post_title );
		$this->assertNotSame( $new, trim( $old->post_content ) );
		$this->assertSame( $new, trim( get_post( $id )->post_content ) );
		$this->assertSame( 'PFBT Gallery Post Format', get_post( $id )->post_title );
	}

	/**
	 * WordPress can change a pattern as it saves it, when the visitor can't
	 * post raw HTML. That isn't an owner's edit.
	 */
	public function test_pattern_filtered_on_save_still_counts_as_untouched() {
		wp_set_current_user( 0 );
		kses_init_filters();
		$post = $this->install( 'image' );
		$this->assertNotSame( $this->shipped( 'image' ), trim( $post->post_content ), 'Test setup: kses should change this pattern.' );

		kses_remove_filters();
		$this->come_back( 'reactivate' );

		$this->assertSame( $this->shipped( 'image' ), trim( get_post( $post->ID )->post_content ) );
	}

	/**
	 * An old install has no record. Text that matches what a past release
	 * saved, letter for letter, is still the plugin's.
	 */
	public function test_old_release_text_with_no_record_is_updated() {
		$id = $this->install( 'status' )->ID;
		$this->forget_record( $id );
		wp_update_post(
			array(
				'ID'           => $id,
				'post_content' => self::STATUS_1_1_6,
			)
		);

		$this->come_back( 'update' );

		$this->assertSame( $this->shipped( 'status' ), trim( get_post( $id )->post_content ) );
	}

	/**
	 * One changed letter in that old text makes it the owner's.
	 */
	public function test_old_release_text_with_a_small_edit_is_kept() {
		$edited = str_replace( '"large"', '"small"', self::STATUS_1_1_6 );
		$id     = $this->install( 'status' )->ID;
		$this->forget_record( $id );
		wp_update_post(
			array(
				'ID'           => $id,
				'post_content' => $edited,
			)
		);

		$this->come_back( 'update' );

		$this->assertSame( $edited, get_post( $id )->post_content );
	}

	/**
	 * Every pattern 1.2.0 saved is recognized, so none is stuck on its old
	 * text. The fixture is what 1.2.0 from WordPress.org saved on a new site.
	 */
	public function test_every_pattern_saved_by_1_2_0_is_recognized() {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$released = json_decode( file_get_contents( dirname( __DIR__ ) . '/fixtures/synced-patterns-1.2.0.json' ), true );
		$this->assertCount( 10, $released );

		$ids = array();
		foreach ( $released as $slug => $content ) {
			$ids[ $slug ] = $this->install( $slug )->ID;
			wp_update_post(
				array(
					'ID'           => $ids[ $slug ],
					'post_content' => $content,
				)
			);
			$this->forget_record( $ids[ $slug ] );
		}

		// The first visit recognizes them. After that, a new name reaches each one.
		$this->come_back( 'update' );
		$rename = static function ( $text, $source ) {
			return 'PFBT %s Post Format' === $source ? 'New name for %s' : $text;
		};
		add_filter( 'gettext', $rename, 10, 2 );
		$this->come_back( 'update' );
		remove_filter( 'gettext', $rename, 10 );

		foreach ( $ids as $slug => $id ) {
			$this->assertStringStartsWith( 'New name for', get_post( $id )->post_title, "The untouched {$slug} pattern stopped getting updates." );
		}
	}
}
