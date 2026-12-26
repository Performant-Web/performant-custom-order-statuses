import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// SPEC §12 F1 create-status: the screen's main flow.
test( 'create a status, see it listed, edit it and keep the key', async ( { admin, page } ) => {
	await admin.visitAdminPage( 'admin.php', 'page=perfstatus' );
	await expect( page.getByText( 'No custom statuses yet.' ) ).toBeVisible();

	await page.getByRole( 'link', { name: 'Add status' } ).first().click();
	await page.getByLabel( 'Name' ).fill( 'In production' );
	await page.locator( 'input[name="colour"]' ).fill( '#3366cc' );
	await page.getByRole( 'button', { name: 'Save status' } ).click();

	const row = page.locator( 'tr', { hasText: 'In production' } );
	await expect( page.getByText( 'Status saved.' ) ).toBeVisible();
	await expect( row.locator( 'code' ) ).toHaveText( 'wc-in-production' );

	await row.getByRole( 'link', { name: 'Edit' } ).click();
	await expect( page.locator( 'code', { hasText: 'wc-in-production' } ) ).toBeVisible();
	await expect( page.locator( 'input[name="key"]' ) ).toHaveAttribute( 'type', 'hidden' );
	await page.getByLabel( 'Name' ).fill( 'Being made' );
	await page.getByRole( 'button', { name: 'Save status' } ).click();

	const edited = page.locator( 'tr', { hasText: 'Being made' } );
	await expect( edited.locator( 'code' ) ).toHaveText( 'wc-in-production' );
} );
