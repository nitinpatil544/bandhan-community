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
define( 'BNDC_VERSION',    '1.0.0' );
define( 'BNDC_PLUGIN_FILE', dirname( __DIR__ ) . '/bandhan-community.php' );
define( 'BNDC_PLUGIN_DIR',  dirname( __DIR__ ) . '/' );
define( 'BNDC_PLUGIN_URL',  'http://example.com/wp-content/plugins/bandhan-community/' );
define( 'BNDC_PLUGIN_BASE', 'bandhan-community/bandhan-community.php' );
define( 'BNDC_DB_VERSION',  '1.0.0' );
define( 'BNDC_REST_NS',     'bandhan-community/v1' );
define( 'BNDC_MIN_WP',      '6.3' );
define( 'BNDC_MIN_PHP',     '8.1' );

require_once $wp_tests_dir . '/includes/functions.php';

tests_add_filter( 'muplugins_loaded', static function (): void {
	require BNDC_PLUGIN_FILE;
} );

require $wp_tests_dir . '/includes/bootstrap.php';
