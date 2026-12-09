<?php
/**
 * Non-destructive check: does bndc_uninstall_table_list() (the list uninstall.php
 * drops when "Delete ALL data on uninstall" is checked) actually match every
 * bndc_* table that exists in this database?
 *
 * This does NOT delete, drop, or modify anything — it only runs SHOW TABLES
 * and compares names. Safe to run on a live/production site.
 *
 * Run it from the command line:
 *
 *   php wp-content/plugins/bandhan-community/tools/verify-uninstall-tables.php
 *
 * Exit code 0 = list matches the database. Exit code 1 = mismatch found
 * (see output for which tables would be missed, or are listed but unused).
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
$dir     = __DIR__;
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

if ( ! function_exists( 'bndc_uninstall_table_list' ) ) {
	fwrite( STDERR, "bndc_uninstall_table_list() not found — is Bandhan Community active?\n" );
	exit( 1 );
}

global $wpdb;

// Every table in this database that starts with the Bandhan Community prefix.
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
$existing_raw = $wpdb->get_col( "SHOW TABLES LIKE '{$wpdb->prefix}bndc\\_%'" );
$existing     = array_map( static fn( string $t ): string => preg_replace( '/^' . preg_quote( $wpdb->prefix, '/' ) . '/', '', $t ), $existing_raw );
sort( $existing );

$listed = bndc_uninstall_table_list();
sort( $listed );

$missing_from_list  = array_values( array_diff( $existing, $listed ) ); // In DB, NOT in uninstall.php — these would SURVIVE uninstall. Real bug.
$missing_from_db    = array_values( array_diff( $listed, $existing ) ); // In uninstall.php, not in DB — harmless (e.g. a Pro table never created because Pro isn't installed here).

echo "Bandhan Community uninstall table-list check\n";
echo "==========================================\n";
printf( "Tables found in database (prefix %s):  %d\n", $wpdb->prefix . 'bndc_*', count( $existing ) );
printf( "Tables in bndc_uninstall_table_list():    %d\n\n", count( $listed ) );

if ( empty( $missing_from_list ) ) {
	echo "PASS — every bndc_* table in the database is covered by the uninstall table list.\n";
} else {
	echo "FAIL — these tables exist in the database but are NOT in bndc_uninstall_table_list().\n";
	echo "They would silently survive \"Delete ALL data on uninstall\":\n";
	foreach ( $missing_from_list as $t ) {
		echo "  - {$t}\n";
	}
}

if ( $missing_from_db ) {
	echo "\nNote — these are listed for deletion but don't currently exist in this database\n";
	echo "(commonly Pro-only tables when the Pro plugin isn't installed here; DROP TABLE IF EXISTS\n";
	echo "makes this harmless):\n";
	foreach ( $missing_from_db as $t ) {
		echo "  - {$t}\n";
	}
}

echo "\n";
exit( empty( $missing_from_list ) ? 0 : 1 );
