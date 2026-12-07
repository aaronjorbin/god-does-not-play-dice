/**
 * Tests the timing of searches for terms, posts and authors.
 *
 * The search field is replaced by a minimal one, so the tests decide exactly when text
 * is typed, time passes and responses arrive.
 */
import { act, fireEvent, screen, within } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';

import {
	createDeferred,
	getRuleCards,
	getSearchPaths,
	renderSettingsScreen,
} from './helpers';

jest.mock( '@wordpress/components', () => {
	const { createElement } = require( '@wordpress/element' );

	return {
		...jest.requireActual( '@wordpress/components' ),
		ComboboxControl: ( { label, options, onChange, onFilterValueChange } ) =>
			createElement(
				'div',
				null,
				createElement( 'input', {
					'aria-label': label,
					onChange: ( event ) => onFilterValueChange( event.target.value ),
				} ),
				options.map( ( option ) =>
					createElement(
						'button',
						{
							key: option.value,
							'data-value': option.value,
							onClick: () => onChange( option.value ),
						},
						`Select ${ option.label }`
					)
				),
				createElement(
					'button',
					{ onClick: () => onChange( '999' ) },
					'Select something that was not offered'
				),
				createElement(
					'button',
					{ onClick: () => onChange( null ) },
					'Clear the selection'
				)
			),
	};
} );

const POST_RULE = { id: 'post', type: 'post', mode: 'exclude', posts: [] };

const RESULTS = [
	{ id: 10, title: 'Hello world!' },
	{ id: 11, title: 'Hello again' },
];

const type = ( text ) =>
	fireEvent.change( screen.getByRole( 'textbox', { name: 'These posts' } ), {
		target: { value: text },
	} );

const wait = ( milliseconds ) =>
	act( () => {
		jest.advanceTimersByTime( milliseconds );
	} );

// Lets the promise callbacks of settled requests run.
const settle = () => act( async () => {} );

const offered = () =>
	screen
		.queryAllByRole( 'button', { name: /^Select / } )
		.filter( ( button ) => button.dataset.value )
		.map( ( button ) => button.textContent.replace( 'Select ', '' ) );

const picked = () =>
	screen.queryAllByRole( 'listitem' ).map( ( item ) => item.textContent );

beforeEach( () => {
	jest.useFakeTimers();
	apiFetch.mockReset();
	apiFetch.mockResolvedValue( RESULTS );
} );

afterEach( () => {
	jest.useRealTimers();
} );

it( 'searches once typing has stopped for a quarter of a second', async () => {
	renderSettingsScreen( { rules: [ POST_RULE ] } );

	type( 'h' );
	wait( 249 );
	type( 'he' );
	wait( 249 );
	type( 'hel' );
	wait( 249 );

	expect( apiFetch ).not.toHaveBeenCalled();

	wait( 1 );

	expect( getSearchPaths( apiFetch ) ).toEqual( [
		'/wp/v2/search?search=hel&type=post&per_page=20&_fields=id,title',
	] );
	expect( offered() ).toEqual( [] );

	await settle();

	expect( offered() ).toEqual( [ 'Hello world!', 'Hello again' ] );

	wait( 10000 );

	expect( apiFetch ).toHaveBeenCalledTimes( 1 );
} );

it.each( [ '', '   ', '\t\n' ] )(
	'does not search for blank text: "%s"',
	async ( blank ) => {
		renderSettingsScreen( { rules: [ POST_RULE ] } );

		type( 'hello' );
		type( blank );
		wait( 10000 );
		await settle();

		expect( apiFetch ).not.toHaveBeenCalled();
		expect( offered() ).toEqual( [] );
	}
);

it( 'stops offering results once the text is cleared', async () => {
	renderSettingsScreen( { rules: [ POST_RULE ] } );

	type( 'hello' );
	wait( 250 );
	await settle();

	expect( offered() ).toHaveLength( 2 );

	type( '' );

	expect( offered() ).toEqual( [] );
} );

it( 'ignores the response to a search once the text is cleared', async () => {
	const request = createDeferred();

	apiFetch.mockReturnValue( request.promise );
	renderSettingsScreen( { rules: [ POST_RULE ] } );

	type( 'hello' );
	wait( 250 );
	type( '' );

	request.resolve( RESULTS );
	await settle();

	expect( offered() ).toEqual( [] );
} );

it( 'ignores the response to a search that has been replaced by another', async () => {
	const first = createDeferred();
	const second = createDeferred();

	apiFetch
		.mockReturnValueOnce( first.promise )
		.mockReturnValueOnce( second.promise );
	renderSettingsScreen( { rules: [ POST_RULE ] } );

	type( 'hello' );
	wait( 250 );
	type( 'hello again' );
	wait( 250 );

	expect( apiFetch ).toHaveBeenCalledTimes( 2 );

	// The responses arrive out of order.
	second.resolve( [ RESULTS[ 1 ] ] );
	await settle();
	first.resolve( RESULTS );
	await settle();

	expect( offered() ).toEqual( [ 'Hello again' ] );
} );

