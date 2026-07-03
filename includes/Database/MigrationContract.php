<?php
/**
 * MigrationContract — interface that every migration file must implement.
 *
 * @package BuddyCommunity\Database
 */

declare( strict_types=1 );

namespace BuddyCommunity\Database;

/**
 * Interface MigrationContract
 */
interface MigrationContract {

	/**
	 * Apply the migration (CREATE TABLE, ALTER TABLE, etc.).
	 */
	public function up(): void;

	/**
	 * Reverse the migration (DROP TABLE, etc.).
	 * Used for rollbacks during development.
	 */
	public function down(): void;
}
