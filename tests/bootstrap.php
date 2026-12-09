<?php
/**
 * PHPUnit bootstrap for Bandhan Community tests.
 *
 * @package BandhanCommunity\Tests
 */

// Load Composer autoloader.
require_once dirname( __DIR__ ) . '/vendor/autoload.php';

// WordPress test environment.
$wp_tests_dir = getenv( 'WP_TESTS_DIR' ) ?: '/tmp/wordpress-tests-lib';

if ( ! file_exists( $wp_tests_dir . '/includes/functions.php' ) ) {
	echo 'ERROR: WordPress test suite not found at ' . $wp_tests_dir . PHP_EOL;
	echo 'Run: bash tests/bin/install-wp-tests.sh bandhan_community_tests root "" localhost latest' . PHP_EOL;
	exit( 1 );
}

// Define plugin constants early.
define( 'BC_VERSION',    '1.0.0' );
define( 'BC_PLUGIN_FILE', dirname( __DIR__ ) . '/bandhan-community.php' );
define( 'BC_PLUGIN_DIR',  dirname( __DIR__ ) . '/' );
define( 'BC_PLUGIN_URL',  'http://example.com/wp-content/plugins/bandhan-community/' );
define( 'BC_PLUGIN_BASE', 'bandhan-community/bandhan-community.php' );
define( 'BC_DB_VERSION',  '1.0.0' );
define( 'BC_REST_NS',     'bandhan-community/v1' );
define( 'BC_MIN_WP',      '6.3' );
define( 'BC_MIN_PHP',     '8.1' );

require_once $wp_tests_dir . '/includes/functions.php';

tests_add_filter( 'muplugins_loaded', static function (): void {
	require BC_PLUGIN_FILE;
} );

require $wp_tests_dir . '/includes/bootstrap.php';
