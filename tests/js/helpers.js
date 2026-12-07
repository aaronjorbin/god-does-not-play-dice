import { render } from '@testing-library/react';
import userEvent from '@testing-library/user-event';

/**
 * Data the settings screen starts with, as output by `gdnpd_get_settings_data()`.
 */
export const DEFAULT_DATA = {
	enabled: true,
	coreEnabled: true,
	rules: [],
	labels: { terms: {}, posts: {}, users: {} },
	postTypes: [
		{ slug: 'post', label: 'Posts' },
		{ slug: 'book', label: 'Books' },
	],
	taxonomies: [
		{ slug: 'category', label: 'Categories' },
		{ slug: 'post_tag', label: 'Tags' },
	],
	randomUrl: 'http://example.org/random/',
	permalinksUrl: 'http://example.org/wp-admin/options-permalink.php',
};

/*
 * The script reads its data once, when it loads, and keeps a reference to it. The data
 * of each test is copied into this object.
 */
window.gdnpdData = {};
document.body.innerHTML = '<div id="gdnpd-root"></div>';

require( '../../src/index.js' );

/**
 * What the script rendered when it loaded.
 *
 * @type {{container: HTMLElement, element: Object}}
 */
export const mount = globalThis.gdnpdMount;

/**
 * Renders the settings screen.
 *
 * @param {Object} data Data to start with, merged into the defaults.
 * @return {Object} The render result, and a `user` to interact with the screen.
 */
export function renderSettingsScreen( data = {} ) {
	Object.keys( window.gdnpdData ).forEach( ( key ) => {
		delete window.gdnpdData[ key ];
	} );
	Object.assign(
		window.gdnpdData,
		JSON.parse( JSON.stringify( { ...DEFAULT_DATA, ...data } ) )
	);

	window.scrollTo = jest.fn();

	return {
		...render( mount.element ),
		user: userEvent.setup(),
	};
}

/**
 * Retrieves the cards of the rules on the screen.
 *
 * @return {HTMLElement[]} Cards, in order.
 */
export function getRuleCards() {
	return Array.from( document.querySelectorAll( '.gdnpd-rule__title' ) ).map(
		( title ) => title.closest( '.gdnpd-section' )
	);
}

/**
 * Retrieves the notices on the screen.
 *
 * Notices are also announced to screen readers, so their text is on the page twice.
 *
 * @return {HTMLElement[]} Notices, in order.
 */
export function getNotices() {
	return Array.from( document.querySelectorAll( '.components-notice' ) );
}

/**
 * Retrieves the settings sent by the requests to save them.
 *
 * @param {jest.Mock} apiFetch Mock of `apiFetch()`.
 * @return {Object[]} Settings of each request.
 */
export function getSavedSettings( apiFetch ) {
	return apiFetch.mock.calls
		.map( ( [ options ] ) => options )
		.filter( ( { method } ) => method === 'POST' )
		.map( ( options ) => {
			expect( options.path ).toBe( '/wp/v2/settings' );

			return options.data;
		} );
}

/**
 * Retrieves the paths of the requests that were not to save the settings.
 *
 * @param {jest.Mock} apiFetch Mock of `apiFetch()`.
 * @return {string[]} Decoded paths.
 */
export function getSearchPaths( apiFetch ) {
	return apiFetch.mock.calls
		.map( ( [ options ] ) => options )
		.filter( ( { method } ) => method !== 'POST' )
		.map( ( { path } ) => decodeURIComponent( path ) );
}

/**
 * Creates a promise that is settled by the test.
 *
 * @return {{promise: Promise, resolve: Function, reject: Function}} The promise and its callbacks.
 */
export function createDeferred() {
	const deferred = {};

	deferred.promise = new Promise( ( resolve, reject ) => {
		deferred.resolve = resolve;
		deferred.reject = reject;
	} );

	return deferred;
}
