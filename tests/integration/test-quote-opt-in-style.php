<?php
/**
 * Quote styling is opt-in on any theme.
 *
 * On Twenty Twenty-Five a plain core/quote keeps exactly the theme's
 * rules, and the plugin's `pfbt-quote` block style variation paints a
 * side rule only on quotes that choose it. The rule uses logical
 * properties, so it sits on the inline-start side in right-to-left
 * languages too.
 *
 * @package PostFormatsBlockThemes
 * @covers PFBT_Format_Styles::register_block_styles
 */

/**
 * Class Test_Quote_Opt_In_Style
 */
class Test_Quote_Opt_In_Style extends WP_UnitTestCase {

	/**
	 * Stylesheet active before the case switched themes.
	 *
	 * @var string
	 */
	private $previous_theme;

	/**
	 * The styles registry the case started with.
	 *
	 * @var WP_Styles|null
	 */
	private $previous_styles;

	/**
	 * Run every case on Twenty Twenty-Five. A missing theme fails the test:
	 * a skipped run would prove nothing.
	 */
	public function set_up() {
		parent::set_up();
		$this->previous_theme  = get_stylesheet();
		$this->previous_styles = $GLOBALS['wp_styles'] ?? null;
		$this->assertTrue(
			wp_get_theme( 'twentytwentyfive' )->exists(),
			'Twenty Twenty-Five must be installed in the test suite.'
		);
		switch_theme( 'twentytwentyfive' );
		$this->flush_theme_json();
	}

