<?php
/**
 * The repair tool's template scan and fix respect the opt-in.
 *
 * Off (the default): format posts without a template are correct; the
 * only issue is a stale plugin assignment (single-format-*, bare or
 * namespaced), and fixing it clears that meta. A theme template is
 * never flagged or touched, on or off.
 *
 * @package PostFormatsBlockThemes
 */

/**
 * Class Test_Repair_Tool_Template_Opt_In
 */
class Test_Repair_Tool_Template_Opt_In extends WP_UnitTestCase {

	/**
	 * Drop the opt-in between cases.
	 */
	public function tear_down() {
		remove_all_filters( 'pfbt_register_format_templates' );
		parent::tear_down();
	}

	/**
	 * Call a private static method on the repair tool.
	 *
	 * @param string $method Method name.
	 * @param array  $args   Arguments.
	 * @return mixed
	 */
	private function call( $method, ...$args ) {
		$ref = new ReflectionMethod( 'PFBT_Repair_Tool', $method );
		$ref->setAccessible( true );
		return $ref->invoke( null, ...$args );
	}

	/**
	 * A post with a format and an optional stored template.
	 *
	 * @param string $format   Post format, or 'standard'.
	 * @param string $template Stored _wp_page_template, or '' for none.
	 * @return int Post id.
	 */
	private function post( $format, $template = '' ) {
		$post_id = self::factory()->post->create();
		if ( 'standard' !== $format ) {
			set_post_format( $post_id, $format );
		}
		if ( '' !== $template ) {
			update_post_meta( $post_id, '_wp_page_template', $template );
		}
		return $post_id;
	}

	/**
	 * Post ids the scan flagged.
	 *
	 * @return int[]
	 */
	private function flagged() {
		return array_map( 'intval', wp_list_pluck( $this->call( 'scan_templates' )['issues'], 'post_id' ) );
	}

	/**
	 * Off: a format post with no template is not an issue.
	 */
	public function test_off_scan_does_not_flag_format_posts() {
		$post_id = $this->post( 'aside' );

		$this->assertNotContains( $post_id, $this->flagged() );
	}

	/**
	 * Off: stale plugin assignments, bare and namespaced, are flagged to clear.
	 */
	public function test_off_scan_flags_stale_plugin_assignments() {
		$bare       = $this->post( 'aside', 'single-format-aside' );
		$namespaced = $this->post( 'quote', 'post-formats-for-block-themes//single-format-quote' );

		$issues = wp_list_pluck( $this->call( 'scan_templates' )['issues'], null, 'post_id' );

		$this->assertArrayHasKey( $bare, $issues );
		$this->assertArrayHasKey( $namespaced, $issues );
		$this->assertSame( __( '(default)', 'post-formats-for-block-themes' ), $issues[ $bare ]['expected_template'] );
	}

	/**
	 * Off: fixing a stale assignment clears the meta.
	 */
	public function test_off_fix_clears_stale_assignment() {
		$post_id = $this->post( 'aside', 'post-formats-for-block-themes//single-format-aside' );

		$this->assertTrue( $this->call( 'fix_single_template', $post_id, 'aside' ) );

		$this->assertSame( '', get_post_meta( $post_id, '_wp_page_template', true ) );
	}

	/**
	 * Off: fixing never writes a format template and never touches a theme template.
	 */
	public function test_off_fix_leaves_theme_template() {
		$post_id = $this->post( 'aside', 'theme-wide' );

		$this->call( 'fix_single_template', $post_id, 'aside' );

		$this->assertSame( 'theme-wide', get_post_meta( $post_id, '_wp_page_template', true ) );
	}

	/**
	 * On or off: a theme template is never flagged.
	 */
	public function test_theme_templates_never_flagged() {
		$standard = $this->post( 'standard', 'theme-wide' );
		$aside    = $this->post( 'aside', 'theme-wide' );

		$this->assertNotContains( $standard, $this->flagged() );
		$this->assertNotContains( $aside, $this->flagged() );

		add_filter( 'pfbt_register_format_templates', '__return_true' );

		$this->assertNotContains( $standard, $this->flagged() );
		$this->assertNotContains( $aside, $this->flagged() );
	}

	/**
	 * On: a format post with no template is flagged, and fixing assigns
	 * the bare slug the editor and the save hook use.
	 */
	public function test_on_fix_assigns_format_template() {
		add_filter( 'pfbt_register_format_templates', '__return_true' );
		$post_id = $this->post( 'aside' );

		$this->assertContains( $post_id, $this->flagged() );
		$this->assertTrue( $this->call( 'fix_single_template', $post_id, 'aside' ) );

		$this->assertSame( 'single-format-aside', get_post_meta( $post_id, '_wp_page_template', true ) );
		$this->assertNotContains( $post_id, $this->flagged() );
	}
}
