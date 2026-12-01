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
	 * Drop whitespace around declaration colons, so `prop: value` and
	 * `prop:value` compare equal.
	 *
	 * @param string $css Stylesheet.
	 * @return string
	 */
	private function normalize( $css ) {
		return preg_replace( '/\s*:\s*/', ':', $css );
	}

	/**
	 * Rules in a stylesheet whose selector targets core/quote.
	 *
	 * @param string $css Stylesheet.
	 * @return string[] Rules, in source order.
	 */
	private function quote_rules( $css ) {
		preg_match_all( '/[^{}]*\.wp-block-quote[^{}]*\{[^{}]*\}/', $this->normalize( $css ), $matches );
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
	 * Render one quote block and return its HTML and the variation CSS it added.
	 *
	 * Core prints block style variation CSS per rendered block, scoped to
	 * a unique instance class (is-style-{name}--{n}) on that block.
	 *
	 * @param string $class_name Block className attribute, or '' for none.
	 * @return array{html: string, css: string}
	 */
	private function render_quote( $class_name ) {
		$GLOBALS['wp_styles'] = new WP_Styles();
		$attrs                = $class_name ? ' ' . wp_json_encode( array( 'className' => $class_name ) ) : '';
		$classes              = trim( 'wp-block-quote ' . $class_name );
		$html                 = do_blocks( "<!-- wp:quote{$attrs} --><blockquote class=\"{$classes}\"><!-- wp:paragraph --><p>Quoted.</p><!-- /wp:paragraph --></blockquote><!-- /wp:quote -->" );
		$after                = wp_styles()->get_data( 'block-style-variation-styles', 'after' );

		return array(
			'html' => $html,
			'css'  => is_array( $after ) ? $this->normalize( implode( "\n", $after ) ) : '',
		);
	}

	/**
	 * A rendered quote that opts in gets the 4px side rule and its padding,
	 * scoped to that quote's own instance class.
	 */
	public function test_opt_in_quote_paints_side_rule() {
		$out = $this->render_quote( 'is-style-pfbt-quote' );

		$this->assertSame( 1, preg_match( '/\bis-style-pfbt-quote--\d+\b/', $out['html'], $m ), 'The rendered quote carries no pfbt-quote instance class.' );
		$instance = $m[0];

		preg_match_all( '/[^{}]*\.' . preg_quote( $instance, '/' ) . '(?![\w-])[^{}]*\{[^{}]*\}/', $out['css'], $rules );
		$this->assertNotEmpty( $rules[0], "No CSS rule targets .{$instance}." );
		$css = implode( "\n", $rules[0] );
		$this->assertStringContainsString( 'border-left-width:4px', $css );
		$this->assertStringContainsString( 'border-left-style:solid', $css );
		$this->assertStringContainsString( 'border-left-color:currentcolor', $css );
		$this->assertMatchesRegularExpression( '/padding-left:var\(--wp--preset--spacing--medium,\s*1\.25rem\)/', $css );
	}

	/**
	 * A rendered plain quote gets no instance class and no variation CSS.
	 */
	public function test_rendered_plain_quote_gets_no_variation_css() {
		$out = $this->render_quote( '' );

		$this->assertStringNotContainsString( 'is-style-', $out['html'] );
		$this->assertSame( '', $out['css'] );
	}

	/**
	 * Without the variation, an opted-in quote gets no side rule: the CSS
	 * is the variation's, not leftover theme data.
	 */
	public function test_opt_in_css_disappears_with_the_variation() {
		unregister_block_style( 'core/quote', 'pfbt-quote' );
		$this->flush_theme_json();

		$out = $this->render_quote( 'is-style-pfbt-quote' );

		$this->assertStringNotContainsString( 'border-left-width:4px', $out['css'] );
		$this->assertDoesNotMatchRegularExpression( '/is-style-pfbt-quote--\d+/', $out['html'] );
	}
}
