<?php
/**
 * Every format-template hook respects the opt-in.
 *
 * With `pfbt_register_format_templates` off (the default), the plugin
 * reads and writes no post template: REST saves keep the theme's
 * template, REST responses and template queries are core's, and the
 * legacy template types and warning suppression are not registered.
 * With it on, automatic cleanup and assignment touch only assignments
 * the plugin made (a single-format-* slug), never a theme template.
 *
 * @package PostFormatsBlockThemes
 */

/**
 * Class Test_Template_Hooks_Opt_In
 */
class Test_Template_Hooks_Opt_In extends WP_UnitTestCase {

	/**
	 * Admin user id.
	 *
	 * @var int
	 */
	private static $admin;

	/**
	 * Stylesheet active before the case switched themes.
	 *
	 * @var string
	 */
	private $previous_theme;

	/**
	 * Create an administrator for REST requests.
	 *
	 * @param WP_UnitTest_Factory $factory Factory.
	 */
	public static function wpSetUpBeforeClass( $factory ) {
		self::$admin = $factory->user->create( array( 'role' => 'administrator' ) );
	}

	/**
	 * Run on Twenty Twenty-Five as an administrator.
	 */
	public function set_up() {
		parent::set_up();
		$this->previous_theme = get_stylesheet();
		$this->assertTrue( wp_get_theme( 'twentytwentyfive' )->exists(), 'Twenty Twenty-Five must be installed in the test suite.' );
		switch_theme( 'twentytwentyfive' );
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_clean_theme_json_cache();
		wp_set_current_user( self::$admin );
	}

	/**
	 * Restore the theme, filters and any test template.
	 */
	public function tear_down() {
		remove_all_filters( 'pfbt_register_format_templates' );
		if ( function_exists( 'unregister_block_template' ) && WP_Block_Templates_Registry::get_instance()->is_registered( 'pfbt-test//post-wide' ) ) {
			unregister_block_template( 'pfbt-test//post-wide' );
		}
		switch_theme( $this->previous_theme );
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_clean_theme_json_cache();
		parent::tear_down();
	}

	/**
	 * A post with a format and a stored template.
	 *
	 * @param string $format   Post format, or 'standard'.
	 * @param string $template Stored _wp_page_template.
	 * @return int Post id.
	 */
	private function post_with_template( $format, $template ) {
		$post_id = self::factory()->post->create();
		if ( 'standard' !== $format ) {
			set_post_format( $post_id, $format );
		}
		update_post_meta( $post_id, '_wp_page_template', $template );
		return $post_id;
	}

