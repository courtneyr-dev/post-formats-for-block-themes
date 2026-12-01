<?php
/**
 * The plugin changes only template assignments it owns.
 *
 * A `single-format-*` name doesn't make an assignment the plugin's.
 * Ownership is what the stored value resolves to: the plugin owns
 * exactly `post-formats-for-block-themes//single-format-{format}`, or a
 * bare `single-format-{format}` for one of its nine formats when the
 * active theme and the Site Editor have no template of that slug.
 * Everything else is the site's, and neither the repair tool nor any
 * REST path flags, clears or overwrites it, with templates on or off.
 * With templates on, a template an author chose is never repaired.
 *
 * @package PostFormatsBlockThemes
 */

/**
 * Class Test_Template_Ownership
 */
class Test_Template_Ownership extends WP_UnitTestCase {

	/**
	 * Admin user id.
	 *
	 * @var int
	 */
	private static $admin;

	/**
	 * Stylesheet before the case.
	 *
	 * @var string
	 */
	private $previous_theme;

	/**
	 * Theme roots before the case.
	 *
	 * @var array
	 */
	private $previous_roots;

	/**
	 * Theme features before the case.
	 *
	 * @var array
	 */
	private $previous_features;

	/**
	 * Create an administrator for REST requests.
	 *
	 * @param WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$admin = $factory->user->create( array( 'role' => 'administrator' ) );
	}

	/**
	 * Save the theme state.
	 */
	public function set_up() {
		parent::set_up();
		$this->previous_theme    = get_stylesheet();
		$this->previous_roots    = $GLOBALS['wp_theme_directories'];
		$this->previous_features = $GLOBALS['_wp_theme_features'] ?? array();
		wp_set_current_user( self::$admin );
		$this->use_theme( 'twentytwentyfive' );
	}

	/**
	 * Restore the theme, roots, features and filters.
	 */
	public function tear_down() {
		remove_all_filters( 'pfbt_register_format_templates' );
		if ( WP_Block_Templates_Registry::get_instance()->is_registered( 'acme-formats//single-format-aside' ) ) {
			unregister_block_template( 'acme-formats//single-format-aside' );
		}
		unset( $GLOBALS['_wp_current_template_id'], $GLOBALS['_wp_current_template_content'] );
		$GLOBALS['wp_theme_directories'] = $this->previous_roots;
		wp_clean_themes_cache();
		switch_theme( $this->previous_theme );
		$GLOBALS['_wp_theme_features'] = $this->previous_features;
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_clean_theme_json_cache();
		parent::tear_down();
	}

	/**
	 * Activate a block theme the way a request would see it.
	 *
	 * @param string $stylesheet Theme slug.
	 */
	private function use_theme( $stylesheet ) {
		if ( 'pfbt-format-theme' === $stylesheet ) {
			register_theme_directory( PFBT_PLUGIN_DIR . 'tests/fixtures/themes' );
			wp_clean_themes_cache();
		}
		$this->assertTrue( wp_get_theme( $stylesheet )->exists(), "Theme {$stylesheet} must be available to the test suite." );
		switch_theme( $stylesheet );
		$this->assertSame( $stylesheet, get_stylesheet() );
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_clean_theme_json_cache();
		add_theme_support( 'block-templates' );
	}

	/**
	 * A Site Editor template saved for the active theme.
	 *
	 * @param string $slug Template slug.
	 */
	private function site_editor_template( $slug, $origin = '' ) {
		$id = self::factory()->post->create(
			array(
				'post_type'    => 'wp_template',
				'post_name'    => $slug,
				'post_title'   => 'Site Editor ' . $slug,
				'post_status'  => 'publish',
				'post_content' => '<!-- wp:paragraph --><p>Site Editor template</p><!-- /wp:paragraph -->',
			)
		);
		wp_set_post_terms( $id, array( get_stylesheet() ), 'wp_theme' );
		if ( '' !== $origin ) {
			update_post_meta( $id, 'origin', $origin );
		}
	}

	/**
	 * A post with a format and a stored template.
	 *
	 * @param string $format   Format.
	 * @param string $template Stored _wp_page_template.
	 * @param bool   $manual   Whether an author chose it.
	 * @return int
	 */
	private function post( $format, $template, $manual = false ) {
		$post_id = self::factory()->post->create();
		set_post_format( $post_id, $format );
		update_post_meta( $post_id, '_wp_page_template', $template );
		if ( $manual ) {
			update_post_meta( $post_id, '_pfbt_manual_template', true );
			update_post_meta( $post_id, '_pfbt_manual_template_slug', $template );
		}
		return $post_id;
	}

	/**
	 * Call a private static repair-tool method.
	 *
	 * @param string $method Method.
	 * @param mixed  ...$args Arguments.
	 * @return mixed
	 */
	private function repair( $method, ...$args ) {
		$ref = new ReflectionMethod( 'PFBT_Repair_Tool', $method );
		$ref->setAccessible( true );
		return $ref->invoke( null, ...$args );
	}

