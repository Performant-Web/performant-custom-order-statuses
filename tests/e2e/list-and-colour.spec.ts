import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// SPEC §12 F2, F3 list-and-colour: the orders list's main flow. A status In production with one order in it:
// the list shows the chip in its colour, its filter link lists that order, and the order's status menu keeps it.
test( 'list chip, filter link and status menu for a custom status', async ( { admin, page, requestUtils } ) => {
	await admin.visitAdminPage( 'admin.php', 'page=perfstatus' );
	if ( await page.getByText( 'In production', { exact: true } ).first().isVisible() ) {
		// Already stored by an earlier spec in this run; keep it.
	} else {
		await page.getByRole( 'link', { name: 'Add status' } ).first().click();
		await page.getByLabel( 'Name' ).fill( 'In production' );
		await page.locator( 'input[name="colour"]' ).fill( '#3366cc' );
		await page.getByRole( 'button', { name: 'Save status' } ).click();
		await expect( page.getByText( 'Status saved.' ) ).toBeVisible();
	}

	const order = await requestUtils.rest( {
		method: 'POST',
		path: '/wc/v3/orders',
		data: { status: 'in-production', billing: { first_name: 'List', last_name: 'Flow' }, line_items: [] },
	} );
	const orderId: number = order.id;

	// The chip in the orders list, in the validated colour.
	await page.goto( '/wp-admin/admin.php?page=wc-orders' );
	const chip = page.locator( '.order-status.status-in-production:visible' ).first();
	await expect( chip ).toBeVisible();
	await expect( chip ).toHaveCSS( 'background-color', 'rgb(51, 102, 204)' );

	// The filter link lists the orders in that status, ours among them. Earlier runs leave orders behind, so the
	// count is read from the link rather than assumed to be 1.
	const link = page.getByRole( 'link', { name: /^In production \(\d+\)$/ } ).first();
	await expect( link ).toBeVisible();
	const count = Number( ( await link.textContent() )?.match( /\((\d+)\)/ )?.[ 1 ] );
	await link.click();
	await expect( page ).toHaveURL( /status=wc-in-production/ );
	await expect( page.getByRole( 'link', { name: `#${ orderId }` } ).first() ).toBeVisible();
	await expect( page.locator( '.order-status.status-in-production:visible' ) ).toHaveCount( count );

	// The order's status menu shows it selected, and saving keeps it.
	await page.goto( `/wp-admin/admin.php?page=wc-orders&action=edit&id=${ orderId }` );
	await expect( page.locator( '#order_status' ) ).toHaveValue( 'wc-in-production' );
	await page.getByRole( 'button', { name: 'Update', exact: true } ).click();
	await page.waitForLoadState( 'load' );
	await expect( page.locator( '#order_status' ) ).toHaveValue( 'wc-in-production' );
} );