	/**
	 * Save a post through the REST API with only a format change.
	 *
	 * @param int    $post_id Post id.
	 * @param string $format  Format sent.
	 */
	private function rest_save_format( $post_id, $format ) {
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$request->set_body_params( array( 'format' => $format ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
	}

	/**
	 * Off: a format-only save to standard keeps the theme's template.
	 */
	public function test_off_standard_save_keeps_theme_template() {
		$post_id = $this->post_with_template( 'aside', 'theme-wide' );

		$this->rest_save_format( $post_id, 'standard' );

		$this->assertSame( 'theme-wide', get_post_meta( $post_id, '_wp_page_template', true ) );
	}

	/**
	 * Off: a format-only save to standard keeps even a stale plugin slug;
	 * clearing those is the repair tool's job, on request.
	 */
	public function test_off_standard_save_writes_no_meta() {
		$post_id = $this->post_with_template( 'aside', 'single-format-aside' );

		$this->rest_save_format( $post_id, 'standard' );

		$this->assertSame( 'single-format-aside', get_post_meta( $post_id, '_wp_page_template', true ) );
	}

	/**
	 * On: a format-only save never removes a theme template.
	 */
	public function test_on_standard_save_keeps_theme_template() {
		add_filter( 'pfbt_register_format_templates', '__return_true' );
		$post_id = $this->post_with_template( 'aside', 'theme-wide' );

		$this->rest_save_format( $post_id, 'standard' );

		$this->assertSame( 'theme-wide', get_post_meta( $post_id, '_wp_page_template', true ) );
	}

	/**
	 * On: a format save never replaces a theme template with a format template.
	 */
	public function test_on_format_save_keeps_theme_template() {
		add_filter( 'pfbt_register_format_templates', '__return_true' );
		$post_id = $this->post_with_template( 'aside', 'theme-wide' );

		$this->rest_save_format( $post_id, 'aside' );

		$this->assertSame( 'theme-wide', get_post_meta( $post_id, '_wp_page_template', true ) );
	}

	/**
	 * On: switching to standard clears the plugin's own assignment.
	 */
	public function test_on_standard_save_clears_plugin_assignment() {
		add_filter( 'pfbt_register_format_templates', '__return_true' );
		$post_id = $this->post_with_template( 'aside', 'single-format-aside' );

		$this->rest_save_format( $post_id, 'standard' );

		$this->assertSame( '', get_post_meta( $post_id, '_wp_page_template', true ) );
	}

	/**
	 * Off: the manual-template branch writes no plugin meta.
	 */
	public function test_off_manual_template_branch_writes_nothing() {
		$post_id = $this->post_with_template( 'aside', 'theme-wide' );
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$request->set_param( 'template', 'other-theme-template' );

		PFBT_Format_Styles::rest_assign_template( get_post( $post_id ), $request, false );

		$this->assertSame( '', get_post_meta( $post_id, '_pfbt_manual_template', true ) );
		$this->assertSame( '', get_post_meta( $post_id, '_pfbt_manual_template_slug', true ) );
		$this->assertSame( 'theme-wide', get_post_meta( $post_id, '_wp_page_template', true ) );
	}

	/**
	 * Off: the template query filter returns core's arguments untouched.
	 *
	 * Core 7.1's templates controller applies no query filter, so this
	 * checks the callback itself.
	 */
	public function test_off_template_query_untouched() {
		$args = array( 'post_type' => 'post' );

		$this->assertSame( $args, PFBT_Format_Styles::filter_rest_template_query( $args, new WP_REST_Request( 'GET', '/wp/v2/templates' ) ) );
	}

	/**
	 * Off: the templates endpoint lists a theme template meant for posts.
	 */
	public function test_off_templates_endpoint_lists_theme_post_templates() {
		register_block_template(
			'pfbt-test//post-wide',
			array(
				'title'      => 'Wide post',
				'content'    => '<!-- wp:post-content /-->',
				'post_types' => array( 'post' ),
			)
		);
		$request = new WP_REST_Request( 'GET', '/wp/v2/templates' );
		$request->set_param( 'post_type', 'post' );

		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertContains( 'post-wide', wp_list_pluck( $response->get_data(), 'slug' ) );
	}

	/**
	 * Off: a post with no template reports core's empty string.
	 */
	public function test_off_post_rest_response_template_is_empty_string() {
		$post_id = self::factory()->post->create();
		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . $post_id );
		$request->set_param( 'context', 'edit' );

		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '', $response->get_data()['template'] );
	}

	/**
	 * Off: template REST responses carry no plugin fields.
	 */
	public function test_off_template_rest_response_untouched() {
		$template       = new WP_Block_Template();
		$template->slug = 'single-format-aside';
		$response       = new WP_REST_Response( array( 'slug' => 'single-format-aside' ) );

		$result = PFBT_Format_Styles::hide_format_templates_from_rest( $response, $template, new WP_REST_Request() );

		$this->assertSame( array( 'slug' => 'single-format-aside' ), $result->get_data() );
	}

	/**
	 * Off: the template title filter returns core's title.
	 */
	public function test_off_display_name_untouched() {
		$this->assertSame( 'Core title', PFBT_Format_Styles::fix_template_display_name( 'Core title', 'single-format-aside' ) );
	}

	/**
	 * The legacy template types register only with the opt-in.
	 */
	public function test_template_types_follow_the_opt_in() {
		$this->assertArrayNotHasKey( 'single-format-aside', get_default_block_template_types() );

		add_filter( 'pfbt_register_format_templates', '__return_true' );

		$this->assertArrayHasKey( 'single-format-aside', get_default_block_template_types() );
	}

	/**
	 * The template-type warning suppression applies only with the opt-in.
	 */
	public function test_warning_suppression_follows_the_opt_in() {
		$this->assertTrue( function_exists( 'pfbt_suppress_format_template_type_warning' ), 'The suppression handler must be a named, testable function.' );
		$args = array( E_WARNING, 'Undefined array key "single-format-aside"', ABSPATH . WPINC . '/block-template.php', 10 );

		$this->assertFalse( pfbt_suppress_format_template_type_warning( ...$args ) );

		add_filter( 'pfbt_register_format_templates', '__return_true' );

		$this->assertTrue( pfbt_suppress_format_template_type_warning( ...$args ) );
		$this->assertFalse( pfbt_suppress_format_template_type_warning( E_WARNING, 'Undefined array key "other"', ABSPATH . WPINC . '/block-template.php', 10 ) );
	}
}
