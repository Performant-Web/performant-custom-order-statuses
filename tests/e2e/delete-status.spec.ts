import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// SPEC §12 F8 delete-status: the screen's main flow, with the queue run from Scheduled Actions (no CLI).
test( 'delete a status, move its order to Completed, and the status is gone', async ( { admin, page, requestUtils } ) => {
	const name = `Doomed ${ test.info().testId }`;
	const row = page.locator( 'tr', { hasText: name } );

	await admin.visitAdminPage( 'admin.php', 'page=perfstatus&action=add' );
	await page.getByLabel( 'Name' ).fill( name );
	await page.getByRole( 'button', { name: 'Save status' } ).click();
	await expect( row ).toBeVisible();
	const key = ( await row.locator( 'code' ).innerText() ).replace( /^wc-/, '' );

	const order = await requestUtils.rest< { id: number } >( { method: 'POST', path: '/wc/v3/orders', data: { status: key } } );

	await row.getByRole( 'link', { name: 'Delete' } ).click();
	await expect( page.getByText( `1 order has the status ${ name }` ) ).toBeVisible();
	await page.getByLabel( 'Move them to' ).selectOption( { label: 'Completed' } );
	await page.getByRole( 'button', { name: 'Move orders and delete' } ).click();
	await expect( page.getByText( 'Moving 1 order to Completed. The status is deleted once every order is moved.' ) ).toBeVisible();
	await expect( row ).toContainText( 'Moving orders to Completed' );

	// Run the queue as the owner would: Scheduled Actions, the pending move, "Run".
	await admin.visitAdminPage( 'admin.php', 'page=wc-status&tab=action-scheduler&status=pending&s=perfstatus_move_batch' );
	const run = page.getByRole( 'link', { name: 'Run' } ).first();
	await page.goto( ( await run.getAttribute( 'href' ) ) ?? '' );

	await expect.poll( async () => ( await requestUtils.rest< { status: string } >( { path: `/wc/v3/orders/${ order.id }` } ) ).status ).toBe( 'completed' );
	await admin.visitAdminPage( 'admin.php', 'page=perfstatus' );
	await expect( row ).toHaveCount( 0 );
} );
