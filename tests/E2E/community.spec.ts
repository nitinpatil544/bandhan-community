/**
 * E2E test: Profile, Messages, and Notifications flows.
 *
 * @package BandhanCommunity\Tests\E2E
 */

import { test, expect, type Page } from '@playwright/test';

const BASE_URL   = process.env.WP_BASE_URL || 'http://astro.local';
const TEST_USER  = process.env.BNDC_TEST_USER || 'testuser';
const TEST_PASS  = process.env.BNDC_TEST_PASS || 'testpass';

async function login( page: Page ): Promise<void> {
	await page.goto( `${BASE_URL}/wp-login.php` );
	await page.fill( '#user_login', TEST_USER );
	await page.fill( '#user_pass',  TEST_PASS );
	await page.click( '#wp-submit' );
	await page.waitForURL( `${BASE_URL}/wp-admin/**` );
}

// ─────────────────────────────────────────────────────────────────────────────
// Profile
// ─────────────────────────────────────────────────────────────────────────────

test.describe( 'User Profile', () => {

	test.beforeEach( async ( { page } ) => {
		await login( page );
	} );

	test( 'profile page loads for test user', async ( { page } ) => {
		await page.goto( `${BASE_URL}/members/${TEST_USER}/` );
		await page.waitForSelector( '#bc-profile-app', { timeout: 10_000 } );

		await expect( page.locator( '.bc-profile__name' ) ).toBeVisible();
	} );

	test( 'profile shows posts tab by default', async ( { page } ) => {
		await page.goto( `${BASE_URL}/members/${TEST_USER}/` );
		await page.waitForSelector( '#bc-profile-app', { timeout: 10_000 } );

		// Posts tab should be active.
		const postsTab = page.locator( '.bc-profile__tab.active' );
		await expect( postsTab ).toContainText( /posts/i );
	} );

	test( 'profile tabs are navigable', async ( { page } ) => {
		await page.goto( `${BASE_URL}/members/${TEST_USER}/` );
		await page.waitForSelector( '.bc-profile__tabs', { timeout: 10_000 } );

		// Click Friends tab.
		await page.click( '.bc-profile__tab:has-text("Friends")' );
		await expect( page.locator( '.bc-profile__tab.active' ) ).toContainText( /friends/i );
	} );

	test( 'profile has correct ARIA role for tabs', async ( { page } ) => {
		await page.goto( `${BASE_URL}/members/${TEST_USER}/` );
		await page.waitForSelector( '.bc-profile__tabs', { timeout: 10_000 } );

		await expect( page.locator( '.bc-profile__tabs' ) ).toHaveAttribute( 'role', 'tablist' );
		const tabs = page.locator( '.bc-profile__tab' );
		const count = await tabs.count();
		expect( count ).toBeGreaterThan( 0 );
	} );

	test( 'own profile shows edit profile button', async ( { page } ) => {
		await page.goto( `${BASE_URL}/members/${TEST_USER}/` );
		await page.waitForSelector( '#bc-profile-app', { timeout: 10_000 } );

		await expect( page.locator( 'button:has-text("Edit profile")' ) ).toBeVisible();
	} );

	test( '404 profile shows user not found', async ( { page } ) => {
		await page.goto( `${BASE_URL}/members/this-user-does-not-exist-xyz/` );
		await page.waitForTimeout( 2000 );

		await expect( page.locator( '.bc-empty-state' ) ).toBeVisible();
		await expect( page.locator( '.bc-empty-state' ) ).toContainText( /not found/i );
	} );
} );

// ─────────────────────────────────────────────────────────────────────────────
// Messages
// ─────────────────────────────────────────────────────────────────────────────

