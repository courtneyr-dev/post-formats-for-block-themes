<?php
/**
 * Abilities report format templates only when they're served.
 *
 * @package PostFormatsBlockThemes
 */

/**
 * Class Test_Abilities_Template_Opt_In
 */
class Test_Abilities_Template_Opt_In extends WP_UnitTestCase {

	/**
	 * Abilities instance.
	 *
	 * @var PFBT_Core_Abilities
	 */
	private $abilities;

	/**
	 * Load the abilities class directly, as the registration tests do.
	 */
	public function set_up() {
		parent::set_up();
		require_once PFBT_PLUGIN_DIR . 'includes/abilities/class-pfbt-core-abilities.php';
		$this->abilities = PFBT_Core_Abilities::instance();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Drop the opt-in between cases.
	 */
	public function tear_down() {
		remove_all_filters( 'pfbt_register_format_templates' );
		parent::tear_down();
	}

	/**
	 * Off: no ability names a single-format-* template.
	 */
	public function test_off_abilities_report_no_format_template() {
		$post_id = self::factory()->post->create();
		set_post_format( $post_id, 'quote' );

		$this->assertSame( '', $this->abilities->execute_get_format_template( array( 'format' => 'quote' ) )['template_slug'] );
		$this->assertSame( '', $this->abilities->execute_get_post_format( array( 'post_id' => $post_id ) )['template_slug'] );
		foreach ( $this->abilities->execute_list_formats( array( 'include_templates' => true ) )['formats'] as $format ) {
			$this->assertSame( '', $format['template'], "Format {$format['slug']} names a template." );
		}
	}

	/**
	 * On: the abilities name the format template.
	 */
	public function test_on_abilities_report_format_template() {
		add_filter( 'pfbt_register_format_templates', '__return_true' );
		$post_id = self::factory()->post->create();
		set_post_format( $post_id, 'quote' );

		$this->assertSame( 'single-format-quote', $this->abilities->execute_get_format_template( array( 'format' => 'quote' ) )['template_slug'] );
		$this->assertSame( 'single-format-quote', $this->abilities->execute_get_post_format( array( 'post_id' => $post_id ) )['template_slug'] );
	}
}
