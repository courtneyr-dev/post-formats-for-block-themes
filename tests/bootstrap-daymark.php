<?php
/**
 * PHPUnit bootstrap for the Daymark interoperability suite.
 *
 * Loads Daymark, Post Formats and Post Kinds in WordPress's alphabetical
 * plugin order, from checkouts named by DAYMARK_PLUGIN_DIR and
 * PKIW_PLUGIN_DIR.
 *
 * @package PostFormatsBlockThemes
 */

$pfbt_daymark_plugins = array(
	'DAYMARK_PLUGIN_DIR' => 'daymark.php',
	'PKIW_PLUGIN_DIR'    => 'post-kinds-for-indieweb-in-block-themes.php',
);

$GLOBALS['pfbt_daymark_plugin_files'] = array();

foreach ( $pfbt_daymark_plugins as $pfbt_daymark_env => $pfbt_daymark_main ) {
	$pfbt_daymark_dir  = getenv( $pfbt_daymark_env );
	$pfbt_daymark_file = $pfbt_daymark_dir ? rtrim( $pfbt_daymark_dir, '/\\' ) . '/' . $pfbt_daymark_main : '';

	if ( ! $pfbt_daymark_dir || ! file_exists( $pfbt_daymark_file ) ) {
		echo "$pfbt_daymark_env must point to a checkout containing $pfbt_daymark_main\n";
		exit( 1 );
	}

	$GLOBALS['pfbt_daymark_plugin_files'][ $pfbt_daymark_env ] = $pfbt_daymark_file;
}

// Composer autoloader must be loaded before WordPress test suite.
require_once dirname( __DIR__ ) . '/vendor/autoload.php';

$_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $_tests_dir ) {
	$_tests_dir = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

if ( ! file_exists( $_tests_dir . '/includes/functions.php' ) ) {
	echo "Could not find $_tests_dir/includes/functions.php\n";
	echo "Please run: bash bin/install-wp-tests.sh <db-name> <db-user> <db-pass> [db-host] [wp-version]\n";
	exit( 1 );
}

// Give access to tests_add_filter() function.
require_once $_tests_dir . '/includes/functions.php';

/**
 * Load Daymark, then PFBT, then PKIW, matching WordPress's plugin order.
 */
function pfbt_daymark_load_plugins() {
	require $GLOBALS['pfbt_daymark_plugin_files']['DAYMARK_PLUGIN_DIR'];
	require dirname( __DIR__ ) . '/post-formats-for-block-themes.php';
	require $GLOBALS['pfbt_daymark_plugin_files']['PKIW_PLUGIN_DIR'];
}

tests_add_filter( 'muplugins_loaded', 'pfbt_daymark_load_plugins' );

// Start up the WordPress testing environment.
require $_tests_dir . '/includes/bootstrap.php';
