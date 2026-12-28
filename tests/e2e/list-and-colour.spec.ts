import { test, expect, type Admin, type RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';

// SPEC §12 F2, F3 list-and-colour: the orders list's main flow. A status with one order in it: the list shows the
// chip in its colour, its filter link lists that order, and the order's status menu keeps it.
// The name is fixed per worker and repeat, not taken from the clock, so a rerun is the same run. A leftover from a
// crashed earlier run with the same name is removed first, so the fixed name cannot collide with itself.
// A decoy status whose name extends this one is present during the run, so every row lookup must match the name
// exactly; a substring match would find two rows here.
/** This worker's and repeat's status name. test.info() is only callable inside a running test. */
function statusName(): string {
	const info = test.info();
	return `In production ${ info.parallelIndex }-${ info.repeatEachIndex }`;
}

/** The status-list row whose name cell is exactly `name`, not a row whose name merely contains it. */
function statusRow( page: Page, name: string ) {
	return page.locator( 'tr' ).filter( { has: page.getByText( name, { exact: true } ) } );
}

/** Create a status through the screen. */
async function createStatus( page: Page, admin: Admin, name: string ): Promise< void > {
	await admin.visitAdminPage( 'admin.php', 'page=perfstatus&action=add' );
	await page.getByLabel( 'Name' ).fill( name );
	await page.locator( 'input[name="colour"]' ).fill( '#3366cc' );
	await page.getByRole( 'button', { name: 'Save status' } ).click();
	await expect( page.getByText( 'Status saved.' ) ).toBeVisible();
}

/** Remove a status with exactly this name and the orders that use it, if an earlier run left one behind. */
async function removeLeftover( name: string, page: Page, admin: Admin, requestUtils: RequestUtils ): Promise< void > {
	await admin.visitAdminPage( 'admin.php', 'page=perfstatus' );
	const row = statusRow( page, name );
	if ( ( await row.count() ) === 0 ) {
		return;
	}
	const leftoverSlug = ( await row.locator( 'code' ).innerText() ).trim().replace( /^wc-/, '' );
	const orders = await requestUtils.rest< { id: number }[] >( {
		method: 'GET',
		path: '/wc/v3/orders',
		params: { status: leftoverSlug, per_page: 100 },
	} );
	for ( const leftover of orders ) {
		await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/orders/${ leftover.id }`, params: { force: true } } );
	}
	await admin.visitAdminPage( 'admin.php', 'page=perfstatus' );
	await statusRow( page, name ).getByRole( 'link', { name: 'Delete' } ).click();
	await page.getByRole( 'button', { name: 'Delete status', exact: true } ).click();
	await expect( statusRow( page, name ) ).toHaveCount( 0 );
}

test( 'list chip, filter link and status menu for a custom status', async ( { admin, page, requestUtils } ) => {
	const name = statusName();
	const decoy = `${ name }0`;
	await removeLeftover( decoy, page, admin, requestUtils );
	await createStatus( page, admin, decoy );

	try {
		await removeLeftover( name, page, admin, requestUtils );
		await createStatus( page, admin, name );
		const row = statusRow( page, name );
		await expect( row ).toHaveCount( 1 );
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
		}
	} finally {
		await removeLeftover( name, page, admin, requestUtils );
		await removeLeftover( decoy, page, admin, requestUtils );
	}
} );
