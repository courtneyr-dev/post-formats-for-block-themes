<?php
/**
 * The plugin's format templates are opt-in.
 *
 * With no filter and no option, the plugin adds nothing to template
 * queries, serves no single-format-* file template, assigns no format
 * template on save, and registers no v2 block templates.
 *
 * @package PostFormatsBlockThemes
 * @covers PFBT_Format_Styles::add_block_templates
 * @covers PFBT_Format_Styles::get_block_file_template
 * @covers PFBT_Format_Styles::rest_assign_template
 */

/**
 * Class Test_Format_Templates_Opt_In
 */
class Test_Format_Templates_Opt_In extends WP_UnitTestCase {

	/**
	 * Stylesheet active before the case switched themes.
	 *
	 * @var string
	 */
	private $previous_theme;

	/**
	 * Theme features before the case added block template support.
	 *
	 * @var array
	 */
	private $previous_features;

	/**
	 * Run on Twenty Twenty-Five, a theme with no format templates of its own.
	 */
	public function set_up() {
		parent::set_up();
		$this->previous_theme    = get_stylesheet();
		$this->previous_features = $GLOBALS['_wp_theme_features'] ?? array();
		$this->assertTrue(
			wp_get_theme( 'twentytwentyfive' )->exists(),
			'Twenty Twenty-Five must be installed in the test suite.'
		);
		switch_theme( 'twentytwentyfive' );
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_clean_theme_json_cache();
	}

	/**
	 * Drop opt-ins and the admin screen between cases.
	 */
	public function tear_down() {
		remove_all_filters( 'pfbt_register_format_templates' );
		delete_option( PFBT_Block_Templates::OPTION_KEY );
		set_current_screen( 'front' );
		switch_theme( $this->previous_theme );
		$GLOBALS['_wp_theme_features'] = $this->previous_features;
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_clean_theme_json_cache();
		parent::tear_down();
	}

	/**
	 * Slugs and ids the plugin could have added to a template list.
	 *
	 * @param WP_Block_Template[] $templates Templates.
	 * @return string[] Offending "slug (id)" strings.
	 */
	private function plugin_templates( $templates ) {
		$found = array();
		foreach ( $templates as $template ) {
			if (
				0 === strpos( $template->slug, 'single-format-' ) ||
				'default' === $template->slug ||
				0 === strpos( (string) $template->id, PFBT_Block_Templates::TEMPLATE_NAMESPACE . '//' )
			) {
				$found[] = $template->slug . ' (' . $template->id . ')';
			}
		}
		return $found;
	}

	/**
	 * The editor's per-post query gets nothing from the plugin.
	 */
	public function test_editor_query_gets_no_plugin_templates_by_default() {
		set_current_screen( 'edit' );

		$result = PFBT_Format_Styles::add_block_templates( array(), array( 'post_type' => 'post' ), 'wp_template' );

		$this->assertSame( array(), $result );
	}

	/**
	 * Core's template lists hold only the theme's templates.
	 */
	public function test_get_block_templates_has_no_plugin_templates_by_default() {
		set_current_screen( 'edit' );

		$all = get_block_templates( array(), 'wp_template' );
		$this->assertContains( 'single', wp_list_pluck( $all, 'slug' ), 'Twenty Twenty-Five should return its own single template.' );
		$this->assertSame( array(), $this->plugin_templates( $all ) );

		// Twenty Twenty-Five's templates declare no post types, so the
		// per-post query is empty unless something injects into it.
		$this->assertSame( array(), wp_list_pluck( get_block_templates( array( 'post_type' => 'post' ), 'wp_template' ), 'slug' ) );
	}

	/**
	 * A front-end lookup by format template id falls through to core.
	 */
	public function test_file_template_lookup_serves_nothing_by_default() {
		$this->assertNull(
			PFBT_Format_Styles::get_block_file_template( null, 'twentytwentyfive//single-format-aside', 'wp_template' )
		);
	}

	/**
	 * Saving a format post writes no template assignment.
	 */
	public function test_save_assigns_no_format_template_by_default() {
		$post_id = self::factory()->post->create();
		set_post_format( $post_id, 'aside' );

		PFBT_Format_Styles::rest_assign_template( get_post( $post_id ), new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id ), true );

