<?php
/**
 * Wave 9 admin review, Post Format Repair (PFBT-02, PFBT-03, PFBT-04).
 *
 * - PFBT-02: each row's Apply and Fix button names its post, and the
 *   screen says that row actions don't honor dry run (2.4.6).
 * - PFBT-03: no Dashicons, inline hex or inline <style> on the screen;
 *   status reads from text and core notice styles.
 * - PFBT-04: headings, labels and buttons are in sentence case.
 *
 * @package PostFormatsForBlockThemes
 */

class Test_Repair_Admin_Review extends WP_UnitTestCase {

	/**
	 * Render the real template with one format mismatch and one template issue.
	 *
	 * @return DOMXPath Page markup.
	 */
	private function render_page( $template_only = false ) {
		$template = PFBT_PLUGIN_DIR . 'templates/repair-tool-page.php';
		$this->assertFileExists( $template );

		$scan_results     = array(
			'total_scanned'  => 2,
			'correct'        => 1,
			'mismatch_count' => 1,
			'mismatches'     => array(
				array(
					'post_id'          => 555,
					'post_title'       => 'Holiday photos',
					'post_url'         => 'https://example.test/?p=555',
					'current_format'   => 'standard',
					'suggested_format' => 'gallery',
					'first_block'      => 'core/gallery',
				),
			),
			'undo_repairs'   => array(),
		);
		$template_results = array(
			'total_scanned' => 1,
			'correct'       => 0,
			'issue_count'   => 1,
			'issues'        => array(
				array(
					'post_id'           => 556,
					'post_title'        => 'A quote post',
					'post_url'          => 'https://example.test/?p=556',
					'format'            => 'quote',
					'current_template'  => 'single',
					'expected_template' => 'single-format-quote',
				),
			),
		);

		if ( $template_only ) {
			$scan_results['correct']        = 2;
			$scan_results['mismatch_count'] = 0;
			$scan_results['mismatches']     = array();
		}

		ob_start();
		include $template;
		$html = (string) ob_get_clean();
		$this->assertNotSame( '', trim( $html ), 'the repair screen rendered' );

		$doc = new DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><body>' . $html . '</body>' );
		libxml_clear_errors();
		return new DOMXPath( $doc );
	}

	/**
	 * Whitespace-collapsed text of a node.
	 *
	 * @param DOMNode $node Node.
	 * @return string Text.
	 */
	private function text( $node ) {
		return trim( preg_replace( '/\s+/', ' ', $node->textContent ) );
	}

	public function test_row_buttons_name_their_post() {
		$xpath = $this->render_page();

		$apply = $xpath->query( '//div[contains(@class,"pfbt-mismatches")]//tbody//button' );
		$this->assertSame( 1, $apply->length, 'one Apply button for the one mismatch' );
		$this->assertSame( 'Apply Gallery format to Holiday photos (ID 555)', $this->text( $apply->item( 0 ) ) );
		$visible = $xpath->query( './text()', $apply->item( 0 ) );
		$this->assertSame( 'Apply', trim( $visible->item( 0 )->textContent ), 'the visible label stays Apply, and the accessible name starts with it' );

		$fix = $xpath->query( '//div[contains(@class,"pfbt-template-issues")]//tbody//button' );
		$this->assertSame( 1, $fix->length, 'one Fix button for the one template issue' );
		$this->assertSame( 'Fix template for A quote post (ID 556)', $this->text( $fix->item( 0 ) ) );
	}

	public function test_screen_says_row_actions_ignore_dry_run() {
		$xpath = $this->render_page();
		$note  = $xpath->query( '//div[contains(@class,"pfbt-mismatches")]//p[contains(@class,"description")]' );
		$this->assertSame( 1, $note->length, 'the mismatches table has a note' );
		$this->assertSame( "Each row's Apply button changes its post right away. Dry run applies only to Apply all suggestions.", $this->text( $note->item( 0 ) ) );
	}

	public function test_template_only_repair_says_fix_saves_right_away() {
		$xpath = $this->render_page( true );
		$this->assertSame( 0, $xpath->query( '//div[contains(@class,"pfbt-mismatches")]' )->length, 'precondition: no format mismatches' );
		$this->assertSame( 1, $xpath->query( '//div[contains(@class,"pfbt-template-issues")]//tbody//button' )->length, 'precondition: one Fix button' );

		$note = $xpath->query( '//div[contains(@class,"pfbt-template-issues")]/p[contains(@class,"description")]' );
		$this->assertSame( 1, $note->length, 'the template issues table has a note' );
		$this->assertSame( "Each row's Fix button changes its post's template right away.", $this->text( $note->item( 0 ) ) );
	}

	public function test_no_dashicons_inline_hex_or_style_block() {
		$xpath = $this->render_page();
		$this->assertSame( 0, $xpath->query( '//*[contains(@class,"dashicons")]' )->length, 'no Dashicons' );
		$this->assertSame( 0, $xpath->query( '//style' )->length, 'no inline <style> block' );
		foreach ( $xpath->query( '//*[@style]' ) as $node ) {
			$this->assertDoesNotMatchRegularExpression( '/#[0-9a-f]{3,8}\b/i', $node->getAttribute( 'style' ), 'no inline hex on ' . $node->nodeName );
		}
		$this->assertSame( 0, $xpath->query( '//script[contains(text(),"dashicons")]' )->length, 'the loading script no longer swaps icons' );
	}

	public function test_copy_is_in_sentence_case() {
		$xpath    = $this->render_page();
		$expected = array(
			'h1'     => array( 'Post format repair tool' ),
			'h2'     => array( 'Scan results', 'Bulk actions', 'Detected mismatches', 'Template assignments' ),
			'h3'     => array( 'Template scan results', 'Fix template assignments', 'Template issues', 'How format detection works' ),
			'button' => array( 'Apply all suggestions', 'Fix all template assignments' ),
			'th'     => array( 'Total posts scanned:', 'Correctly formatted:', 'Format mismatches:', 'Post title', 'Current format', 'Suggested format', 'First block', 'Correct templates:', 'Incorrect templates:', 'Current template', 'Expected template' ),
		);
		foreach ( $expected as $tag => $labels ) {
			$found = array();
			foreach ( $xpath->query( '//' . $tag ) as $node ) {
				$found[] = $this->text( $node );
			}
			foreach ( $labels as $label ) {
				$this->assertContains( $label, $found, "<{$tag}> {$label}" );
			}
		}
	}
}
