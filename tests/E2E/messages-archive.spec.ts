/**
 * E2E test: Archive messages (Inbox / Archived tabs).
 *
 * Needs at least one existing conversation for the test user.
 *
 * @package BandhanCommunity\Tests\E2E
 */

import { test, expect, type Page } from '@playwright/test';

const BASE_URL  = process.env.WP_BASE_URL || 'http://astro.local';
const TEST_USER = process.env.BNDC_TEST_USER || 'testuser';
const TEST_PASS = process.env.BNDC_TEST_PASS || 'testpass';

async function login( page: Page ): Promise<void> {
	await page.goto( `${BASE_URL}/wp-login.php` );
	await page.fill( '#user_login', TEST_USER );
	await page.fill( '#user_pass', TEST_PASS );
	await page.click( '#wp-submit' );
	await page.waitForURL( `${BASE_URL}/wp-admin/**` );
}

test.describe( 'Archive messages', () => {

	test.beforeEach( async ( { page } ) => {
		await login( page );
		await page.goto( `${BASE_URL}/messages/` );
	} );

	test( 'archives a conversation and restores it', async ( { page } ) => {
		const items = page.locator( '.bc-conversation-item' );
		await expect( items.first() ).toBeVisible();
		const total = await items.count();

		await items.first().hover();
		await items.first().locator( '.bc-conv-archive-btn' ).click();
		await expect( items ).toHaveCount( total - 1 );

		await page.getByRole( 'tab', { name: /Archived/ } ).click();
		await expect( items ).toHaveCount( 1 );

		await items.first().hover();
		await items.first().locator( '.bc-conv-archive-btn' ).click();
		await expect( page.getByText( 'No archived conversations' ) ).toBeVisible();

		await page.getByRole( 'tab', { name: /Inbox/ } ).click();
		await expect( items ).toHaveCount( total );
	} );

	test( 'tabs are keyboard accessible', async ( { page } ) => {
		const archived = page.getByRole( 'tab', { name: /Archived/ } );
		await archived.focus();
		await expect( archived ).toBeVisible();
		await page.keyboard.press( 'Enter' );
		await expect( archived ).toHaveAttribute( 'aria-selected', 'true' );
	} );
} );
