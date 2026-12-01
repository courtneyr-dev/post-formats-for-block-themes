<?php
/**
 * PFBT-03 (settings half and repair tool): admin styles come from one
 * enqueued stylesheet with no hard-coded light-mode colors.
 *
 * @package PostFormatsForBlockThemes
 */

class Test_Admin_Stylesheet extends WP_UnitTestCase {

	public function tear_down() {
		wp_dequeue_style( 'pfbt-admin' );
		wp_deregister_style( 'pfbt-admin' );
		parent::tear_down();
	}

	public function test_icon_set_picker_prints_no_style_block() {
		ob_start();
		PFBT_Settings_Page::render_icon_set_picker();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'pfbt-icon-set-option', $html, 'the picker rendered' );
		$this->assertStringNotContainsString( '<style', $html );
	}

	/**
	 * @dataProvider admin_screens
	 *
	 * @param string $hook_suffix Admin page hook suffix.
	 * @param bool   $enqueued    Whether the stylesheet should load there.
	 */
	public function test_stylesheet_loads_only_on_the_plugins_screens( $hook_suffix, $enqueued ) {
		PFBT_Repair_Tool::enqueue_styles( $hook_suffix );
		$this->assertSame( $enqueued, wp_style_is( 'pfbt-admin', 'enqueued' ), $hook_suffix );
	}

	public static function admin_screens() {
		return array(
			'settings'    => array( 'settings_page_pfbt-settings', true ),
			'repair tool' => array( 'tools_page_pfbt-repair-tool', true ),
			'dashboard'   => array( 'index.php', false ),
		);
	}

	public function test_repair_tool_adds_no_inline_css_to_wp_admin() {
		PFBT_Repair_Tool::enqueue_styles( 'tools_page_pfbt-repair-tool' );
		$after = (array) wp_styles()->get_data( 'wp-admin', 'after' );
		$this->assertStringNotContainsString( 'pfbt', implode( "\n", $after ) );
	}

	public function test_stylesheet_has_no_hard_coded_colors() {
		$file = PFBT_PLUGIN_DIR . 'styles/admin.css';
		$this->assertFileExists( $file );
		$css = (string) file_get_contents( $file );
		$this->assertStringContainsString( '.pfbt-icon-set-option', $css, 'the picker rules moved into the file' );
		$this->assertStringContainsString( 'var(--wp-admin-theme-color', $css, 'selection uses the admin scheme' );

		$without_comments = preg_replace( '#/\*.*?\*/#s', '', $css );
		$this->assertDoesNotMatchRegularExpression( '/#[0-9a-f]{3,8}\b/i', $without_comments, 'no hex colors' );
		$this->assertDoesNotMatchRegularExpression( '/\b(rgba?|hsla?)\(/i', $without_comments, 'no rgb() or hsl() colors' );
		$this->assertDoesNotMatchRegularExpression( '/:\s*(white|black)\b/i', $without_comments, 'no named light-mode colors' );
	}
}
