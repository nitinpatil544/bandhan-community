/**
 * Playwright configuration for Bandhan Community E2E tests.
 *
 * Usage:
 *   WP_BASE_URL=http://astro.local npx playwright test
 *   WP_BASE_URL=http://astro.local npx playwright test --headed
 */

import { defineConfig, devices } from '@playwright/test';

const BASE_URL = process.env.WP_BASE_URL || 'http://astro.local';

export default defineConfig( {
	testDir:   './tests/E2E',
	fullyParallel: false,        // WP database state — run sequentially
	forbidOnly: !! process.env.CI,
	retries:    process.env.CI ? 2 : 0,
	workers:    1,               // Single worker — WP can have race conditions
	reporter:   [
		[ 'html', { outputFolder: 'tests/reports/playwright', open: 'never' } ],
		[ 'list' ],
	],

	use: {
		baseURL:        BASE_URL,
		trace:          'on-first-retry',
		screenshot:     'only-on-failure',
		video:          'retain-on-failure',
		actionTimeout:  15_000,
		navigationTimeout: 30_000,

		// Store auth state so login is done once per worker.
		storageState: process.env.BNDC_AUTH_STATE || undefined,
	},

	projects: [
		// Desktop browsers.
		{
			name:  'chromium',
			use:   { ...devices['Desktop Chrome'] },
		},
		{
			name:  'firefox',
			use:   { ...devices['Desktop Firefox'] },
		},
		{
			name:  'webkit',
			use:   { ...devices['Desktop Safari'] },
		},

		// Mobile viewports.
		{
			name:  'mobile-chrome',
			use:   { ...devices['Pixel 5'] },
		},
		{
			name:  'mobile-safari',
			use:   { ...devices['iPhone 13'] },
		},
	],

	// Output directory for test artifacts.
	outputDir: 'tests/reports/artifacts',
} );
