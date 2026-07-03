<?php
/**
 * Pro Loader — RETIRED.
 *
 * All Pro module files and the ProLoader have moved to the
 * BuddyCommunity Pro add-on plugin (buddycommunity-pro).
 *
 * This file is kept as a no-op stub so that any cached autoloader reference
 * to BuddyCommunity\Pro\ProLoader does not cause a fatal error. The class
 * exists but its init() method does nothing — Pro modules are registered
 * exclusively by BuddyCommunityPro\ProLoader in the Pro plugin.
 *
 * @package BuddyCommunity\Pro
 * @deprecated Use BuddyCommunityPro\ProLoader in the Pro plugin instead.
 */

declare( strict_types=1 );

namespace BuddyCommunity\Pro;

/**
 * Class ProLoader (stub — no-op)
 *
 * @deprecated
 */
class ProLoader {

	/**
	 * No-op. Pro modules are registered by the Pro plugin's own ProLoader.
	 */
	public static function init(): void {
		// Intentionally empty. See BuddyCommunityPro\ProLoader.
	}
}
