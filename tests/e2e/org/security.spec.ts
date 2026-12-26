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
const ADMIN_POST: string[] = [ 'admin_post_perfstatus_delete', 'admin_post_perfstatus_save' ];
const SAVE = '/wp-admin/admin-post.php';
const LABEL = 'Security spec status';

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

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

	/** A refused save: not a success redirect, and the status list is as it was. */
	async function expectRefused( who: APIRequestContext, admin: APIRequestContext, nonce: string | null, label: string ): Promise< void > {
		const before = await statusKeys( admin );
		const form: Record< string, string > = { action: 'perfstatus_save', label, colour: '#112233' };
		if ( nonce !== null ) {
			form._wpnonce = nonce;
		}
		const response = await who.post( SAVE, { form, maxRedirects: 0 } );
		expect( response.headers().location ?? '', `${ label }: no success redirect` ).not.toContain( 'perfstatus_saved' );
		expect( await statusKeys( admin ), `${ label }: the status list is unchanged` ).toEqual( before );
	}

	test( 'perfstatus_save refuses anonymous users, subscribers and a missing or wrong nonce', async ( { requestUtils, baseURL } ) => {
		const password = 'Subscriber-pass-1!';
		const user = await requestUtils.createUser( { username: 'perfstatus_sub', email: 'perfstatus_sub@example.com', password, roles: [ 'subscriber' ] } );
		const admin = await playwrightRequest.newContext( { baseURL, storageState: process.env.STORAGE_STATE_PATH } );
		const visitor = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		const subscriber = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		try {
			await subscriber.post( '/wp-login.php', { form: { log: 'perfstatus_sub', pwd: password }, maxRedirects: 0 } );
			const probe = ( await ( await subscriber.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=perfstatus_save' ) ).json() ) as Probe;
			expect( probe.nonce, 'the subscriber has their own nonce' ).not.toBe( '' );

			await expectRefused( visitor, admin, null, `${ LABEL } anonymous` );
			await expectRefused( subscriber, admin, probe.nonce, `${ LABEL } subscriber` );
			await expectRefused( admin, admin, null, `${ LABEL } no nonce` );
			await expectRefused( admin, admin, 'wrong-nonce', `${ LABEL } wrong nonce` );
		} finally {
			await Promise.all( [ admin.dispose(), visitor.dispose(), subscriber.dispose() ] );
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ user.id }`, params: { force: true, reassign: 1 } } );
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

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );
} );
