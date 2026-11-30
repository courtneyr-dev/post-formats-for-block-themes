<?php
/**
 * The Repair tool's template table shows each template's state in text.
 *
 * Current and expected template names were inline red (#d63638) and green
 * (#00a32a) on core's <code> background, at 3.77:1 and 2.67:1, and the
 * color added nothing the column headers don't already say.
 *
 * @package PostFormatsForBlockThemes
 */

class Test_Repair_Template_State_Text extends WP_UnitTestCase {

	/**
	 * Render the real template with one template issue.
	 *
	 * @return string Page HTML.
	 */
	private function render_page() {
		$template = PFBT_PLUGIN_DIR . 'templates/repair-tool-page.php';
		$this->assertFileExists( $template );

		$scan_results     = array(
			'total_scanned'  => 1,
			'correct'        => 1,
			'mismatch_count' => 0,
			'mismatches'     => array(),
			'undo_repairs'   => array(),
		);
		$template_results = array(
			'total_scanned' => 1,
			'correct'       => 0,
			'issue_count'   => 1,
			'issues'        => array(
				array(
					'post_id'           => 555,
					'post_title'        => 'A gallery post',
					'post_url'          => 'https://example.test/?p=555',
					'format'            => 'gallery',
					'current_template'  => 'single',
					'expected_template' => 'single-format-gallery',
				),
			),
		);

		ob_start();
		include $template;
		return (string) ob_get_clean();
	}

	public function test_template_names_carry_no_inline_color() {
		$html = $this->render_page();

		$this->assertStringContainsString( '<h3>Template Issues</h3>', $html );
		$this->assertStringContainsString( '>single-format-gallery</code>', $html );
		$this->assertDoesNotMatchRegularExpression( '/<code[^>]*style="[^"]*color/i', $html );
	}

	public function test_each_template_name_sits_under_a_header_that_names_its_state() {
		$html = $this->render_page();
		$doc  = new DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html );
		libxml_clear_errors();
		$xpath = new DOMXPath( $doc );

		$table = $xpath->query( '//div[contains(@class,"pfbt-template-issues")]//table' )->item( 0 );
		$this->assertNotNull( $table, 'The template issues table renders.' );

		$headers = array();
		foreach ( $xpath->query( './/thead//th', $table ) as $th ) {
			$headers[] = trim( $th->textContent );
		}
		$cells = $xpath->query( './/tbody/tr[1]/td', $table );

		$by_header = array();
		foreach ( $cells as $i => $td ) {
			$by_header[ $headers[ $i ] ?? '' ] = trim( $td->textContent );
		}
		$this->assertSame( 'single', $by_header['Current Template'] ?? null );
		$this->assertSame( 'single-format-gallery', $by_header['Expected Template'] ?? null );
	}
}
