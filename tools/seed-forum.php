<?php
/**
 * Standalone forum sample-data seeder.
 *
 * For dev/test sites WITHOUT WP-CLI. Run it from the command line:
 *
 *   php wp-content/plugins/bandhan-community/tools/seed-forum.php
 *   php wp-content/plugins/bandhan-community/tools/seed-forum.php --force
 *   php wp-content/plugins/bandhan-community/tools/seed-forum.php --reset
 *
 * With WP-CLI installed, prefer:  wp bandhan-community seed-forum
 *
 * @package Bandhan Community
 */

declare( strict_types=1 );

// Only allow execution from the command line.
if ( 'cli' !== PHP_SAPI ) {
	http_response_code( 403 );
	exit( "This script can only be run from the command line.\n" );
}

// Locate and load WordPress by walking up until wp-load.php is found.
$dir = __DIR__;
$wp_load = '';
for ( $i = 0; $i < 8; $i++ ) {
	$candidate = $dir . '/wp-load.php';
	if ( file_exists( $candidate ) ) {
		$wp_load = $candidate;
		break;
	}
	$dir = dirname( $dir );
}

if ( '' === $wp_load ) {
	fwrite( STDERR, "Could not locate wp-load.php. Run this script from inside the WordPress install.\n" );
	exit( 1 );
}

require $wp_load;

if ( ! class_exists( \BandhanCommunity\Modules\Forum\ForumSeeder::class ) ) {
	fwrite( STDERR, "Bandhan Community ForumSeeder not found — is the plugin active?\n" );
	exit( 1 );
}

$args  = $argv ?? [];
$reset = in_array( '--reset', $args, true );
$force = in_array( '--force', $args, true );

$seeder = new \BandhanCommunity\Modules\Forum\ForumSeeder();

if ( $reset ) {
	$seeder->reset();
	echo "Forum sample data cleared.\n";
	exit( 0 );
}

$result = $seeder->run( $force );

if ( ! empty( $result['skipped'] ) ) {
	echo "Sample data already present — nothing to do. Use --force to seed again, or --reset to clear.\n";
	exit( 0 );
}

printf(
	"Seeded %d forums, %d topics, %d replies.\n",
	$result['forums'],
	$result['topics'],
	$result['replies']
);
