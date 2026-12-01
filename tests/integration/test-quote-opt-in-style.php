<?php
/**
 * Quote styling is opt-in on any theme.
 *
 * On Twenty Twenty-Five a plain core/quote keeps exactly the theme's
 * rules, and the plugin's `pfbt-quote` block style variation paints the
 * side rule only on quotes that choose it.
 *
 * @package PostFormatsBlockThemes
 * @covers PFBT_Format_Styles::register_block_styles
 */

/**
 * Class Test_Quote_Opt_In_Style
 */
class Test_Quote_Opt_In_Style extends WP_UnitTestCase {

	/**
	 * Run every case on Twenty Twenty-Five. A missing theme fails the test:
	 * a skipped run would prove nothing.
	 */
	public function set_up() {
		parent::set_up();
		$this->assertTrue(
			wp_get_theme( 'twentytwentyfive' )->exists(),
			'Twenty Twenty-Five must be installed in the test suite.'
		);
		switch_theme( 'twentytwentyfive' );
		$this->flush_theme_json();
	}

	/**
	 * Restore the variation if a case removed it, and drop cached styles.
	 */
	public function tear_down() {
		if ( ! WP_Block_Styles_Registry::get_instance()->is_registered( 'core/quote', 'pfbt-quote' ) ) {
			PFBT_Format_Styles::register_block_styles();
		}
		$this->flush_theme_json();
		parent::tear_down();
	}

	/**
	 * Reset theme.json caches so each read reflects the current registry.
	 */
	private function flush_theme_json() {
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_clean_theme_json_cache();
	}

	/**
	 * Rules in a stylesheet whose selector targets core/quote.
	 *
	 * @param string $css Stylesheet.
	 * @return string[] Rules, in source order.
	 */
	private function quote_rules( $css ) {
		preg_match_all( '/[^{}]*\.wp-block-quote[^{}]*\{[^{}]*\}/', $css, $matches );
		return array_map( 'trim', $matches[0] );
	}

	/**
	 * Rules that target core/quote without any block style variation class.
	 *
	 * @param string $css Stylesheet.
	 * @return string[] Rules.
	 */
	private function plain_quote_rules( $css ) {
		$rules = array();
		foreach ( $this->quote_rules( $css ) as $rule ) {
			$selector = substr( $rule, 0, strpos( $rule, '{' ) );
			if ( false === strpos( $selector, 'is-style-' ) ) {
				$rules[] = $rule;
			}
		}
		return $rules;
	}

	/**
	 * The variation exists for core/quote on a default install.
	 */
	public function test_pfbt_quote_variation_is_registered() {
		$this->assertTrue(
			WP_Block_Styles_Registry::get_instance()->is_registered( 'core/quote', 'pfbt-quote' ),
			'core/quote has no pfbt-quote block style variation.'
		);
	}

	/**
	 * A plain quote's CSS is the theme's own, with or without the variation.
	 */
	public function test_plain_quote_has_no_plugin_border() {
		$with = $this->plain_quote_rules( wp_get_global_stylesheet() );

		unregister_block_style( 'core/quote', 'pfbt-quote' );
		$this->flush_theme_json();
		$without = $this->plain_quote_rules( wp_get_global_stylesheet() );

		$this->assertNotEmpty( $without, 'Twenty Twenty-Five should style core/quote itself.' );
		$this->assertSame( $without, $with );
		foreach ( $with as $rule ) {
			$this->assertStringNotContainsString( 'border-left-width:4px', $rule );
		}
	}

	/**
	 * A quote that opts in gets the 4px side rule and its padding.
	 */
	public function test_opt_in_quote_paints_side_rule() {
		$rules = array_values(
			array_filter(
				$this->quote_rules( wp_get_global_stylesheet() ),
				function ( $rule ) {
					return false !== strpos( substr( $rule, 0, strpos( $rule, '{' ) ), '.is-style-pfbt-quote' );
				}
			)
		);

		$this->assertNotEmpty( $rules, 'No CSS rule targets .wp-block-quote.is-style-pfbt-quote.' );
		$css = implode( "\n", $rules );
		$this->assertStringContainsString( 'border-left-width:4px', $css );
		$this->assertStringContainsString( 'border-left-style:solid', $css );
		$this->assertStringContainsString( 'border-left-color:currentcolor', $css );
		$this->assertMatchesRegularExpression( '/padding-left:\s*var\(--wp--preset--spacing--medium,\s*1\.25rem\)/', $css );
	}

	/**
	 * Removing the variation removes its CSS: the rule is the variation's,
	 * not leftover theme.json data.
	 */
	public function test_opt_in_css_disappears_with_the_variation() {
		unregister_block_style( 'core/quote', 'pfbt-quote' );
		$this->flush_theme_json();

		$this->assertStringNotContainsString( 'is-style-pfbt-quote', wp_get_global_stylesheet() );
	}
}
