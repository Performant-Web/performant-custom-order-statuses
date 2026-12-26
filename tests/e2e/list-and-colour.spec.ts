import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// SPEC §12 F2, F3 list-and-colour: the orders list's main flow. A status with one order in it: the list shows the
// chip in its colour, its filter link lists that order, and the order's status menu keeps it.
// Each run makes its own status, named and keyed uniquely, so no earlier run's orders are counted.
test( 'list chip, filter link and status menu for a custom status', async ( { admin, page, requestUtils } ) => {
	const name = `In production ${ Date.now() }`;
	const row = page.locator( 'tr', { hasText: name } );

	await admin.visitAdminPage( 'admin.php', 'page=perfstatus&action=add' );
	await page.getByLabel( 'Name' ).fill( name );
	await page.locator( 'input[name="colour"]' ).fill( '#3366cc' );
	await page.getByRole( 'button', { name: 'Save status' } ).click();
	await expect( page.getByText( 'Status saved.' ) ).toBeVisible();
	const key = ( await row.locator( 'code' ).innerText() ).trim();
	const slug = key.replace( /^wc-/, '' );

	const order = await requestUtils.rest< { id: number } >( {
		method: 'POST',
		path: '/wc/v3/orders',
		data: { status: slug, billing: { first_name: 'List', last_name: 'Flow' }, line_items: [] },
	} );
	const orderId = order.id;

	try {
		// The chip in the orders list, in the validated colour.
		await page.goto( '/wp-admin/admin.php?page=wc-orders' );
		const chip = page.locator( `.order-status.status-${ slug }:visible` ).first();
		await expect( chip ).toBeVisible();
		await expect( chip ).toHaveCSS( 'background-color', 'rgb(51, 102, 204)' );

		// The filter link counts the one order and lists it.
		const link = page.getByRole( 'link', { name: `${ name } (1)` } ).first();
		await expect( link ).toBeVisible();
		await link.click();
		await expect( page ).toHaveURL( new RegExp( `status=${ key }` ) );
		await expect( page.locator( `#order-${ orderId }, #post-${ orderId }` ).first() ).toBeVisible();
		await expect( page.locator( `.order-status.status-${ slug }:visible` ) ).toHaveCount( 1 );

		// The order's status menu shows it selected, and saving keeps it.
		await page.goto( `/wp-admin/admin.php?page=wc-orders&action=edit&id=${ orderId }` );
		await expect( page.locator( '#order_status' ) ).toHaveValue( key );
		await page.getByRole( 'button', { name: 'Update', exact: true } ).click();
		await expect( page.getByText( 'Order updated.' ) ).toBeVisible();
		await expect( page.locator( '#order_status' ) ).toHaveValue( key );
	} finally {
		await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/orders/${ orderId }`, params: { force: true } } );
		await admin.visitAdminPage( 'admin.php', 'page=perfstatus' );
		await page.locator( 'tr', { hasText: name } ).getByRole( 'link', { name: 'Delete' } ).click();
		await page.getByRole( 'button', { name: 'Delete status', exact: true } ).click();
		await expect( page.locator( 'tr', { hasText: name } ) ).toHaveCount( 0 );
	}
} );
