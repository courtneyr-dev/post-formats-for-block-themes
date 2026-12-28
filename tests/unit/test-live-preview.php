<?php
/**
 * Check the PHP runtime used by the WordPress.org preview.
 *
 * @package PostFormatsBlockThemes
 */

class Test_Live_Preview extends PHPUnit\Framework\TestCase {

	public function test_preview_meets_the_plugin_php_requirement() {
		$root      = dirname( __DIR__, 2 );
		$headers   = get_file_data( $root . '/post-formats-for-block-themes.php', array( 'php' => 'Requires PHP' ) );
		$blueprint = wp_json_file_decode( $root . '/.wordpress-org/blueprints/blueprint.json' );
		$preview   = $blueprint->preferredVersions->php ?? '';

		$this->assertMatchesRegularExpression( '/^\d+\.\d+(?:\.\d+)?$/D', $headers['php'], 'Missing or invalid Requires PHP header.' );
		$this->assertIsString( $preview );
		$this->assertMatchesRegularExpression( '/^\d+\.\d+$/D', $preview, 'Live Preview needs a PHP major.minor version.' );
		$this->assertTrue(
			version_compare( $preview . '.0', $headers['php'], '>=' ),
			sprintf( 'Live Preview requests PHP %s but Post Formats requires PHP %s.', $preview, $headers['php'] )
		);
	}
}