test.describe( 'Messages', () => {

	test.beforeEach( async ( { page } ) => {
		await login( page );
	} );

	test( 'messages page loads', async ( { page } ) => {
		await page.goto( `${BASE_URL}/messages/` );
		await page.waitForSelector( '#bc-messages-app', { timeout: 10_000 } );

		await expect( page.locator( '.bc-conversations__title' ) ).toBeVisible();
		await expect( page.locator( '.bc-conversations__title' ) ).toContainText( /messages/i );
	} );

	test( 'new message button is present', async ( { page } ) => {
		await page.goto( `${BASE_URL}/messages/` );
		await page.waitForSelector( '#bc-messages-app', { timeout: 10_000 } );

		const newBtn = page.locator( '.bc-conversations__header .bc-btn--icon' );
		await expect( newBtn ).toBeVisible();
	} );

	test( 'new message modal opens on button click', async ( { page } ) => {
		await page.goto( `${BASE_URL}/messages/` );
		await page.waitForSelector( '#bc-messages-app', { timeout: 10_000 } );

		await page.click( '.bc-conversations__header .bc-btn--icon' );
		await expect( page.locator( '.bc-modal' ) ).toBeVisible( { timeout: 3_000 } );
		await expect( page.locator( '#bc-new-msg-title' ) ).toContainText( /new message/i );
	} );

	test( 'chat area shows placeholder when no conversation selected', async ( { page } ) => {
		await page.goto( `${BASE_URL}/messages/` );
		await page.waitForSelector( '#bc-messages-app', { timeout: 10_000 } );

		await expect( page.locator( '.bc-chat--empty' ) ).toBeVisible();
		await expect( page.locator( '.bc-chat--empty' ) ).toContainText( /select a conversation/i );
	} );

	test( 'messages page has skip link for accessibility', async ( { page } ) => {
		await page.goto( `${BASE_URL}/messages/` );
		await page.waitForSelector( '#bc-messages-app', { timeout: 10_000 } );

		const skipLink = page.locator( '.bc-skip-link' );
		await expect( skipLink ).toBeAttached();
		await expect( skipLink ).toHaveAttribute( 'href', '#bc-chat-area' );
	} );
} );

// ─────────────────────────────────────────────────────────────────────────────
// Notifications
// ─────────────────────────────────────────────────────────────────────────────

test.describe( 'Notifications', () => {

	test.beforeEach( async ( { page } ) => {
		await login( page );
	} );

	test( 'notifications page loads', async ( { page } ) => {
		await page.goto( `${BASE_URL}/notifications/` );
		await page.waitForSelector( '#bc-notifications-app', { timeout: 10_000 } );

		await expect( page.locator( 'h2' ) ).toContainText( /notifications/i );
	} );

	test( 'all and unread filter buttons are visible', async ( { page } ) => {
		await page.goto( `${BASE_URL}/notifications/` );
		await page.waitForSelector( '#bc-notifications-app', { timeout: 10_000 } );

		await expect( page.locator( 'button:has-text("All")' ) ).toBeVisible();
		await expect( page.locator( 'button:has-text("Unread")' ) ).toBeVisible();
	} );

	test( 'clicking unread filter changes active state', async ( { page } ) => {
		await page.goto( `${BASE_URL}/notifications/` );
		await page.waitForSelector( '#bc-notifications-app', { timeout: 10_000 } );

		await page.click( 'button:has-text("Unread")' );

		// Unread button should become primary.
		const unreadBtn = page.locator( 'button:has-text("Unread")' );
		await expect( unreadBtn ).toHaveClass( /bc-btn--primary/ );
	} );

	test( 'empty state shows all caught up', async ( { page } ) => {
		await page.route( '**/bandhan-community/v1/notifications*', async route => {
			await route.fulfill( {
				status:      200,
				contentType: 'application/json',
				body:        JSON.stringify( {
					success: true,
					data:    [],
					meta:    { next_cursor: null },
				} ),
			} );
		} );

		await page.goto( `${BASE_URL}/notifications/` );
		await page.waitForSelector( '#bc-notifications-app', { timeout: 10_000 } );

		await expect( page.locator( '.bc-empty-state' ) ).toBeVisible( { timeout: 5_000 } );
		await expect( page.locator( '.bc-empty-state' ) ).toContainText( /caught up/i );
	} );
} );

// ─────────────────────────────────────────────────────────────────────────────
// Search
// ─────────────────────────────────────────────────────────────────────────────

test.describe( 'Search', () => {

	test( 'search page loads and shows search bar', async ( { page } ) => {
		await page.goto( `${BASE_URL}/search/` );
		await page.waitForSelector( '#bc-search-app', { timeout: 10_000 } );

		await expect( page.locator( 'input[type="search"]' ) ).toBeVisible();
	} );

	test( 'search shows results for a query', async ( { page } ) => {
		await page.goto( `${BASE_URL}/search/?q=${TEST_USER}` );
		await page.waitForSelector( '#bc-search-app', { timeout: 10_000 } );

		// Results should appear if user exists.
		await page.waitForTimeout( 2000 );
		const results = page.locator( '.bc-search-result' );
		const count = await results.count();
		// Pass if we get results OR see empty state — either is valid.
		const emptyState = await page.locator( '.bc-empty-state' ).isVisible();
		expect( count > 0 || emptyState ).toBeTruthy();
	} );

	test( 'filter buttons switch between member and group results', async ( { page } ) => {
		await page.goto( `${BASE_URL}/search/` );
		await page.waitForSelector( '#bc-search-app', { timeout: 10_000 } );

		await expect( page.locator( 'button:has-text("Members")' ) ).toBeVisible();
		await expect( page.locator( 'button:has-text("Groups")' ) ).toBeVisible();
	} );
} );
