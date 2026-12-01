<?php
/**
 * The plugin must not restyle core/quote site-wide.
 *
 * Quote styling ships only as opt-in block style variations
 * (styles/quote-variations/). The plugin's theme.json merge must leave
 * every core/quote on the active theme exactly as the theme styles it.
 *
 * @package PostFormatsBlockThemes
 * @covers PFBT_Format_Styles::merge_theme_json
 */

/**
 * Class Test_Quote_No_Global_Restyle
 */
class Test_Quote_No_Global_Restyle extends WP_UnitTestCase {

	/**
	 * Reset theme.json caches so each read reflects the current filters.
	 */
	private function flush_theme_json() {
		WP_Theme_JSON_Resolver::clean_cached_data();
		wp_clean_theme_json_cache();
	}

	/**
	 * Collect every rule in a stylesheet whose selector targets core/quote.
	 *
	 * @param string $css Stylesheet.
	 * @return string[] Matching rules, in source order.
	 */
	private function quote_rules( $css ) {
		preg_match_all( '/[^{}]*\.wp-block-quote[^{}]*\{[^{}]*\}/', $css, $matches );
		return array_map( 'trim', $matches[0] );
	}

	/**
	 * The merge adds no core/quote block styles to the theme's data.
	 */
	public function test_merge_adds_no_core_quote_styles() {
		$data   = new WP_Theme_JSON_Data(
			array(
				'version' => 3,
				'styles'  => array( 'blocks' => array() ),
			),
			'theme'
		);
		$merged = PFBT_Format_Styles::merge_theme_json( $data )->get_data();

		$this->assertArrayNotHasKey( 'core/quote', $merged['styles']['blocks'] ?? array() );
	}

	/**
	 * Twenty Twenty-Five's core/quote CSS is identical with and without the plugin's merge.
	 */
	public function test_core_quote_css_identical_with_and_without_plugin_on_twentytwentyfive() {
		if ( ! wp_get_theme( 'twentytwentyfive' )->exists() ) {
			$this->markTestSkipped( 'Twenty Twenty-Five is not installed in this test suite.' );
		}
		$previous = get_stylesheet();
		switch_theme( 'twentytwentyfive' );

		$this->flush_theme_json();
		$with = $this->quote_rules( wp_get_global_stylesheet() );

		remove_filter( 'wp_theme_json_data_theme', array( 'PFBT_Format_Styles', 'merge_theme_json' ) );
		$this->flush_theme_json();
		$without = $this->quote_rules( wp_get_global_stylesheet() );
		add_filter( 'wp_theme_json_data_theme', array( 'PFBT_Format_Styles', 'merge_theme_json' ) );
		$this->flush_theme_json();

		switch_theme( $previous );
		$this->flush_theme_json();

		$this->assertNotEmpty( $without, 'Twenty Twenty-Five should style core/quote itself.' );
		$this->assertSame( $without, $with );
	}
}