it( 'ignores the response to a search while more text is being typed', async () => {
	const request = createDeferred();

	apiFetch.mockReturnValueOnce( request.promise );
	renderSettingsScreen( { rules: [ POST_RULE ] } );

	type( 'hello' );
	wait( 250 );
	type( 'hello w' );

	request.resolve( RESULTS );
	await settle();

	expect( offered() ).toEqual( [] );

	wait( 250 );
	await settle();

	expect( offered() ).toEqual( [ 'Hello world!', 'Hello again' ] );
} );

it( 'keeps the previous results when a search fails', async () => {
	renderSettingsScreen( { rules: [ POST_RULE ] } );

	type( 'hello' );
	wait( 250 );
	await settle();

	apiFetch.mockRejectedValueOnce( new Error( 'Offline.' ) );

	type( 'hello w' );
	wait( 250 );
	await settle();

	expect( apiFetch ).toHaveBeenCalledTimes( 2 );
	expect( offered() ).toEqual( [ 'Hello world!', 'Hello again' ] );
	expect( screen.queryByText( 'Offline.' ) ).not.toBeInTheDocument();
} );

it( 'selects a result, and no longer offers it', async () => {
	renderSettingsScreen( { rules: [ POST_RULE ] } );

	type( 'hello' );
	wait( 250 );
	await settle();

	fireEvent.click( screen.getByRole( 'button', { name: 'Select Hello again' } ) );

	expect( picked() ).toEqual( [ 'Hello again' ] );
	expect( offered() ).toEqual( [ 'Hello world!' ] );

	fireEvent.click( screen.getByRole( 'button', { name: 'Select Hello world!' } ) );

	expect( picked() ).toEqual( [ 'Hello again', 'Hello world!' ] );
	expect( offered() ).toEqual( [] );

	// Removing an item offers it again.
	fireEvent.click( screen.getByRole( 'button', { name: 'Remove Hello again' } ) );

	expect( picked() ).toEqual( [ 'Hello world!' ] );
	expect( offered() ).toEqual( [ 'Hello again' ] );
} );

it( 'does not offer items the rule already has', async () => {
	renderSettingsScreen( {
		rules: [ { ...POST_RULE, posts: [ 11 ] } ],
		labels: { terms: {}, posts: { 11: 'Hello again' }, users: {} },
	} );

	type( 'hello' );
	wait( 250 );
	await settle();

	expect( offered() ).toEqual( [ 'Hello world!' ] );
} );

it.each( [
	'Select something that was not offered',
	'Clear the selection',
] )( 'selects nothing when asked to: %s', async ( name ) => {
	renderSettingsScreen( { rules: [ POST_RULE ] } );

	type( 'hello' );
	wait( 250 );
	await settle();

	fireEvent.click( screen.getByRole( 'button', { name } ) );

	expect( picked() ).toEqual( [] );
	expect( offered() ).toHaveLength( 2 );
	expect(
		screen.getByText( 'This rule is incomplete and will be removed when you save.' )
	).toBeVisible();
} );

it( 'does not search after its rule is removed', () => {
	renderSettingsScreen( { rules: [ POST_RULE ] } );

	type( 'hello' );
	fireEvent.click( screen.getByRole( 'button', { name: 'Remove rule' } ) );
	wait( 10000 );

	expect( apiFetch ).not.toHaveBeenCalled();
} );

it( 'does not offer the terms found in another taxonomy', async () => {
	renderSettingsScreen( {
		rules: [
			{ id: 'tax', type: 'taxonomy', mode: 'exclude', taxonomy: 'category', terms: [] },
		],
	} );

	const card = within( getRuleCards()[ 0 ] );
	const input = () =>
		card.getByRole( 'textbox', { name: 'Posts in any of these terms' } );

	apiFetch.mockResolvedValue( [ { id: 3, title: 'News' } ] );

	fireEvent.change( input(), { target: { value: 'new' } } );
	wait( 250 );
	await settle();

	expect( offered() ).toEqual( [ 'News' ] );

	// A search of the categories is still waiting when the taxonomy changes.
	fireEvent.change( input(), { target: { value: 'news' } } );
	fireEvent.change( card.getByRole( 'combobox', { name: 'Taxonomy' } ), {
		target: { value: 'post_tag' },
	} );

	expect( offered() ).toEqual( [] );
	expect( input().value ).toBe( '' );

	wait( 10000 );
	await settle();

	expect( apiFetch ).toHaveBeenCalledTimes( 1 );
	expect( offered() ).toEqual( [] );
} );
