/**
 * E2E test: Community feed — create post, react, comment.
 *
 * Run with: npx playwright test tests/E2E/feed.spec.ts
 * Requires: WP_BASE_URL env var pointing to a running WordPress install.
 *
 * @package BandhanCommunity\Tests\E2E
 */

import { test, expect, type Page } from '@playwright/test';

const BASE_URL = process.env.WP_BASE_URL || 'http://astro.local';
const LOGIN_URL = `${BASE_URL}/wp-login.php`;

// Test credentials — set in .env or Playwright config.
const TEST_USER = process.env.BNDC_TEST_USER || 'testuser';
const TEST_PASS = process.env.BNDC_TEST_PASS || 'testpass';
const FEED_URL  = `${BASE_URL}/community/`;

// ─────────────────────────────────────────────────────────────────────────────
// Helpers
// ─────────────────────────────────────────────────────────────────────────────

async function login( page: Page ): Promise<void> {
	await page.goto( LOGIN_URL );
	await page.fill( '#user_login', TEST_USER );
	await page.fill( '#user_pass',  TEST_PASS );
	await page.click( '#wp-submit' );
	await page.waitForURL( `${BASE_URL}/wp-admin/**` );
}

async function goToFeed( page: Page ): Promise<void> {
	await page.goto( FEED_URL );
	await page.waitForSelector( '#bc-feed-app', { timeout: 10_000 } );
}

// ─────────────────────────────────────────────────────────────────────────────
// Tests
// ─────────────────────────────────────────────────────────────────────────────

test.describe( 'Community Feed', () => {

	test.beforeEach( async ( { page } ) => {
		await login( page );
	} );

	// ── Feed loads ───────────────────────────────────────────────────────────

	test( 'feed page loads and shows composer', async ( { page } ) => {
		await goToFeed( page );

		await expect( page.locator( '.bc-composer' ) ).toBeVisible();
		await expect(
			page.locator( '.bc-composer__input' )
		).toHaveAttribute( 'placeholder', /what.s on your mind/i );
	} );

	test( 'feed page has correct page title area', async ( { page } ) => {
		await goToFeed( page );
		await expect( page ).toHaveTitle( /.+/ ); // At least some title.
	} );

	// ── Create post ──────────────────────────────────────────────────────────

	test( 'user can create a text post', async ( { page } ) => {
		await goToFeed( page );

		const postContent = `E2E test post — ${Date.now()}`;

		// Click to expand composer.
		await page.click( '.bc-composer__input' );
		await page.fill( '.bc-composer__input', postContent );

		// Submit.
		await page.click( '.bc-composer .bc-btn--primary' );

		// Post should appear in the feed.
		await expect(
			page.locator( '.bc-activity-item__content' ).first()
		).toContainText( postContent, { timeout: 8_000 } );
	} );

	test( 'post button is disabled when composer is empty', async ( { page } ) => {
		await goToFeed( page );

		await page.click( '.bc-composer__input' );
		const submitBtn = page.locator( '.bc-composer .bc-btn--primary' );

		await expect( submitBtn ).toBeDisabled();
	} );

	test( 'privacy selector defaults to public', async ( { page } ) => {
		await goToFeed( page );
		await page.click( '.bc-composer__input' );

		const select = page.locator( '.bc-composer select' );
		await expect( select ).toHaveValue( 'public' );
	} );

	test( 'character counter shows content length', async ( { page } ) => {
		await goToFeed( page );
		await page.click( '.bc-composer__input' );
		await page.fill( '.bc-composer__input', 'Hello' );

		const counter = page.locator( '.bc-char-count' );
		await expect( counter ).toContainText( '5' );
	} );

	// ── Feed display ─────────────────────────────────────────────────────────

	test( 'feed shows skeleton loaders while loading', async ( { page } ) => {
		// Intercept the feed API to simulate slow response.
		await page.route( '**/bandhan-community/v1/feed*', async route => {
			await page.waitForTimeout( 1000 );
			await route.continue();
		} );

		await page.goto( FEED_URL );

		// Skeletons should appear briefly.
		await expect( page.locator( '.bc-skeleton-card' ).first() ).toBeVisible();
	} );

	test( 'empty state shows when no posts exist', async ( { page } ) => {
		// Mock an empty feed response.
		await page.route( '**/bandhan-community/v1/feed*', async route => {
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

		await goToFeed( page );

		await expect( page.locator( '.bc-empty-state' ) ).toBeVisible( { timeout: 8_000 } );
		await expect( page.locator( '.bc-empty-state' ) ).toContainText( /nothing here/i );
	} );

	// ── Reactions ────────────────────────────────────────────────────────────

	test( 'user can like a post', async ( { page } ) => {
		await goToFeed( page );

		// Wait for at least one activity item.
		await page.waitForSelector( '.bc-activity-item', { timeout: 8_000 } );

		const likeBtn = page.locator( '.bc-activity-item__actions .bc-btn--ghost' ).first();
		const initialClass = await likeBtn.getAttribute( 'class' );

		await likeBtn.click();

		// Button should now show reacted state.
		await expect( likeBtn ).toHaveClass( /bc-btn--reacted/, { timeout: 5_000 } );
	} );

	// ── Accessibility ─────────────────────────────────────────────────────────

	test( 'feed has correct ARIA landmarks', async ( { page } ) => {
		await goToFeed( page );

		// Main feed should have role="feed".
		await expect( page.locator( '[role="feed"]' ) ).toBeVisible();
	} );

	test( 'composer has accessible placeholder text', async ( { page } ) => {
		await goToFeed( page );

		const input = page.locator( '.bc-composer__input' );
		await expect( input ).toBeVisible();
		const placeholder = await input.getAttribute( 'placeholder' );
		expect( placeholder ).toBeTruthy();
	} );

	test( 'like button has accessible aria-pressed attribute', async ( { page } ) => {
		await goToFeed( page );
		await page.waitForSelector( '.bc-activity-item', { timeout: 8_000 } );

		const likeBtn = page.locator( '.bc-activity-item__actions button' ).first();
		const ariaPressed = await likeBtn.getAttribute( 'aria-pressed' );
		expect( [ 'true', 'false' ] ).toContain( ariaPressed );
	} );
} );

// ─────────────────────────────────────────────────────────────────────────────
// Guest / unauthenticated tests
// ─────────────────────────────────────────────────────────────────────────────

test.describe( 'Community Feed — Guest', () => {

	test( 'guest sees login prompt instead of composer', async ( { page } ) => {
		await page.goto( FEED_URL );
		await page.waitForSelector( '#bc-feed-app, .bc-login-prompt', { timeout: 10_000 } );

		await expect( page.locator( '.bc-login-prompt' ) ).toBeVisible();
		await expect( page.locator( '.bc-login-prompt a' ) ).toContainText( /log in/i );
	} );

	test( 'guest cannot see composer', async ( { page } ) => {
		await page.goto( FEED_URL );
		await page.waitForTimeout( 2000 );

		await expect( page.locator( '.bc-composer' ) ).not.toBeVisible();
	} );
} );
