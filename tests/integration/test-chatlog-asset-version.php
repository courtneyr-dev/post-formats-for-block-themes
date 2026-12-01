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
	 * The registered build/block.json carries the same version as the source block.json.
	 */
	public function test_built_block_json_matches_source_version() {
		$source = json_decode( (string) file_get_contents( PFBT_PLUGIN_DIR . 'blocks/chatlog/block.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$built  = json_decode( (string) file_get_contents( PFBT_PLUGIN_DIR . 'blocks/chatlog/build/block.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		$this->assertSame( $source['version'], $built['version'] );
	}
}