		$this->assertSame( '', get_post_meta( $post_id, '_wp_page_template', true ) );
	}

	/**
	 * The v2 register_block_template() set stays unregistered by default.
	 */
	public function test_v2_block_templates_unregistered_by_default() {
		$ids = array_keys( WP_Block_Templates_Registry::get_instance()->get_all_registered() );

		$this->assertSame(
			array(),
			array_values(
				array_filter(
					$ids,
					function ( $id ) {
						return 0 === strpos( $id, PFBT_Block_Templates::TEMPLATE_NAMESPACE . '//' );
					}
				)
			)
		);
	}

	/**
	 * A theme that opts in still gets the format templates.
	 */
	public function test_opt_in_filter_restores_format_templates() {
		add_filter( 'pfbt_register_format_templates', '__return_true' );
		set_current_screen( 'edit' );

		$result = PFBT_Format_Styles::add_block_templates( array(), array( 'post_type' => 'post' ), 'wp_template' );

		$this->assertContains( 'single-format-aside', wp_list_pluck( $result, 'slug' ) );
		$this->assertNotNull(
			PFBT_Format_Styles::get_block_file_template( null, 'twentytwentyfive//single-format-aside', 'wp_template' )
		);
	}

	/**
	 * With the opt-in, saving a format post assigns its format template.
	 */
	public function test_opt_in_save_assigns_format_template() {
		add_filter( 'pfbt_register_format_templates', '__return_true' );
		$post_id = self::factory()->post->create();
		set_post_format( $post_id, 'aside' );

		PFBT_Format_Styles::rest_assign_template( get_post( $post_id ), new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id ), true );

		$this->assertSame( 'single-format-aside', get_post_meta( $post_id, '_wp_page_template', true ) );
	}

	/**
	 * The v2 single fallback follows assigned and post-specific templates.
	 */
	public function test_v2_single_template_follows_specific_candidates() {
		update_option( PFBT_Block_Templates::OPTION_KEY, true );
		add_theme_support( 'block-templates' );
		$post_id = self::factory()->post->create();
		set_post_format( $post_id, 'aside' );
		$this->go_to( get_permalink( $post_id ) );

		$templates = array( 'assigned.php', 'single-post-example.php', 'single-post.php', 'single.php' );
		$this->assertSame(
			array( 'assigned.php', 'single-post-example.php', 'single-post-aside', 'single-post.php', 'single.php' ),
			apply_filters( 'single_template_hierarchy', $templates )
		);
	}

	/**
	 * The v2 archive fallback follows the theme's matching format-term template.
	 */
	public function test_v2_archive_template_follows_format_term_candidate() {
		update_option( PFBT_Block_Templates::OPTION_KEY, true );
		add_theme_support( 'block-templates' );
		$post_id = self::factory()->post->create();
		set_post_format( $post_id, 'aside' );
		$url = get_term_link( 'post-format-aside', 'post_format' );
		$this->assertIsString( $url );
		$this->go_to( $url );

		$templates = array( 'taxonomy-post_format-post-format-aside.php', 'taxonomy-post_format.php', 'taxonomy.php' );
		$this->assertSame(
			array( 'taxonomy-post_format-post-format-aside.php', 'archive-post-format-aside', 'taxonomy-post_format.php', 'taxonomy.php' ),
			apply_filters( 'taxonomy_template_hierarchy', $templates )
		);
	}

	/**
	 * The default single hierarchy stays intact for a post with a format.
	 */
	public function test_v2_single_hierarchy_is_unchanged_without_opt_in() {
		$post_id = self::factory()->post->create();
		set_post_format( $post_id, 'aside' );
		$this->go_to( get_permalink( $post_id ) );

		$templates = array( 'single-post-example.php', 'single-post.php', 'single.php' );
		$this->assertSame( $templates, apply_filters( 'single_template_hierarchy', $templates ) );
	}

	/**
	 * Core resolves the registered v2 templates for the two opted-in routes.
	 */
	public function test_v2_templates_resolve_for_single_and_format_archive() {
		global $_wp_current_template_id, $_wp_current_template_content;

		update_option( PFBT_Block_Templates::OPTION_KEY, true );
		$registry     = WP_Block_Templates_Registry::get_instance();
		$before       = array_keys( $registry->get_all_registered() );
		$old_id       = $_wp_current_template_id;
		$old_html     = $_wp_current_template_content;
		$old_features = $GLOBALS['_wp_theme_features'] ?? array();

		try {
			$this->assertTrue( wp_is_block_theme() );
			// Switching themes in a test does not rerun Core's after_setup_theme hook.
			add_theme_support( 'block-templates' );
			PFBT_Block_Templates::instance()->register_templates();
			$post_id = self::factory()->post->create();
			set_post_format( $post_id, 'aside' );

			$this->go_to( get_permalink( $post_id ) );
			$this->assertTrue( is_singular( 'post' ) );
			$_wp_current_template_id = null;
			$this->assertSame( ABSPATH . WPINC . '/template-canvas.php', get_single_template() );
			$this->assertSame( 'twentytwentyfive//single-post-aside', $_wp_current_template_id );

			$specific_template = self::factory()->post->create(
				array(
					'post_type'    => 'wp_template',
					'post_status'  => 'publish',
					'post_name'    => 'single-post',
					'post_content' => '<!-- wp:paragraph --><p>Assigned post template</p><!-- /wp:paragraph -->',
				)
			);
			$this->assertIsArray( wp_set_object_terms( $specific_template, 'twentytwentyfive', 'wp_theme' ) );

			foreach ( array( 'single-post', 'single', 'single-post.html', 'single.html' ) as $assigned ) {
				update_post_meta( $post_id, '_wp_page_template', $assigned );
				$this->go_to( get_permalink( $post_id ) );
				$this->assertSame( $assigned, get_page_template_slug( $post_id ) );
				$_wp_current_template_id = null;
				$this->assertSame( ABSPATH . WPINC . '/template-canvas.php', get_single_template() );
				$this->assertSame( 'twentytwentyfive//' . str_replace( '.html', '', $assigned ), $_wp_current_template_id );
			}

			$url = get_term_link( 'post-format-aside', 'post_format' );
			$this->assertIsString( $url );
			$this->go_to( $url );
			$this->assertTrue( is_tax( 'post_format' ) );
			$_wp_current_template_id = null;
			$this->assertSame( ABSPATH . WPINC . '/template-canvas.php', get_taxonomy_template() );
			$this->assertSame( 'twentytwentyfive//archive-post-format-aside', $_wp_current_template_id );
		} finally {
			foreach ( array_diff( array_keys( $registry->get_all_registered() ), $before ) as $id ) {
				unregister_block_template( $id );
			}
			$GLOBALS['_wp_theme_features'] = $old_features;
			$_wp_current_template_id       = $old_id;
			$_wp_current_template_content  = $old_html;
		}
	}
	/**
	 * A stale extensionless assignment cannot promote a generic PHP template.
	 */
	public function test_v2_routing_preserves_hybrid_php_precedence() {
		$roots    = $GLOBALS['wp_theme_directories'];
		$features = $GLOBALS['_wp_theme_features'] ?? array();
		update_option( PFBT_Block_Templates::OPTION_KEY, true );

		try {
			register_theme_directory( PFBT_PLUGIN_DIR . 'tests/fixtures/themes' );
			wp_clean_themes_cache();
			switch_theme( 'pfbt-hybrid-routing' );
			add_theme_support( 'block-templates' );
			$post_id = self::factory()->post->create( array( 'post_name' => 'hybrid-example' ) );
			set_post_format( $post_id, 'aside' );
			update_post_meta( $post_id, '_wp_page_template', 'single-post' );
			$this->go_to( get_permalink( $post_id ) );

			$this->assertSame( 'pfbt-hybrid-routing', get_stylesheet() );
			$this->assertTrue( is_singular( 'post' ) );
			$this->assertSame( get_stylesheet_directory() . '/single-post-hybrid-example.php', get_single_template() );
		} finally {
			switch_theme( 'twentytwentyfive' );
			$GLOBALS['wp_theme_directories'] = $roots;
			$GLOBALS['_wp_theme_features']   = $features;
			wp_clean_themes_cache();
		}
	}

	/**
	 * Switch to a fixture theme, failing when its files are missing.
	 *
	 * @param string $stylesheet Fixture theme directory name.
	 * @param bool   $blocks     Whether the theme supports block templates.
	 */
	private function use_fixture_theme( $stylesheet, $blocks ) {
		register_theme_directory( PFBT_PLUGIN_DIR . 'tests/fixtures/themes' );
		wp_clean_themes_cache();
		$this->assertTrue( wp_get_theme( $stylesheet )->exists(), "Fixture theme {$stylesheet} must exist." );
		switch_theme( $stylesheet );
		// Switching themes in a test does not rerun Core's after_setup_theme hook.
		if ( $blocks ) {
			add_theme_support( 'block-templates' );
		} else {
			remove_theme_support( 'block-templates' );
		}
		$this->assertSame( $stylesheet, get_stylesheet() );
	}

	/**
	 * Run a callback with format templates on, then restore theme state.
	 *
	 * @param callable $test Test body.
	 */
	private function with_format_templates( $test ) {
		global $_wp_current_template_id;

		$roots       = $GLOBALS['wp_theme_directories'];
		$features    = $GLOBALS['_wp_theme_features'] ?? array();
		$template_id = $_wp_current_template_id;
		update_option( PFBT_Block_Templates::OPTION_KEY, true );

		try {
			$test();
		} finally {
			switch_theme( 'twentytwentyfive' );
			$GLOBALS['wp_theme_directories'] = $roots;
			$GLOBALS['_wp_theme_features']   = $features;
			$_wp_current_template_id         = $template_id;
			wp_clean_themes_cache();
		}
	}

	/**
	 * Switch to the block parent's child theme that ships format-named PHP files.
	 *
	 * Core never lists single-post-aside.php or archive-post-format-aside.php,
	 * so the format candidate must resolve only as a block template.
	 */
	private function use_php_child_fixture() {
		$this->use_fixture_theme( 'pfbt-php-child', true );
		$this->assertSame( 'pfbt-block-parent', get_template() );
		$this->assertFileExists( get_stylesheet_directory() . '/single-post-aside.php' );
		$this->assertFileExists( get_stylesheet_directory() . '/archive-post-format-aside.php' );
		$this->assertFileExists( get_template_directory() . '/templates/single-post-aside.html' );
		$this->assertFileExists( get_template_directory() . '/templates/archive-post-format-aside.html' );
	}

	/**
	 * A child single-post-aside.php stays out of single routing.
	 */
	public function test_v2_single_candidate_skips_child_php_file() {
		$this->with_format_templates(
			function () {
				global $_wp_current_template_id;

				$this->use_php_child_fixture();
				$post_id = self::factory()->post->create( array( 'post_name' => 'release-notes' ) );
				set_post_format( $post_id, 'aside' );
				$this->go_to( get_permalink( $post_id ) );
				$this->assertTrue( is_singular( 'post' ) );
				$_wp_current_template_id = null;
				$this->assertSame( ABSPATH . WPINC . '/template-canvas.php', get_single_template(), 'Single route loaded a child PHP file.' );
				$this->assertSame( 'pfbt-php-child//single-post-aside', $_wp_current_template_id );
			}
		);
	}

	/**
	 * A child archive-post-format-aside.php stays out of archive routing.
	 */
	public function test_v2_archive_candidate_skips_child_php_file() {
		$this->with_format_templates(
			function () {
				global $_wp_current_template_id;

				$this->use_php_child_fixture();
				$post_id = self::factory()->post->create();
				set_post_format( $post_id, 'aside' );
				$url = get_term_link( 'post-format-aside', 'post_format' );
				$this->assertIsString( $url );
				$this->go_to( $url );
				$this->assertTrue( is_tax( 'post_format' ) );
				$_wp_current_template_id = null;
				$this->assertSame( ABSPATH . WPINC . '/template-canvas.php', get_taxonomy_template(), 'Archive route loaded a child PHP file.' );
				$this->assertSame( 'pfbt-php-child//archive-post-format-aside', $_wp_current_template_id );
			}
		);
	}

	/**
	 * A theme's own block format template still wins with format templates on.
	 */
	public function test_v2_theme_block_format_template_wins() {
		$this->with_format_templates(
			function () {
				global $_wp_current_template_id;

				$this->use_fixture_theme( 'pfbt-block-parent', true );
				$this->assertTrue( wp_is_block_theme() );
				$post_id = self::factory()->post->create( array( 'post_name' => 'release-notes' ) );
				set_post_format( $post_id, 'aside' );
				$this->go_to( get_permalink( $post_id ) );
				$_wp_current_template_id = null;

				$this->assertSame( ABSPATH . WPINC . '/template-canvas.php', get_single_template() );
				$this->assertSame( 'pfbt-block-parent//single-post-aside', $_wp_current_template_id );
			}
		);
	}

	/**
	 * Assigned format slugs in any spelling.
	 *
	 * @return array[]
	 */
	public function data_assigned_format_slugs() {
		return array(
			'bare' => array( 'single-post-aside' ),
			'html' => array( 'single-post-aside.html' ),
			'php'  => array( 'single-post-aside.php' ),
		);
	}

	/**
	 * An assigned format template keeps priority over a post-specific one.
	 *
	 * @dataProvider data_assigned_format_slugs
	 *
	 * @param string $assigned Value stored in _wp_page_template.
	 */
	public function test_v2_assigned_format_slug_outranks_post_specific_template( $assigned ) {
		$this->with_format_templates(
			function () use ( $assigned ) {
				global $_wp_current_template_id;

				add_theme_support( 'block-templates' );
				foreach ( array( 'single-post-aside', 'single-post-example' ) as $slug ) {
					$template = self::factory()->post->create(
						array(
							'post_type'    => 'wp_template',
							'post_status'  => 'publish',
							'post_name'    => $slug,
							'post_content' => "<!-- wp:paragraph --><p>{$slug}</p><!-- /wp:paragraph -->",
						)
					);
					$this->assertIsArray( wp_set_object_terms( $template, 'twentytwentyfive', 'wp_theme' ) );
				}

				$post_id = self::factory()->post->create( array( 'post_name' => 'example' ) );
				set_post_format( $post_id, 'aside' );
				update_post_meta( $post_id, '_wp_page_template', $assigned );
				$this->go_to( get_permalink( $post_id ) );
				$this->assertSame( $assigned, get_page_template_slug( $post_id ) );
				$_wp_current_template_id = null;

				$this->assertSame( ABSPATH . WPINC . '/template-canvas.php', get_single_template() );
				$this->assertSame( 'twentytwentyfive//single-post-aside', $_wp_current_template_id );
			}
		);
	}

	/**
	 * A classic theme keeps Core's PHP hierarchy with format templates on.
	 */
	public function test_v2_routing_leaves_classic_theme_hierarchy_unchanged() {
		$this->with_format_templates(
			function () {
				$this->use_fixture_theme( 'pfbt-classic-routing', false );
				$this->assertFalse( wp_is_block_theme() );
				$this->assertFalse( current_theme_supports( 'block-templates' ) );
				$this->assertFileExists( get_stylesheet_directory() . '/single-post-aside.php' );

				$post_id = self::factory()->post->create( array( 'post_name' => 'classic-example' ) );
				set_post_format( $post_id, 'aside' );
				$this->go_to( get_permalink( $post_id ) );
				$single = array( 'single-post-classic-example.php', 'single-post.php', 'single.php' );
				$this->assertSame( $single, apply_filters( 'single_template_hierarchy', $single ) );
				$this->assertSame( get_stylesheet_directory() . '/single.php', get_single_template() );

				$url = get_term_link( 'post-format-aside', 'post_format' );
				$this->assertIsString( $url );
				$this->go_to( $url );
				$taxonomy = array( 'taxonomy-post_format-post-format-aside.php', 'taxonomy-post_format.php', 'taxonomy.php' );
				$this->assertSame( $taxonomy, apply_filters( 'taxonomy_template_hierarchy', $taxonomy ) );
			}
		);
	}
}
