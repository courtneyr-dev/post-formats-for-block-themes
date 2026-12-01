<?php
/**
 * Stored format-template assignments resolve through core after upgrade.
 *
 * Runs core's real resolver (get_single_template() -> locate_block_template())
 * on Twenty Twenty-Five. With the opt-in off, a post that stored
 * `single-format-aside`, bare or namespaced, renders the theme's single.
 * With it on, it renders the plugin's format template. A Site Editor
 * customization of single-format-aside keeps rendering either way.
 *
 * @package PostFormatsBlockThemes
 */

/**
 * Class Test_Format_Template_Resolution
 */
class Test_Format_Template_Resolution extends WP_UnitTestCase {

	/**
	 * Stylesheet active before the case switched themes.
	 *
	 * @var string
	 */
	private $previous_theme;

	/**
	 * Theme features before the case added block-template support.
	 *
	 * @var array
	 */
	private $previous_features;

	/**
	 * Run on Twenty Twenty-Five.
	 */
	public function set_up() {
		parent::set_up();
		$this->previous_theme = get_stylesheet();
		$this->assertTrue( wp_get_theme( 'twentytwentyfive' )->exists(), 'Twenty Twenty-Five must be installed in the test suite.' );
		switch_theme( 'twentytwentyfive' );
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_clean_theme_json_cache();
		// Core adds this on after_setup_theme for block themes; switch_theme() in a test doesn't rerun it.
		$this->previous_features = $GLOBALS['_wp_theme_features'] ?? array();
		add_theme_support( 'block-templates' );
		$this->assertTrue( wp_is_block_theme(), 'Twenty Twenty-Five should be a block theme.' );
	}

	/**
	 * Restore the theme and filters.
	 */
	public function tear_down() {
		remove_all_filters( 'pfbt_register_format_templates' );
		unset( $GLOBALS['_wp_current_template_id'], $GLOBALS['_wp_current_template_content'] );
		$GLOBALS['_wp_theme_features'] = $this->previous_features;
		switch_theme( $this->previous_theme );
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_clean_theme_json_cache();
		parent::tear_down();
	}

	/**
	 * Resolve the template core would render for a post.
	 *
	 * @param string $stored Stored _wp_page_template.
	 * @return string Resolved template id (theme-or-source//slug).
	 */
	private function resolve( $stored ) {
		$post_id = self::factory()->post->create();
		set_post_format( $post_id, 'aside' );
		update_post_meta( $post_id, '_wp_page_template', $stored );

		$this->go_to( get_permalink( $post_id ) );
		$this->assertTrue( is_single(), 'The request did not resolve to the post.' );
		unset( $GLOBALS['_wp_current_template_id'] );

		get_single_template();

		$this->assertNotEmpty( $GLOBALS['_wp_current_template_id'] ?? '', 'Core resolved no block template.' );
		return $GLOBALS['_wp_current_template_id'];
	}

	/**
	 * Off: the bare stored slug renders the theme's single.
	 */
	public function test_off_bare_slug_renders_theme_single() {
		$this->assertSame( 'twentytwentyfive//single', $this->resolve( 'single-format-aside' ) );
	}

	/**
	 * Off: the namespaced stored id renders the theme's single.
	 */
	public function test_off_namespaced_id_renders_theme_single() {
		$this->assertSame( 'twentytwentyfive//single', $this->resolve( 'post-formats-for-block-themes//single-format-aside' ) );
	}

	/**
	 * On: the bare stored slug renders the format template.
	 */
	public function test_on_bare_slug_renders_format_template() {
		add_filter( 'pfbt_register_format_templates', '__return_true' );

		$this->assertSame( 'single-format-aside', substr( strrchr( $this->resolve( 'single-format-aside' ), '/' ), 1 ) );
	}

	/**
	 * On: the namespaced stored id the repair tool used to write renders the format template.
	 */
	public function test_on_namespaced_id_renders_format_template() {
		add_filter( 'pfbt_register_format_templates', '__return_true' );

		$this->assertSame( 'single-format-aside', substr( strrchr( $this->resolve( 'post-formats-for-block-themes//single-format-aside' ), '/' ), 1 ) );
	}

	/**
	 * Off or on: a Site Editor customization keeps rendering.
	 */
	public function test_site_editor_customization_keeps_rendering() {
		$custom = self::factory()->post->create(
			array(
				'post_type'    => 'wp_template',
				'post_name'    => 'single-format-aside',
				'post_title'   => 'Aside (customized)',
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:paragraph --><p>Customized aside</p><!-- /wp:paragraph -->',
				'tax_input'    => array( 'wp_theme' => array( 'twentytwentyfive' ) ),
			)
		);
		wp_set_post_terms( $custom, array( 'twentytwentyfive' ), 'wp_theme' );

		$this->assertSame( 'twentytwentyfive//single-format-aside', $this->resolve( 'single-format-aside' ) );
		$this->assertStringContainsString( 'Customized aside', $GLOBALS['_wp_current_template_content'] );

		add_filter( 'pfbt_register_format_templates', '__return_true' );

		$this->assertSame( 'twentytwentyfive//single-format-aside', $this->resolve( 'single-format-aside' ) );
	}
}
