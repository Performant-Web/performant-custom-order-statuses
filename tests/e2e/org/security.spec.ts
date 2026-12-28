import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { request as playwrightRequest, type APIRequestContext } from '@playwright/test';
import { securityProbe } from '../utils/debug-log';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
const REST: string[] = [];
const AJAX: string[] = [];
const ADMIN_POST: string[] = [ 'admin_post_perfstatus_delete', 'admin_post_perfstatus_keep', 'admin_post_perfstatus_save' ];
const SAVE = '/wp-admin/admin-post.php';
const LABEL = 'Security spec status';

const CONTROL = 'E2E control';

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string; statuses: unknown; keep: string };

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
	} );

	test.afterAll( () => securityProbe( 'off' ) );

	/** The keys on our list screen, read as the administrator. */
	async function statusKeys( admin: APIRequestContext ): Promise< string[] > {
		const html = await ( await admin.get( '/wp-admin/admin.php?page=perfstatus' ) ).text();
		return [ ...html.matchAll( /<td><code>([^<]*)<\/code><\/td>/g ) ].map( ( match ) => match[ 1 ] );
	}

	/** A refused delete: no success redirect, and the status is still listed. */
	async function expectDeleteRefused( who: APIRequestContext, admin: APIRequestContext, key: string, nonce: string | null, label: string ): Promise< void > {
		const form: Record< string, string > = { action: 'perfstatus_delete', key, to: 'wc-completed' };
		if ( nonce !== null ) {
			form._wpnonce = nonce;
		}
		const response = await who.post( SAVE, { form, maxRedirects: 0 } );
		expect( response.headers().location ?? '', `${ label }: no success redirect` ).not.toMatch( /perfstatus_(deleted|moving)/ );
		expect( await statusKeys( admin ), `${ label }: the status is still listed` ).toContain( key );
	}

	/** A refused save: not a success redirect, and the status list is still `before`. */
	async function expectRefused( who: APIRequestContext, admin: APIRequestContext, before: string[], nonce: string | null, label: string ): Promise< void > {
		const form: Record< string, string > = { action: 'perfstatus_save', label, colour: '#112233' };
		if ( nonce !== null ) {
			form._wpnonce = nonce;
		}
		const response = await who.post( SAVE, { form, maxRedirects: 0 } );
		expect( response.headers().location ?? '', `${ label }: no success redirect` ).not.toContain( 'perfstatus_saved' );
		expect( await statusKeys( admin ), `${ label }: the status list is unchanged` ).toEqual( before );
	}

	/** Read the probe as `who`, with their own nonce for `action`. */
	async function readProbe( who: APIRequestContext, action: string ): Promise< Probe > {
		return ( await ( await who.get( `/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=${ action }` ) ).json() ) as Probe;
	}

	/** Write the status option back as the probe read it (see tests/e2e/fixtures/security-probe.php). */
	async function restoreStatuses( admin: APIRequestContext, statuses: unknown ): Promise< void > {
		const nonce = ( await readProbe( admin, 'e2e_restore_statuses' ) ).nonce;
		const response = await admin.post( '/wp-admin/admin-ajax.php?action=e2e_restore_statuses', { form: { statuses: JSON.stringify( statuses ), _ajax_nonce: nonce } } );
		expect( response.ok(), 'the statuses are restored' ).toBe( true );
	}

	/** The administrator's valid save of the control status. Its key is the one new key on the list. */
	async function saveControl( admin: APIRequestContext, nonce: string ): Promise< void > {
		const response = await admin.post( SAVE, { form: { action: 'perfstatus_save', label: CONTROL, colour: '#112233', _wpnonce: nonce }, maxRedirects: 0 } );
		expect( response.headers().location ?? '', 'the administrator\'s valid save succeeds' ).toContain( 'perfstatus_saved' );
	}

	test( 'perfstatus_save refuses anonymous users, subscribers and a missing or wrong nonce', async ( { requestUtils, baseURL } ) => {
		const password = 'Subscriber-pass-1!';
		const user = await requestUtils.createUser( { username: 'perfstatus_sub', email: 'perfstatus_sub@example.com', password, roles: [ 'subscriber' ] } );
		const admin = await playwrightRequest.newContext( { baseURL, storageState: process.env.STORAGE_STATE_PATH } );
		const visitor = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		const subscriber = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		let snapshot: unknown = false;
		let withoutControl: string[] = [];
		try {
			const start = await readProbe( admin, 'perfstatus_save' );
			snapshot = start.statuses;
			withoutControl = await statusKeys( admin );

			await subscriber.post( '/wp-login.php', { form: { log: 'perfstatus_sub', pwd: password }, maxRedirects: 0 } );
			const probe = await readProbe( subscriber, 'perfstatus_save' );
			expect( probe.nonce, 'the subscriber has their own nonce' ).not.toBe( '' );

			// The positive control: a valid save from the administrator adds one key. The list it leaves is the
			// `before` every refusal must leave unchanged, so a refusal that never reached the handler would show.
			await saveControl( admin, start.nonce );
			const before = await statusKeys( admin );
			expect( before, 'the control status is listed' ).toHaveLength( withoutControl.length + 1 );
			expect( before.length, 'the list the refusals compare against is not empty' ).toBeGreaterThan( 0 );

			await expectRefused( visitor, admin, before, null, `${ LABEL } anonymous` );
			await expectRefused( subscriber, admin, before, probe.nonce, `${ LABEL } subscriber` );
			await expectRefused( admin, admin, before, null, `${ LABEL } no nonce` );
			await expectRefused( admin, admin, before, 'wrong-nonce', `${ LABEL } wrong nonce` );
		} finally {
			await restoreStatuses( admin, snapshot );
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ user.id }`, params: { force: true, reassign: 1 } } );
		}
		try {
			expect( await statusKeys( admin ), 'no control status is left' ).toEqual( withoutControl );
			const users = ( await requestUtils.rest( { method: 'GET', path: '/wp/v2/users', params: { search: 'perfstatus_sub' } } ) ) as { username: string }[];
			expect( users.map( ( found ) => found.username ), 'the subscriber is deleted' ).not.toContain( 'perfstatus_sub' );
		} finally {
			await Promise.all( [ admin.dispose(), visitor.dispose(), subscriber.dispose() ] );
		}
	} );

	test( 'perfstatus_delete refuses anonymous users, subscribers and a missing or wrong nonce', async ( { requestUtils, baseURL } ) => {
		const password = 'Subscriber-pass-1!';
		const user = await requestUtils.createUser( { username: 'perfstatus_sub2', email: 'perfstatus_sub2@example.com', password, roles: [ 'subscriber' ] } );
		const admin = await playwrightRequest.newContext( { baseURL, storageState: process.env.STORAGE_STATE_PATH } );
		const visitor = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		const subscriber = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		const key = 'wc-security-delete';
		try {
			const own = async ( who: APIRequestContext, action: string ) =>
				( ( await ( await who.get( `/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=${ action }` ) ).json() ) as Probe ).nonce;
			await admin.post( SAVE, { form: { action: 'perfstatus_save', label: 'Security delete', colour: '#112233', _wpnonce: await own( admin, 'perfstatus_save' ) }, maxRedirects: 0 } );
			expect( await statusKeys( admin ) ).toContain( key );

			await subscriber.post( '/wp-login.php', { form: { log: 'perfstatus_sub2', pwd: password }, maxRedirects: 0 } );
			const theirs = await own( subscriber, 'perfstatus_delete' );
			expect( theirs, 'the subscriber has their own nonce' ).not.toBe( '' );

			await expectDeleteRefused( visitor, admin, key, null, 'anonymous' );
			await expectDeleteRefused( subscriber, admin, key, theirs, 'subscriber' );
			await expectDeleteRefused( admin, admin, key, null, 'no nonce' );
			await expectDeleteRefused( admin, admin, key, 'wrong-nonce', 'wrong nonce' );
		} finally {
			await admin.post( SAVE, { form: { action: 'perfstatus_delete', key, to: 'wc-completed', _wpnonce: await ( async () => ( ( await ( await admin.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=perfstatus_delete' ) ).json() ) as Probe ).nonce )() }, maxRedirects: 0 } );
			await Promise.all( [ admin.dispose(), visitor.dispose(), subscriber.dispose() ] );
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ user.id }`, params: { force: true, reassign: 1 } } );
		}
	} );

	test( 'perfstatus_keep refuses anonymous users, subscribers and a missing or wrong nonce', async ( { requestUtils, baseURL } ) => {
		const password = 'Subscriber-pass-1!';
		const user = await requestUtils.createUser( { username: 'perfstatus_sub3', email: 'perfstatus_sub3@example.com', password, roles: [ 'subscriber' ] } );
		const admin = await playwrightRequest.newContext( { baseURL, storageState: process.env.STORAGE_STATE_PATH } );
		const visitor = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		const subscriber = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		let kept = '';
		try {
			kept = ( await readProbe( admin, 'perfstatus_keep' ) ).keep;
			await subscriber.post( '/wp-login.php', { form: { log: 'perfstatus_sub3', pwd: password }, maxRedirects: 0 } );
			const probe = await readProbe( subscriber, 'perfstatus_keep' );
			expect( probe.nonce, 'the subscriber has their own nonce' ).not.toBe( '' );

			// The positive control: the administrator's valid request turns the option on and then off. Each
			// refusal below sends no `keep` field, which would turn it off, so a refusal that reached the
			// handler would show as a change from on to off.
			const adminNonce = ( await readProbe( admin, 'perfstatus_keep' ) ).nonce;
			const off = await admin.post( SAVE, { form: { action: 'perfstatus_keep', _wpnonce: adminNonce }, maxRedirects: 0 } );
			expect( off.headers().location ?? '', 'the administrator\'s valid request succeeds' ).toContain( 'perfstatus_kept' );
			expect( ( await readProbe( admin, 'perfstatus_keep' ) ).keep, 'the control turns the option off' ).toBe( '' );
			const on = await admin.post( SAVE, { form: { action: 'perfstatus_keep', keep: '1', _wpnonce: adminNonce }, maxRedirects: 0 } );
			expect( on.headers().location ?? '', 'the administrator\'s valid request succeeds' ).toContain( 'perfstatus_kept' );
			expect( ( await readProbe( admin, 'perfstatus_keep' ) ).keep, 'the control turns the option on' ).toBe( '1' );

			const refused = async ( who: APIRequestContext, nonce: string | null, label: string ) => {
				const form: Record< string, string > = { action: 'perfstatus_keep' };
				if ( nonce !== null ) {
					form._wpnonce = nonce;
				}
				const response = await who.post( SAVE, { form, maxRedirects: 0 } );
				expect( response.headers().location ?? '', `${ label }: no success redirect` ).not.toContain( 'perfstatus_kept' );
				expect( ( await readProbe( admin, 'perfstatus_keep' ) ).keep, `${ label }: the option is still on` ).toBe( '1' );
			};
			await refused( visitor, null, 'keep anonymous' );
			await refused( subscriber, probe.nonce, 'keep subscriber' );
			await refused( admin, null, 'keep no nonce' );
			await refused( admin, 'wrong-nonce', 'keep wrong nonce' );
		} finally {
			// Put the option back as it was before the test.
			const nonce = ( await readProbe( admin, 'perfstatus_keep' ) ).nonce;
			const form: Record< string, string > = { action: 'perfstatus_keep', _wpnonce: nonce };
			if ( kept === '1' ) {
				form.keep = '1';
			}
			await admin.post( SAVE, { form, maxRedirects: 0 } );
			await Promise.all( [ admin.dispose(), visitor.dispose(), subscriber.dispose() ] );
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ user.id }`, params: { force: true, reassign: 1 } } );
		}
	} );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );
} );
