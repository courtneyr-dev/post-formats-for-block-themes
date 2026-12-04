<?php
/**
 * The Chat Log stylesheet URL changes whenever its bytes change.
 *
 * #102 and #103 changed blocks/chatlog/build/style-index.css, but the
 * handle the render callback enqueues was versioned with the constant
 * PFBT_CHATLOG_VERSION (1.0.0), so browsers and CDNs kept the old file.
 * #106 bumped the source block.json, which neither that handle nor the
 * registered build/block.json reads.
 *
 * @package PostFormatsBlockThemes
 */

/**
 * Class Test_Chatlog_Asset_Version
 */
class Test_Chatlog_Asset_Version extends WP_UnitTestCase {

	/**
	 * The handles the block registers for its built CSS carry the file's content hash.
	 */
	public function test_style_handles_are_versioned_by_content() {
		foreach ( array( 'chatlog-block-style' => 'style-index.css', 'chatlog-block-editor' => 'index.css' ) as $handle => $file ) {
			$this->assertArrayHasKey( $handle, wp_styles()->registered, "{$handle} isn't registered." );
			$path = PFBT_PLUGIN_DIR . 'blocks/chatlog/build/' . $file;
			$this->assertFileExists( $path );
			$this->assertStringContainsString(
				substr( md5_file( $path ), 0, 8 ),
				(string) wp_styles()->registered[ $handle ]->ver,
				"{$handle} keeps its ?ver when {$file} changes."
			);
		}
	}

	/**
	 * Two rendered Chat Logs enqueue only one handle for the shared stylesheet.
	 */
	public function test_rendered_chat_logs_enqueue_one_frontend_style() {
		$styles = wp_styles();
		$queue  = $styles->queue;

		try {
			wp_dequeue_style( 'chatlog-block-style' );
			wp_dequeue_style( 'chatlog-conversation-style' );
			$attrs = array( 'rawTranscript' => "Alice  10:00 AM\nHello there" );
			foreach ( array( 'bubbles', 'irc' ) as $display ) {
				$attrs['displayStyle'] = $display;
				$html                  = do_blocks( sprintf( '<!-- wp:chatlog/conversation %s /-->', wp_json_encode( $attrs ) ) );
				$this->assertStringContainsString( 'Hello there', $html );
			}

			$chatlog = array_values(
				array_filter(
					$styles->queue,
					static function ( $handle ) use ( $styles ) {
						$src = $styles->registered[ $handle ]->src ?? '';
						return is_string( $src ) && str_ends_with( $src, '/chatlog/build/style-index.css' );
					}
				)
			);
			$this->assertSame( array( 'chatlog-block-style' ), $chatlog );
			$block = WP_Block_Type_Registry::get_instance()->get_registered( 'chatlog/conversation' );
			$this->assertSame( $chatlog, $block->style_handles );
		} finally {
			$styles->queue = $queue;
		}
	}

	/**
	 * The common handle replaces its LTR file for RTL visitors.
	 */
	public function test_frontend_style_keeps_the_built_rtl_variant() {
		$this->assertSame( 'replace', wp_styles()->get_data( 'chatlog-block-style', 'rtl' ) );
		$this->assertFileExists( PFBT_PLUGIN_DIR . 'blocks/chatlog/build/style-index-rtl.css' );
	}

	/**
	 * The registered build/block.json carries the same version as the source block.json.
	 */
	public function test_built_block_json_matches_source_version() {
		$source = json_decode( (string) file_get_contents( PFBT_PLUGIN_DIR . 'blocks/chatlog/block.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$built  = json_decode( (string) file_get_contents( PFBT_PLUGIN_DIR . 'blocks/chatlog/build/block.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		$this->assertSame( $source['version'], $built['version'] );
	}
}