	/**
	 * Restore the variation, the theme and the styles registry.
	 */
	public function tear_down() {
		if ( ! WP_Block_Styles_Registry::get_instance()->is_registered( 'core/quote', 'pfbt-quote' ) ) {
			PFBT_Format_Styles::register_block_styles();
		}
		$GLOBALS['wp_styles'] = $this->previous_styles;
		switch_theme( $this->previous_theme );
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
	 * Drop whitespace around declaration colons.
	 *
	 * @param string $css Stylesheet.
	 * @return string
	 */
	private function normalize( $css ) {
		return preg_replace( '/\s*:\s*/', ':', $css );
	}

	/**
	 * Rules that target core/quote without any block style variation class.
	 *
	 * @param string $css Stylesheet.
	 * @return string[] Rules.
	 */
	private function plain_quote_rules( $css ) {
		preg_match_all( '/[^{}]*\.wp-block-quote[^{}]*\{[^{}]*\}/', $this->normalize( $css ), $matches );
		$rules = array();
		foreach ( array_map( 'trim', $matches[0] ) as $rule ) {
			if ( false === strpos( substr( $rule, 0, strpos( $rule, '{' ) ), 'is-style-' ) ) {
				$rules[] = $rule;
			}
		}
		return $rules;
	}

	/**
	 * Inline CSS core attaches to any style handle for registered block styles.
	 *
	 * @return string
	 */
	private function enqueued_block_style_css() {
		$GLOBALS['wp_styles'] = new WP_Styles();
		enqueue_block_styles_assets();
		$css = '';
		foreach ( wp_styles()->registered as $handle => $dep ) {
			$after = wp_styles()->get_data( $handle, 'after' );
			if ( is_array( $after ) ) {
				$css .= implode( "\n", $after ) . "\n";
			}
		}
		return $this->normalize( $css );
	}

	/**
	 * The variation's registry entry.
	 *
	 * @return array
	 */
	private function variation() {
		$styles = WP_Block_Styles_Registry::get_instance()->get_registered_styles_for_block( 'core/quote' );
		$this->assertArrayHasKey( 'pfbt-quote', $styles, 'core/quote has no pfbt-quote block style variation.' );
		return $styles['pfbt-quote'];
	}

	/**
	 * The label names the plugin and collides with no other quote style's label.
	 */
	public function test_label_does_not_collide() {
		$label = strtolower( $this->variation()['label'] );

		$others = array();
		foreach ( include PFBT_PLUGIN_DIR . 'includes/definitions/quote-style-variations.php' as $definition ) {
			$others[] = strtolower( $definition['label'] );
		}
		foreach ( WP_Block_Styles_Registry::get_instance()->get_registered_styles_for_block( 'core/quote' ) as $name => $style ) {
			if ( 'pfbt-quote' !== $name ) {
				$others[] = strtolower( $style['label'] );
			}
		}

		$this->assertNotContains( $label, $others );
		$this->assertStringContainsString( 'plugin', $label );
	}

	/**
	 * The rule uses logical properties only, so RTL gets it on the right.
	 */
	public function test_side_rule_uses_logical_properties() {
		$css = $this->normalize( (string) ( $this->variation()['inline_style'] ?? '' ) );

		$this->assertStringContainsString( '.wp-block-quote.is-style-pfbt-quote', $css );
		$this->assertStringContainsString( 'border-inline-start:4px solid currentcolor', $css );
		$this->assertMatchesRegularExpression( '/padding-inline-start:var\(--wp--preset--spacing--medium,\s*1\.25rem\)/', $css );
		$this->assertDoesNotMatchRegularExpression( '/(border|padding)-(left|right)/', $css );
	}

	/**
	 * Core prints the rule, and every selector it prints is scoped to the variation.
	 */
	public function test_enqueued_rule_is_scoped_to_the_variation() {
		$css = $this->enqueued_block_style_css();

		$this->assertStringContainsString( 'border-inline-start:4px solid currentcolor', $css );
		preg_match_all( '/([^{}]*)\{[^{}]*border-inline-start:4px solid currentcolor[^{}]*\}/', $css, $m );
		$this->assertNotEmpty( $m[1], 'No enqueued rule carries the side rule.' );
		foreach ( $m[1] as $selector ) {
			foreach ( array_map( 'trim', explode( ',', $selector ) ) as $part ) {
				$this->assertStringContainsString( '.is-style-pfbt-quote', $part );
			}
		}
	}

	/**
	 * Twenty Twenty-Five's own core/quote rules in the global stylesheet are
	 * the same with the variation registered and unregistered.
	 */
	public function test_theme_quote_rules_unchanged_by_the_variation() {
		$with = $this->plain_quote_rules( wp_get_global_stylesheet() );

		unregister_block_style( 'core/quote', 'pfbt-quote' );
		$this->flush_theme_json();
		$without = $this->plain_quote_rules( wp_get_global_stylesheet() );

		$this->assertNotEmpty( $without, 'Twenty Twenty-Five should style core/quote itself.' );
		$this->assertSame( $without, $with );
		foreach ( $with as $rule ) {
			$this->assertStringNotContainsString( 'border-left-width:4px', $rule );
			$this->assertStringNotContainsString( 'border-inline-start:4px', $rule );
		}
	}

	/**
	 * No block-style CSS core enqueues reaches a plain quote: every rule
	 * that names core/quote is scoped to a variation class on every
	 * selector, whatever it declares.
	 */
	public function test_enqueued_block_style_css_never_targets_a_plain_quote() {
		$css = $this->enqueued_block_style_css();
		preg_match_all( '/([^{}]*)\{[^{}]*\}/', $css, $m );
		$quote_selectors = array_filter(
			$m[1],
			function ( $selector ) {
				return false !== strpos( $selector, 'wp-block-quote' );
			}
		);

		$this->assertNotEmpty( $quote_selectors, 'No enqueued block-style rule names core/quote.' );
		foreach ( $quote_selectors as $selector ) {
			foreach ( array_map( 'trim', explode( ',', $selector ) ) as $part ) {
				if ( false !== strpos( $part, 'wp-block-quote' ) ) {
					$this->assertStringContainsString( '.is-style-', $part, "Unscoped quote rule: {$part}" );
				}
			}
		}
	}

	/**
	 * The variation also resets the other sides, so an RTL quote shows one rule.
	 */
	public function test_side_rule_resets_other_border_widths() {
		$css = $this->normalize( (string) ( $this->variation()['inline_style'] ?? '' ) );

		$this->assertMatchesRegularExpression( '/border-width:0[;}]/', $css );
		$this->assertGreaterThan( strpos( $css, 'border-width:0' ), strpos( $css, 'border-inline-start:4px' ), 'border-inline-start must follow the reset.' );
	}

	/**
	 * Without the variation, nothing prints the side rule.
	 */
	public function test_rule_disappears_with_the_variation() {
		unregister_block_style( 'core/quote', 'pfbt-quote' );

		$this->assertStringNotContainsString( 'is-style-pfbt-quote', $this->enqueued_block_style_css() );
	}
}