	/**
	 * Post ids the repair scan flags.
	 *
	 * @return int[]
	 */
	private function flagged() {
		return array_map( 'intval', array_column( $this->repair( 'scan_templates' )['issues'], 'post_id' ) );
	}

	/**
	 * Save only a format through the REST API.
	 *
	 * @param int    $post_id Post id.
	 * @param string $format  Format.
	 */
	private function rest_save_format( $post_id, $format ) {
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$request->set_body_params( array( 'format' => $format ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
	}

	/**
	 * The template core resolves for a post.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	private function resolve( $post_id ) {
		$this->go_to( get_permalink( $post_id ) );
		$this->assertTrue( is_single(), 'The request did not resolve to the post.' );
		unset( $GLOBALS['_wp_current_template_id'] );
		get_single_template();
		$this->assertNotEmpty( $GLOBALS['_wp_current_template_id'] ?? '', 'Core resolved no block template.' );
		return $GLOBALS['_wp_current_template_id'];
	}

	/**
	 * Every way the plugin could change a site-owned assignment leaves it alone.
	 *
	 * @param int    $post_id  Post id.
	 * @param string $stored   Stored value.
	 * @param string $context  Label for messages.
	 */
	private function assert_site_owned_untouched( $post_id, $stored, $context ) {
		$this->assertNotContains( $post_id, $this->flagged(), "{$context}: the repair scan flagged a site-owned template." );
		$this->repair( 'fix_single_template', $post_id, get_post_format( $post_id ) );
		$this->assertSame( $stored, get_post_meta( $post_id, '_wp_page_template', true ), "{$context}: the repair fix changed a site-owned template." );
		$format = get_post_format( $post_id );
		$this->rest_save_format( $post_id, $format );
		$this->assertSame( $stored, get_post_meta( $post_id, '_wp_page_template', true ), "{$context}: a format-only save changed a site-owned template." );
		$this->rest_save_format( $post_id, 'quote' === $format ? 'aside' : 'quote' );
		$this->assertSame( $stored, get_post_meta( $post_id, '_wp_page_template', true ), "{$context}: a format-to-format save changed a site-owned template." );
		set_post_format( $post_id, $format );
		$this->rest_save_format( $post_id, 'standard' );
		$this->assertSame( $stored, get_post_meta( $post_id, '_wp_page_template', true ), "{$context}: switching to standard cleared a site-owned template." );
	}

	/**
	 * A Site Editor single-format-aside is the site's, off and on, and keeps rendering.
	 */
	public function test_site_editor_template_is_site_owned() {
		$this->site_editor_template( 'single-format-aside' );

		foreach ( array( 'off' => '__return_false', 'on' => '__return_true' ) as $mode => $cb ) {
			remove_all_filters( 'pfbt_register_format_templates' );
			add_filter( 'pfbt_register_format_templates', $cb );
			$post_id = $this->post( 'aside', 'single-format-aside' );

			$this->assert_site_owned_untouched( $post_id, 'single-format-aside', "Site Editor, templates {$mode}" );
			set_post_format( $post_id, 'aside' );
			$this->assertSame( 'twentytwentyfive//single-format-aside', $this->resolve( $post_id ), "Site Editor, templates {$mode}" );
		}
	}

	/**
	 * A theme's own templates/single-format-aside.html is the site's, off and on.
	 */
	public function test_theme_file_template_is_site_owned() {
		$this->use_theme( 'pfbt-format-theme' );

		foreach ( array( 'off' => '__return_false', 'on' => '__return_true' ) as $mode => $cb ) {
			remove_all_filters( 'pfbt_register_format_templates' );
			add_filter( 'pfbt_register_format_templates', $cb );
			$post_id = $this->post( 'aside', 'single-format-aside' );

			$this->assert_site_owned_untouched( $post_id, 'single-format-aside', "theme file, templates {$mode}" );
			set_post_format( $post_id, 'aside' );
			$this->assertSame( 'pfbt-format-theme//single-format-aside', $this->resolve( $post_id ), "theme file, templates {$mode}" );
		}
	}

	/**
	 * Another theme's namespaced format template is never the plugin's.
	 */
	public function test_other_namespace_is_site_owned() {
		foreach ( array( 'off' => '__return_false', 'on' => '__return_true' ) as $mode => $cb ) {
			remove_all_filters( 'pfbt_register_format_templates' );
			add_filter( 'pfbt_register_format_templates', $cb );
			$post_id = $this->post( 'aside', 'other-theme//single-format-aside' );

			$this->assert_site_owned_untouched( $post_id, 'other-theme//single-format-aside', "other namespace, templates {$mode}" );
		}
	}

	/**
	 * A single-format-* slug for a format the plugin doesn't ship is the site's.
	 */
	public function test_non_plugin_format_slug_is_site_owned() {
		$post_id = $this->post( 'aside', 'single-format-editorial' );

		$this->assert_site_owned_untouched( $post_id, 'single-format-editorial', 'non-plugin slug, templates off' );
	}

	/**
	 * With templates on, a template an author chose is never repaired or cleared.
	 */
	public function test_manual_template_untouched_with_templates_on() {
		add_filter( 'pfbt_register_format_templates', '__return_true' );
		$post_id = $this->post( 'aside', 'single-format-quote', true );

		$this->assert_site_owned_untouched( $post_id, 'single-format-quote', 'manual choice, templates on' );
	}

	/**
	 * The plugin still owns, and cleans up, its own assignments.
	 */
	public function test_plugin_owned_assignments_still_cleaned() {
		$bare       = $this->post( 'aside', 'single-format-aside' );
		$namespaced = $this->post( 'quote', 'post-formats-for-block-themes//single-format-quote' );

		$this->assertContains( $bare, $this->flagged() );
		$this->assertContains( $namespaced, $this->flagged() );
		$this->repair( 'fix_single_template', $namespaced, 'quote' );
		$this->assertSame( '', get_post_meta( $namespaced, '_wp_page_template', true ) );

		add_filter( 'pfbt_register_format_templates', '__return_true' );
		$this->rest_save_format( $bare, 'standard' );
		$this->assertSame( '', get_post_meta( $bare, '_wp_page_template', true ) );
	}

	/**
	 * Another plugin's registered single-format-aside is the site's, off and on.
	 */
	public function test_other_plugin_template_is_site_owned() {
		register_block_template(
			'acme-formats//single-format-aside',
			array(
				'title'   => 'Acme aside',
				'content' => '<!-- wp:post-content /-->',
			)
		);

		foreach ( array( 'off' => '__return_false', 'on' => '__return_true' ) as $mode => $cb ) {
			remove_all_filters( 'pfbt_register_format_templates' );
			add_filter( 'pfbt_register_format_templates', $cb );
			$post_id = $this->post( 'aside', 'single-format-aside' );

			$this->assert_site_owned_untouched( $post_id, 'single-format-aside', "other plugin, templates {$mode}" );
		}
	}

	/**
	 * The plugin's own template, customized in the Site Editor, is still the plugin's:
	 * switching a post to standard clears it, so the post stops rendering the aside template.
	 */
	public function test_customized_plugin_template_is_plugin_owned() {
		add_filter( 'pfbt_register_format_templates', '__return_true' );
		$this->site_editor_template( 'single-format-aside', 'plugin' );
		$post_id = $this->post( 'aside', 'single-format-aside' );

		$this->rest_save_format( $post_id, 'standard' );

		$this->assertSame( '', get_post_meta( $post_id, '_wp_page_template', true ) );
		$this->assertSame( 'twentytwentyfive//single', $this->resolve( $post_id ) );
	}

	/**
	 * With templates off, the repair tool never clears an author's choice.
	 */
	public function test_manual_template_untouched_with_templates_off() {
		$post_id = $this->post( 'aside', 'single-format-aside', true );

		$this->assertNotContains( $post_id, $this->flagged() );
		$this->repair( 'fix_single_template', $post_id, 'aside' );
		$this->assertSame( 'single-format-aside', get_post_meta( $post_id, '_wp_page_template', true ) );
	}

	/**
	 * A direct lookup for another theme's namespace gets nothing from the plugin.
	 */
	public function test_direct_lookup_other_namespace_not_served() {
		add_filter( 'pfbt_register_format_templates', '__return_true' );

		$this->assertNull( PFBT_Format_Styles::get_block_file_template( null, 'other-theme//single-format-aside', 'wp_template' ) );
		$this->assertNull( get_block_template( 'other-theme//single-format-aside' ) );
	}

	/**
	 * A direct lookup of a slug the active theme ships returns the theme's file.
	 */
	public function test_direct_lookup_theme_owned_slug_served_by_theme() {
		add_filter( 'pfbt_register_format_templates', '__return_true' );
		$this->use_theme( 'pfbt-format-theme' );

		$request  = new WP_REST_Request( 'GET', '/wp/v2/templates/pfbt-format-theme//single-format-aside' );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'theme', $response->get_data()['source'] );
		$this->assertSame( 'theme', get_block_template( 'pfbt-format-theme//single-format-aside' )->source );
	}

	/**
	 * The plugin's own namespace is still served by direct lookup with templates on.
	 */
	public function test_direct_lookup_plugin_namespace_served() {
		add_filter( 'pfbt_register_format_templates', '__return_true' );

		$template = PFBT_Format_Styles::get_block_file_template( null, 'post-formats-for-block-themes//single-format-aside', 'wp_template' );

		$this->assertInstanceOf( 'WP_Block_Template', $template );
		$this->assertSame( 'plugin', $template->source );
	}

	/**
	 * The repair scan asks core about each slug once, not once per post.
	 */
	public function test_scan_looks_up_each_slug_once() {
		foreach ( range( 1, 3 ) as $n ) {
			$this->post( 'aside', 'single-format-aside' );
		}
		$lookups = 0;
		add_filter(
			'get_block_templates',
			function ( $templates, $query ) use ( &$lookups ) {
				if ( array( 'single-format-aside' ) === ( $query['slug__in'] ?? null ) ) {
					++$lookups;
				}
				return $templates;
			},
			10,
			2
		);

		$this->repair( 'scan_templates' );

		$this->assertSame( 1, $lookups );
	}
}
