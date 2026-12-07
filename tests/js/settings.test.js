/**
 * Tests the settings screen with the components it is built from.
 */
import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import apiFetch from '@wordpress/api-fetch';
import { createRoot } from '@wordpress/element';

import {
	createDeferred,
	getNotices,
	getRuleCards,
	getSavedSettings,
	getSearchPaths,
	mount,
	renderSettingsScreen,
} from './helpers';

const INCOMPLETE =
	'This rule is incomplete and will be removed when you save.';

const RULES = {
	taxonomy: {
		id: 'tax',
		type: 'taxonomy',
		mode: 'exclude',
		taxonomy: 'post_tag',
		terms: [ 3, 4 ],
	},
	postType: {
		id: 'pt',
		type: 'post_type',
		mode: 'include',
		post_types: [ 'book' ],
	},
	post: { id: 'post', type: 'post', mode: 'exclude', posts: [ 10 ] },
	author: { id: 'author', type: 'author', mode: 'include', authors: [ 7 ] },
	dateBefore: {
		id: 'before',
		type: 'date',
		mode: 'exclude',
		operator: 'before',
		date: '2024-01-15',
	},
	dateBetween: {
		id: 'between',
		type: 'date',
		mode: 'include',
		operator: 'between',
		date: '2024-01-15',
		date_end: '2024-01-20',
	},
	dateWithin: {
		id: 'within',
		type: 'date',
		mode: 'include',
		operator: 'within_last',
		amount: 6,
		unit: 'month',
	},
	dateOlder: {
		id: 'older',
		type: 'date',
		mode: 'exclude',
		operator: 'older_than',
		amount: 2,
		unit: 'year',
	},
	meta: {
		id: 'meta',
		type: 'meta',
		mode: 'exclude',
		key: 'color',
		compare: 'LIKE',
		value: 'red',
	},
	metaExists: {
		id: 'exists',
		type: 'meta',
		mode: 'include',
		key: 'featured',
		compare: 'EXISTS',
		value: '',
	},
};

const LABELS = {
	terms: { 3: 'Long reads' },
	posts: { 10: 'Hello world!' },
	users: { 7: 'Ada Lovelace' },
};

const saveButton = () => screen.getByRole( 'button', { name: 'Save Changes' } );

/**
 * Adds a rule with the Add rule menu.
 *
 * @param {Object} user  User.
 * @param {string} title Title of the rule type.
 * @return {Object} Queries bound to the card of the new rule.
 */
async function addRule( user, title ) {
	await user.click( screen.getByRole( 'button', { name: 'Add rule' } ) );
	await user.click( screen.getByRole( 'menuitem', { name: title } ) );

	const cards = getRuleCards();

	return within( cards[ cards.length - 1 ] );
}

/**
 * Saves the settings.
 *
 * @param {Object}   user     User.
 * @param {Function} response Receives the settings sent, returns those the server responds
 *                            with. By default, the server saves the settings as sent.
 * @return {Object} The settings sent.
 */
async function save( user, response = ( settings ) => settings ) {
	apiFetch.mockImplementationOnce( ( { data } ) =>
		Promise.resolve( response( data ) )
	);

	await user.click( saveButton() );
	await waitFor( () => expect( saveButton() ).toBeEnabled() );

	return getSavedSettings( apiFetch ).pop();
}

beforeEach( () => {
	apiFetch.mockReset();
} );

describe( 'the screen', () => {
	it( 'is rendered in the element of the settings page', () => {
		expect( createRoot ).toHaveBeenCalledTimes( 1 );
		expect( mount.container ).toBeInstanceOf( window.HTMLElement );
		expect( mount.container.id ).toBe( 'gdnpd-root' );
	} );

	it( 'explains the random URL and links to it', () => {
		renderSettingsScreen( {
			randomUrl: 'http://example.org/lucky/',
		} );

		const link = screen.getByRole( 'link', { name: /^the random URL/ } );

		expect( link ).toHaveAttribute( 'href', 'http://example.org/lucky/' );
		expect( link ).toHaveAttribute( 'target', '_blank' );
		expect( link.closest( 'p' ) ).toHaveTextContent(
			'A post must pass every rule.'
		);
	} );

	it( 'links to the Permalinks screen', () => {
		renderSettingsScreen();

		expect(
			screen.getByRole( 'link', { name: 'Permalinks' } )
		).toHaveAttribute(
			'href',
			'http://example.org/wp-admin/options-permalink.php'
		);
	} );

	it( 'says there are no rules when there are none', () => {
		renderSettingsScreen();

		expect( getRuleCards() ).toHaveLength( 0 );
		expect(
			screen.getByText(
				'No rules yet. Every published post without a password may be selected.'
			)
		).toBeVisible();
		expect( getNotices() ).toHaveLength( 0 );
	} );

	it( 'does not say there are no rules when there are some', () => {
		renderSettingsScreen( { rules: [ RULES.post ], labels: LABELS } );

		expect( getRuleCards() ).toHaveLength( 1 );
		expect( screen.queryByText( /No rules yet/ ) ).not.toBeInTheDocument();
	} );

	it( 'warns when something else has turned off the redirects', () => {
		renderSettingsScreen( { coreEnabled: false } );

		const notices = getNotices();

		expect( notices ).toHaveLength( 1 );
		expect( notices[ 0 ] ).toHaveClass( 'is-warning' );
		expect( notices[ 0 ] ).toHaveTextContent(
			'Random content redirects are turned off by another plugin or theme, so these settings have no effect.'
		);
		expect(
			within( notices[ 0 ] ).queryByRole( 'button' )
		).not.toBeInTheDocument();
	} );

	it.each( [ true, false ] )(
		'shows whether the redirects are enabled: %s',
		( enabled ) => {
			renderSettingsScreen( { enabled } );

			const toggle = screen.getByRole( 'checkbox', {
				name: 'Enable random content redirects',
			} );

			expect( toggle.checked ).toBe( enabled );
		}
	);
} );

describe( 'saved rules', () => {
	it( 'are shown in order, with their titles and actions', () => {
		renderSettingsScreen( {
			rules: Object.values( RULES ),
			labels: LABELS,
		} );

		const cards = getRuleCards();

		expect(
			cards.map(
				( card ) =>
					within( card ).getByRole( 'heading', { level: 3 } )
						.textContent
			)
		).toEqual( [
			'Taxonomy terms',
			'Post type',
			'Individual posts',
			'Author',
			'Publish date',
			'Publish date',
			'Publish date',
			'Publish date',
			'Custom field',
			'Custom field',
		] );
		expect(
			cards.map(
				( card ) =>
					within( card ).getByRole( 'combobox', { name: 'Action' } )
						.value
			)
		).toEqual( Object.values( RULES ).map( ( { mode } ) => mode ) );
		expect( screen.queryByText( INCOMPLETE ) ).not.toBeInTheDocument();
	} );

	it( 'name the terms, posts and authors they refer to', () => {
		renderSettingsScreen( {
			rules: [ RULES.taxonomy, RULES.post, RULES.author ],
			labels: LABELS,
		} );

		const [ taxonomy, post, author ] = getRuleCards().map( ( card ) =>
			within( card )
		);

		expect(
			taxonomy.getByRole( 'combobox', { name: 'Taxonomy' } ).value
		).toBe( 'post_tag' );
		expect(
			taxonomy
				.getAllByRole( 'listitem' )
				.map( ( item ) => item.textContent )
		).toEqual( [ 'Long reads', '#4' ] );
		expect(
			taxonomy.getByRole( 'button', { name: 'Remove Long reads' } )
		).toBeVisible();
		expect(
			taxonomy.getByRole( 'button', { name: 'Remove #4' } )
		).toBeVisible();

		expect( post.getByRole( 'listitem' ) ).toHaveTextContent(
			'Hello world!'
		);
		expect( author.getByRole( 'listitem' ) ).toHaveTextContent(
			'Ada Lovelace'
		);
	} );

	it( 'show their post types', () => {
		renderSettingsScreen( { rules: [ RULES.postType ] } );

		const card = within( getRuleCards()[ 0 ] );

		expect( card.getByRole( 'group', { name: 'Post types' } ) ).toBeVisible();
		expect( card.getByRole( 'checkbox', { name: 'Posts' } ) ).not.toBeChecked();
		expect( card.getByRole( 'checkbox', { name: 'Books' } ) ).toBeChecked();
	} );

	it( 'show their dates', () => {
		renderSettingsScreen( {
			rules: [
				RULES.dateBefore,
				RULES.dateBetween,
				RULES.dateWithin,
				RULES.dateOlder,
			],
		} );

		const [ before, between, within6, older ] = getRuleCards().map(
			( card ) => within( card )
		);

		expect( before.getByRole( 'combobox', { name: 'Compare to' } ).value ).toBe( 'specific' );
		expect( before.getByRole( 'combobox', { name: 'Posts published' } ).value ).toBe( 'before' );
		expect( before.getByLabelText( 'Date' ).value ).toBe( '2024-01-15' );
		expect( before.queryByLabelText( 'Last day' ) ).not.toBeInTheDocument();
		expect( before.queryByLabelText( 'Amount' ) ).not.toBeInTheDocument();

		expect( between.getByRole( 'combobox', { name: 'Posts published' } ).value ).toBe( 'between' );
		expect( between.getByLabelText( 'First day' ).value ).toBe( '2024-01-15' );
		expect( between.getByLabelText( 'Last day' ).value ).toBe( '2024-01-20' );
		expect( between.queryByLabelText( 'Date' ) ).not.toBeInTheDocument();

		expect( within6.getByRole( 'combobox', { name: 'Compare to' } ).value ).toBe( 'relative' );
		expect( within6.getByRole( 'combobox', { name: 'Posts published' } ).value ).toBe( 'within_last' );
		expect( within6.getByRole( 'spinbutton', { name: 'Amount' } ).value ).toBe( '6' );
		expect( within6.getByRole( 'combobox', { name: 'Unit' } ) ).toHaveDisplayValue( 'months' );
		expect( within6.queryByLabelText( 'Date' ) ).not.toBeInTheDocument();

		expect( older.getByRole( 'combobox', { name: 'Posts published' } ).value ).toBe( 'older_than' );
		expect( older.getByRole( 'spinbutton', { name: 'Amount' } ).value ).toBe( '2' );
		expect( older.getByRole( 'combobox', { name: 'Unit' } ) ).toHaveDisplayValue( 'years ago' );
	} );

	it( 'only offer the operators of the kind of date they compare to', () => {
		renderSettingsScreen( {
			rules: [ RULES.dateBefore, RULES.dateWithin ],
		} );

		const operators = getRuleCards().map( ( card ) =>
			Array.from(
				within( card ).getByRole( 'combobox', {
					name: 'Posts published',
				} ).options
			).map( ( option ) => option.value )
		);

		expect( operators ).toEqual( [
			[ 'before', 'on_or_after', 'between' ],
			[ 'within_last', 'older_than' ],
		] );
	} );

	it( 'show their custom fields', () => {
		renderSettingsScreen( { rules: [ RULES.meta, RULES.metaExists ] } );

		const [ meta, exists ] = getRuleCards().map( ( card ) => within( card ) );

		expect( meta.getByRole( 'textbox', { name: 'Posts where the field' } ).value ).toBe( 'color' );
		expect( meta.getByRole( 'combobox', { name: 'Comparison' } ) ).toHaveDisplayValue( 'contains' );
		expect( meta.getByRole( 'textbox', { name: 'Value' } ).value ).toBe( 'red' );

		expect( exists.getByRole( 'combobox', { name: 'Comparison' } ) ).toHaveDisplayValue( 'exists' );
		expect( exists.queryByRole( 'textbox', { name: 'Value' } ) ).not.toBeInTheDocument();
	} );

	it( 'are saved as they are when nothing changes', async () => {
		const rules = Object.values( RULES );
		const { user } = renderSettingsScreen( { rules, labels: LABELS } );

		const settings = await save( user );

		expect( settings.gdnpd_enabled ).toBe( true );
		// Every rule is sent with an integer amount, as the REST API schema requires.
		expect( settings.gdnpd_rules ).toEqual(
			rules.map( ( rule ) => ( { ...rule, amount: rule.amount ?? 0 } ) )
		);
	} );

	it( 'survive missing fields', () => {
		renderSettingsScreen( {
			rules: [
				{ id: 'a', type: 'date', mode: 'exclude', operator: 'before' },
				{ id: 'b', type: 'date', mode: 'exclude', operator: 'between' },
				{ id: 'c', type: 'date', mode: 'exclude', operator: 'older_than' },
				{ id: 'd', type: 'meta', mode: 'exclude', compare: '=' },
				{ id: 'e', type: 'taxonomy', mode: 'exclude', taxonomy: 'category', terms: [] },
			],
		} );

		const [ before, between, older, meta ] = getRuleCards().map( ( card ) =>
			within( card )
		);

		expect( before.getByLabelText( 'Date' ).value ).toBe( '' );
		expect( between.getByLabelText( 'First day' ).value ).toBe( '' );
		expect( between.getByLabelText( 'Last day' ).value ).toBe( '' );
		expect( older.getByRole( 'spinbutton', { name: 'Amount' } ).value ).toBe( '' );
		expect( older.getByRole( 'combobox', { name: 'Unit' } ).value ).toBe( 'month' );
		expect( meta.getByRole( 'textbox', { name: 'Posts where the field' } ).value ).toBe( '' );
		expect( meta.getByRole( 'textbox', { name: 'Value' } ).value ).toBe( '' );
		expect( screen.getAllByText( INCOMPLETE ) ).toHaveLength( 5 );
	} );

	it( 'of a type the screen does not know are shown as custom fields, without a title', () => {
		renderSettingsScreen( {
			rules: [ { id: 'x', type: 'comment_count', mode: 'exclude' } ],
		} );

		const card = within( getRuleCards()[ 0 ] );

		expect( card.getByRole( 'heading', { level: 3 } ) ).toBeEmptyDOMElement();
		expect( card.getByRole( 'textbox', { name: 'Posts where the field' } ) ).toBeVisible();
		expect( card.getByText( INCOMPLETE ) ).toBeVisible();
	} );
} );

describe( 'adding a rule', () => {
	it( 'offers every rule type', async () => {
		const { user } = renderSettingsScreen();

		await user.click( screen.getByRole( 'button', { name: 'Add rule' } ) );

		expect(
			screen.getAllByRole( 'menuitem' ).map( ( item ) => item.textContent )
		).toEqual( [
			'Taxonomy terms',
			'Post type',
			'Individual posts',
			'Author',
			'Publish date',
			'Custom field',
		] );
	} );

	it.each( [
		[ 'Taxonomy terms', { type: 'taxonomy', taxonomy: 'category', terms: [] } ],
		[ 'Post type', { type: 'post_type', post_types: [] } ],
		[ 'Individual posts', { type: 'post', posts: [] } ],
		[ 'Author', { type: 'author', authors: [] } ],
		[
			'Publish date',
			{ type: 'date', operator: 'before', date: '', date_end: '', amount: 30, unit: 'day' },
		],
		[ 'Custom field', { type: 'meta', key: '', compare: '=', value: '', amount: 0 } ],
	] )(
		'adds an incomplete %s rule that excludes',
		async ( title, expected ) => {
			const { user } = renderSettingsScreen();

			const card = await addRule( user, title );

			expect( getRuleCards() ).toHaveLength( 1 );
			expect( card.getByRole( 'heading', { level: 3 } ) ).toHaveTextContent( title );
			expect( card.getByRole( 'combobox', { name: 'Action' } ).value ).toBe( 'exclude' );
			expect( card.getByText( INCOMPLETE ) ).toBeVisible();
			expect( screen.queryByText( /No rules yet/ ) ).not.toBeInTheDocument();

			const { gdnpd_rules: rules } = await save( user );

			expect( rules ).toHaveLength( 1 );
			expect( rules[ 0 ] ).toEqual( {
				id: expect.stringMatching( /^[0-9a-z]{1,10}$/ ),
				mode: 'exclude',
				amount: 0,
				...expected,
			} );
		}
	);

	it( 'adds rules after the existing rules, each with its own ID', async () => {
		const { user } = renderSettingsScreen( {
			rules: [ RULES.meta ],
		} );

		await addRule( user, 'Author' );
		await addRule( user, 'Author' );
		await addRule( user, 'Post type' );

		const { gdnpd_rules: rules } = await save( user );

		expect( rules.map( ( { type } ) => type ) ).toEqual( [
			'meta',
			'author',
			'author',
			'post_type',
		] );
		expect( new Set( rules.map( ( { id } ) => id ) ).size ).toBe( 4 );
	} );

	it( 'selects the first taxonomy of the site for a taxonomy rule', async () => {
		const { user } = renderSettingsScreen( {
			taxonomies: [
				{ slug: 'genre', label: 'Genres' },
				{ slug: 'category', label: 'Categories' },
			],
		} );

		const card = await addRule( user, 'Taxonomy terms' );

		expect( card.getByRole( 'combobox', { name: 'Taxonomy' } ) ).toHaveDisplayValue( 'Genres' );
		expect( ( await save( user ) ).gdnpd_rules[ 0 ].taxonomy ).toBe( 'genre' );
	} );

	it( 'falls back to categories when the site has no taxonomies to choose from', async () => {
		const { user } = renderSettingsScreen( { taxonomies: [] } );

		const card = await addRule( user, 'Taxonomy terms' );

		expect( card.queryByRole( 'combobox', { name: 'Taxonomy' } ) ).not.toBeInTheDocument();
		expect( ( await save( user ) ).gdnpd_rules[ 0 ].taxonomy ).toBe( 'category' );
	} );
} );

describe( 'editing rules', () => {
	it( 'changes the action of a rule', async () => {
		const { user } = renderSettingsScreen( {
			rules: [ RULES.post, RULES.author ],
			labels: LABELS,
		} );

		const [ post, author ] = getRuleCards().map( ( card ) => within( card ) );

		await user.selectOptions( post.getByRole( 'combobox', { name: 'Action' } ), 'Only include' );
		await user.selectOptions( author.getByRole( 'combobox', { name: 'Action' } ), 'Exclude' );

		const { gdnpd_rules: rules } = await save( user );

		expect( rules.map( ( { id, mode } ) => [ id, mode ] ) ).toEqual( [
			[ 'post', 'include' ],
			[ 'author', 'exclude' ],
		] );
	} );

	it( 'only changes the rule that is edited', async () => {
		const { user } = renderSettingsScreen( {
			rules: [ RULES.meta, RULES.metaExists, RULES.dateBefore ],
		} );

		const exists = within( getRuleCards()[ 1 ] );

		await user.type( exists.getByRole( 'textbox', { name: 'Posts where the field' } ), '_post' );

		const { gdnpd_rules: rules } = await save( user );

		expect( rules ).toEqual( [
			{ ...RULES.meta, amount: 0 },
			{ ...RULES.metaExists, key: 'featured_post', amount: 0 },
			{ ...RULES.dateBefore, amount: 0 },
		] );
	} );

	it( 'removes a rule', async () => {
		const { user } = renderSettingsScreen( {
			rules: [ RULES.post, RULES.author, RULES.meta ],
			labels: LABELS,
		} );

		await user.click(
			within( getRuleCards()[ 1 ] ).getByRole( 'button', { name: 'Remove rule' } )
		);

		expect(
			getRuleCards().map(
				( card ) => within( card ).getByRole( 'heading', { level: 3 } ).textContent
			)
		).toEqual( [ 'Individual posts', 'Custom field' ] );

		const { gdnpd_rules: rules } = await save( user );

		expect( rules.map( ( { id } ) => id ) ).toEqual( [ 'post', 'meta' ] );
	} );

	it( 'says there are no rules once the last rule is removed', async () => {
		const { user } = renderSettingsScreen( { rules: [ RULES.meta ] } );

		await user.click( screen.getByRole( 'button', { name: 'Remove rule' } ) );

		expect( getRuleCards() ).toHaveLength( 0 );
		expect( screen.getByText( /No rules yet/ ) ).toBeVisible();
		expect( ( await save( user ) ).gdnpd_rules ).toEqual( [] );
	} );

	it( 'turns the redirects off and on', async () => {
		const { user } = renderSettingsScreen();
		const toggle = screen.getByRole( 'checkbox', {
			name: 'Enable random content redirects',
		} );

		await user.click( toggle );

		expect( toggle ).not.toBeChecked();
		expect( ( await save( user ) ).gdnpd_enabled ).toBe( false );

		await user.click( toggle );

		expect( toggle ).toBeChecked();
		expect( ( await save( user ) ).gdnpd_enabled ).toBe( true );
	} );
} );

describe( 'post type rules', () => {
	it( 'are complete once a post type is checked', async () => {
		const { user } = renderSettingsScreen();
		const card = await addRule( user, 'Post type' );

		await user.click( card.getByRole( 'checkbox', { name: 'Books' } ) );

		expect( card.queryByText( INCOMPLETE ) ).not.toBeInTheDocument();

		await user.click( card.getByRole( 'checkbox', { name: 'Posts' } ) );

		expect( ( await save( user ) ).gdnpd_rules[ 0 ].post_types ).toEqual( [ 'book', 'post' ] );

		await user.click( card.getByRole( 'checkbox', { name: 'Books' } ) );

		expect( card.getByRole( 'checkbox', { name: 'Books' } ) ).not.toBeChecked();
		expect( ( await save( user ) ).gdnpd_rules[ 0 ].post_types ).toEqual( [ 'post' ] );

		await user.click( card.getByRole( 'checkbox', { name: 'Posts' } ) );

		expect( card.getByText( INCOMPLETE ) ).toBeVisible();
	} );

	it( 'keep a post type that is no longer randomable until they are edited', async () => {
		const { user } = renderSettingsScreen( {
			rules: [ { ...RULES.postType, post_types: [ 'film', 'book' ] } ],
		} );
		const card = within( getRuleCards()[ 0 ] );

		expect( card.queryByRole( 'checkbox', { name: 'Films' } ) ).not.toBeInTheDocument();
		expect( card.queryByText( INCOMPLETE ) ).not.toBeInTheDocument();

		await user.click( card.getByRole( 'checkbox', { name: 'Books' } ) );

		expect( ( await save( user ) ).gdnpd_rules[ 0 ].post_types ).toEqual( [ 'film' ] );
	} );
} );

describe( 'date rules', () => {
	it( 'are complete once a specific date is entered', async () => {
		const { user } = renderSettingsScreen();
		const card = await addRule( user, 'Publish date' );

		fireEvent.change( card.getByLabelText( 'Date' ), { target: { value: '2024-01-15' } } );

		expect( card.queryByText( INCOMPLETE ) ).not.toBeInTheDocument();

		await user.selectOptions( card.getByRole( 'combobox', { name: 'Posts published' } ), 'on or after' );

		expect( card.queryByText( INCOMPLETE ) ).not.toBeInTheDocument();
		expect( ( await save( user ) ).gdnpd_rules[ 0 ] ).toMatchObject( {
			operator: 'on_or_after',
			date: '2024-01-15',
		} );

		fireEvent.change( card.getByLabelText( 'Date' ), { target: { value: '' } } );

		expect( card.getByText( INCOMPLETE ) ).toBeVisible();
	} );

	it( 'need both days to be complete when between two dates', async () => {
		const { user } = renderSettingsScreen( { rules: [ RULES.dateBefore ] } );
		const card = within( getRuleCards()[ 0 ] );

		await user.selectOptions( card.getByRole( 'combobox', { name: 'Posts published' } ), 'between' );

		expect( card.getByLabelText( 'First day' ).value ).toBe( '2024-01-15' );
		expect( card.getByLabelText( 'Last day' ).value ).toBe( '' );
		expect( card.getByText( INCOMPLETE ) ).toBeVisible();

		fireEvent.change( card.getByLabelText( 'Last day' ), { target: { value: '2024-01-20' } } );

		expect( card.queryByText( INCOMPLETE ) ).not.toBeInTheDocument();

		fireEvent.change( card.getByLabelText( 'First day' ), { target: { value: '' } } );

		expect( card.getByText( INCOMPLETE ) ).toBeVisible();

		fireEvent.change( card.getByLabelText( 'First day' ), { target: { value: '2024-02-01' } } );

		expect( ( await save( user ) ).gdnpd_rules[ 0 ] ).toMatchObject( {
			operator: 'between',
			date: '2024-02-01',
			date_end: '2024-01-20',
		} );
	} );

	it( 'default to the last 30 days when changed to a relative date', async () => {
		const { user } = renderSettingsScreen();
		const card = await addRule( user, 'Publish date' );

		await user.selectOptions( card.getByRole( 'combobox', { name: 'Compare to' } ), 'Relative to today' );

		expect( card.getByRole( 'combobox', { name: 'Posts published' } ) ).toHaveDisplayValue( 'in the last' );
		expect( card.getByRole( 'spinbutton', { name: 'Amount' } ).value ).toBe( '30' );
		expect( card.getByRole( 'combobox', { name: 'Unit' } ) ).toHaveDisplayValue( 'days' );
		expect( card.queryByLabelText( 'Date' ) ).not.toBeInTheDocument();
		expect( card.queryByText( INCOMPLETE ) ).not.toBeInTheDocument();
		expect( ( await save( user ) ).gdnpd_rules[ 0 ] ).toMatchObject( {
			operator: 'within_last',
			amount: 30,
			unit: 'day',
		} );
	} );

	it( 'default the amount and unit of a saved specific date changed to a relative date', async () => {
		const { user } = renderSettingsScreen( { rules: [ RULES.dateBefore ] } );
		const card = within( getRuleCards()[ 0 ] );

		await user.selectOptions( card.getByRole( 'combobox', { name: 'Compare to' } ), 'Relative to today' );

		expect( ( await save( user ) ).gdnpd_rules[ 0 ] ).toEqual( {
			...RULES.dateBefore,
			operator: 'within_last',
			amount: 30,
			unit: 'day',
		} );
	} );

	it( 'keep the amount and unit when changed to a specific date and back', async () => {
		const { user } = renderSettingsScreen( { rules: [ RULES.dateOlder ] } );
		const card = within( getRuleCards()[ 0 ] );

		await user.selectOptions( card.getByRole( 'combobox', { name: 'Compare to' } ), 'A specific date' );

		expect( card.getByRole( 'combobox', { name: 'Posts published' } ) ).toHaveDisplayValue( 'before' );
		expect( card.getByLabelText( 'Date' ).value ).toBe( '' );
		expect( card.getByText( INCOMPLETE ) ).toBeVisible();

		await user.selectOptions( card.getByRole( 'combobox', { name: 'Compare to' } ), 'Relative to today' );

		expect( card.getByRole( 'combobox', { name: 'Posts published' } ) ).toHaveDisplayValue( 'in the last' );
		expect( card.getByRole( 'spinbutton', { name: 'Amount' } ).value ).toBe( '2' );
		expect( card.getByRole( 'combobox', { name: 'Unit' } ) ).toHaveDisplayValue( 'years' );
		expect( card.queryByText( INCOMPLETE ) ).not.toBeInTheDocument();
	} );

	it( 'word the units to match the operator', async () => {
		const { user } = renderSettingsScreen( { rules: [ RULES.dateWithin ] } );
		const card = within( getRuleCards()[ 0 ] );
		const units = () =>
			Array.from( card.getByRole( 'combobox', { name: 'Unit' } ).options ).map(
				( option ) => option.textContent
			);

		expect( units() ).toEqual( [ 'days', 'weeks', 'months', 'years' ] );

		await user.selectOptions( card.getByRole( 'combobox', { name: 'Posts published' } ), 'more than' );

		expect( units() ).toEqual( [ 'days ago', 'weeks ago', 'months ago', 'years ago' ] );

		await user.selectOptions( card.getByRole( 'combobox', { name: 'Unit' } ), 'weeks ago' );

		expect( ( await save( user ) ).gdnpd_rules[ 0 ] ).toEqual( {
			...RULES.dateWithin,
			operator: 'older_than',
			unit: 'week',
		} );
	} );

	it.each( [
		[ '12', 12, true ],
		[ '1', 1, true ],
		[ '0', 0, false ],
		[ '-3', 0, false ],
		[ '', 0, false ],
		[ '2.9', 2, true ],
	] )(
		'with an amount of "%s" are saved with %d, and complete: %s',
		async ( typed, saved, complete ) => {
			const { user } = renderSettingsScreen( { rules: [ RULES.dateWithin ] } );
			const card = within( getRuleCards()[ 0 ] );
			const amount = card.getByRole( 'spinbutton', { name: 'Amount' } );

			fireEvent.change( amount, { target: { value: typed } } );

			expect( card.queryAllByText( INCOMPLETE ) ).toHaveLength( complete ? 0 : 1 );

			const sent = ( await save( user ) ).gdnpd_rules[ 0 ].amount;

			// Negative amounts are sent as they are, for the server to reject.
			expect( sent ).toBe( typed === '-3' ? -3 : saved );
		}
	);
} );

describe( 'custom field rules', () => {
	it( 'are complete once they have a key and a value', async () => {
		const { user } = renderSettingsScreen();
		const card = await addRule( user, 'Custom field' );

		await user.type( card.getByRole( 'textbox', { name: 'Value' } ), 'red' );

		expect( card.getByText( INCOMPLETE ) ).toBeVisible();

		await user.type( card.getByRole( 'textbox', { name: 'Posts where the field' } ), '   ' );

		expect( card.getByText( INCOMPLETE ) ).toBeVisible();

		await user.type( card.getByRole( 'textbox', { name: 'Posts where the field' } ), 'color' );

		expect( card.queryByText( INCOMPLETE ) ).not.toBeInTheDocument();

		await user.clear( card.getByRole( 'textbox', { name: 'Value' } ) );

		expect( card.getByText( INCOMPLETE ) ).toBeVisible();
	} );

	it( 'do not need a value to compare whether the field exists', async () => {
		const { user } = renderSettingsScreen();
		const card = await addRule( user, 'Custom field' );

		await user.type( card.getByRole( 'textbox', { name: 'Posts where the field' } ), 'color' );
		await user.selectOptions( card.getByRole( 'combobox', { name: 'Comparison' } ), 'does not exist' );

		expect( card.queryByRole( 'textbox', { name: 'Value' } ) ).not.toBeInTheDocument();
		expect( card.queryByText( INCOMPLETE ) ).not.toBeInTheDocument();
		expect( ( await save( user ) ).gdnpd_rules[ 0 ] ).toMatchObject( {
			key: 'color',
			compare: 'NOT EXISTS',
			value: '',
		} );

		await user.selectOptions( card.getByRole( 'combobox', { name: 'Comparison' } ), 'is at least' );

		expect( card.getByRole( 'textbox', { name: 'Value' } ) ).toBeVisible();
		expect( card.getByText( INCOMPLETE ) ).toBeVisible();
	} );

	it( 'offer every comparison', () => {
		renderSettingsScreen( { rules: [ RULES.meta ] } );

		expect(
			Array.from(
				screen.getByRole( 'combobox', { name: 'Comparison' } ).options
			).map( ( option ) => [ option.value, option.textContent ] )
		).toEqual( [
			[ '=', 'is' ],
			[ '!=', 'is not' ],
			[ '>', 'is greater than' ],
			[ '>=', 'is at least' ],
			[ '<', 'is less than' ],
			[ '<=', 'is at most' ],
			[ 'LIKE', 'contains' ],
			[ 'NOT LIKE', 'does not contain' ],
			[ 'EXISTS', 'exists' ],
			[ 'NOT EXISTS', 'does not exist' ],
		] );
	} );
} );

describe( 'searching', () => {
	it( 'finds terms of the selected taxonomy', async () => {
		const { user } = renderSettingsScreen();
		const card = await addRule( user, 'Taxonomy terms' );

		apiFetch.mockResolvedValue( [
			{ id: 3, title: 'News &amp; Views' },
			{ id: 4, title: 'Newsletters' },
		] );

		await user.type( card.getByRole( 'combobox', { name: 'Posts in any of these terms' } ), 'new' );
		await user.click( await card.findByRole( 'option', { name: 'News & Views' } ) );

		expect( getSearchPaths( apiFetch ) ).toEqual( [
			'/wp/v2/search?search=new&type=term&subtype=category&per_page=20&_fields=id,title',
		] );
		expect( card.getByRole( 'listitem' ) ).toHaveTextContent( 'News & Views' );
		expect( card.queryByText( INCOMPLETE ) ).not.toBeInTheDocument();
		expect( ( await save( user ) ).gdnpd_rules[ 0 ].terms ).toEqual( [ 3 ] );
	} );

	it( 'searches the taxonomy the rule is changed to, and forgets the terms of the other', async () => {
		const { user } = renderSettingsScreen( {
			rules: [ { ...RULES.taxonomy, taxonomy: 'category' } ],
			labels: LABELS,
		} );
		const card = within( getRuleCards()[ 0 ] );

		await user.selectOptions( card.getByRole( 'combobox', { name: 'Taxonomy' } ), 'Tags' );

		expect( card.queryByRole( 'listitem' ) ).not.toBeInTheDocument();
		expect( card.getByText( INCOMPLETE ) ).toBeVisible();

		apiFetch.mockResolvedValue( [ { id: 9, title: 'Live' } ] );

		await user.type( card.getByRole( 'combobox', { name: 'Posts in any of these terms' } ), 'li' );
		await user.click( await card.findByRole( 'option', { name: 'Live' } ) );

		expect( getSearchPaths( apiFetch ) ).toEqual( [
			'/wp/v2/search?search=li&type=term&subtype=post_tag&per_page=20&_fields=id,title',
		] );
		expect( ( await save( user ) ).gdnpd_rules[ 0 ] ).toMatchObject( {
			taxonomy: 'post_tag',
			terms: [ 9 ],
		} );
	} );

	it( 'finds posts, naming those without a title', async () => {
		const { user } = renderSettingsScreen();
		const card = await addRule( user, 'Individual posts' );
		const input = card.getByRole( 'combobox', { name: 'These posts' } );

		apiFetch.mockResolvedValue( [
			{ id: 10, title: 'Fish &amp; Chips' },
			{ id: 11, title: '' },
		] );

		await user.type( input, 'fish & chips' );
		await user.click( await card.findByRole( 'option', { name: 'Fish & Chips' } ) );
		// The search field only offers the results whose name contains what was typed.
		await user.type( input, 'title' );
		await user.click( await card.findByRole( 'option', { name: '(no title)' } ) );

		// What was typed is encoded, so it can not add parameters to the request.
		expect( apiFetch.mock.calls[ 0 ][ 0 ].path ).toBe(
			'/wp/v2/search?search=fish%20%26%20chips&type=post&per_page=20&_fields=id%2Ctitle'
		);
		expect(
			card.getAllByRole( 'listitem' ).map( ( item ) => item.textContent )
		).toEqual( [ 'Fish & Chips', '(no title)' ] );
		expect( ( await save( user ) ).gdnpd_rules[ 0 ].posts ).toEqual( [ 10, 11 ] );
	} );

	it( 'finds authors', async () => {
		const { user } = renderSettingsScreen();
		const card = await addRule( user, 'Author' );

		apiFetch.mockResolvedValue( [ { id: 7, name: 'Ada Lovelace' } ] );

		await user.type( card.getByRole( 'combobox', { name: 'Posts by any of these authors' } ), 'ada' );
		await user.click( await card.findByRole( 'option', { name: 'Ada Lovelace' } ) );

		expect( getSearchPaths( apiFetch ) ).toEqual( [
			'/wp/v2/users?search=ada&per_page=20&_fields=id,name',
		] );
		expect( card.getByRole( 'listitem' ) ).toHaveTextContent( 'Ada Lovelace' );
		expect( ( await save( user ) ).gdnpd_rules[ 0 ].authors ).toEqual( [ 7 ] );
	} );

	it( 'removes a selected item', async () => {
		const { user } = renderSettingsScreen( {
			rules: [ { ...RULES.post, posts: [ 10, 12, 14 ] } ],
			labels: LABELS,
		} );
		const card = within( getRuleCards()[ 0 ] );

		await user.click( card.getByRole( 'button', { name: 'Remove #12' } ) );

		expect(
			card.getAllByRole( 'listitem' ).map( ( item ) => item.textContent )
		).toEqual( [ 'Hello world!', '#14' ] );

		await user.click( card.getByRole( 'button', { name: 'Remove Hello world!' } ) );
		await user.click( card.getByRole( 'button', { name: 'Remove #14' } ) );

		expect( card.queryByRole( 'list' ) ).not.toBeInTheDocument();
		expect( card.getByText( INCOMPLETE ) ).toBeVisible();
		expect( ( await save( user ) ).gdnpd_rules[ 0 ].posts ).toEqual( [] );
	} );

	it( 'keeps the names of selected items after saving', async () => {
		const { user } = renderSettingsScreen();
		const card = await addRule( user, 'Author' );

		apiFetch.mockResolvedValue( [ { id: 7, name: 'Ada Lovelace' } ] );

		await user.type( card.getByRole( 'combobox', { name: 'Posts by any of these authors' } ), 'ada' );
		await user.click( await card.findByRole( 'option', { name: 'Ada Lovelace' } ) );

		await save( user, ( settings ) => ( {
			...settings,
			gdnpd_rules: settings.gdnpd_rules.map( ( rule ) => ( { ...rule, id: 'renamed' } ) ),
		} ) );

		expect(
			within( getRuleCards()[ 0 ] ).getByRole( 'listitem' )
		).toHaveTextContent( 'Ada Lovelace' );
	} );
} );

describe( 'saving', () => {
	it( 'sends the settings to the REST API', async () => {
		const { user } = renderSettingsScreen( { rules: [ RULES.meta ] } );

		await save( user );

		expect( apiFetch ).toHaveBeenCalledTimes( 1 );
		expect( apiFetch ).toHaveBeenCalledWith( {
			path: '/wp/v2/settings',
			method: 'POST',
			data: {
				gdnpd_enabled: true,
				gdnpd_rules: [ { ...RULES.meta, amount: 0 } ],
			},
		} );
	} );

	it( 'says the settings were saved, and scrolls to the notice', async () => {
		const { user } = renderSettingsScreen( { rules: [ RULES.meta ] } );

		await save( user );

		const notices = getNotices();

		expect( notices ).toHaveLength( 1 );
		expect( notices[ 0 ] ).toHaveClass( 'is-success' );
		expect( within( notices[ 0 ] ).getByText( 'Settings saved.' ) ).toBeVisible();
		expect( window.scrollTo ).toHaveBeenCalledTimes( 1 );
		expect( window.scrollTo ).toHaveBeenCalledWith( { top: 0, behavior: 'smooth' } );
	} );

	it( 'shows the settings as the server saved them', async () => {
		const { user } = renderSettingsScreen( {
			rules: [ RULES.meta, RULES.dateBetween ],
		} );

		await save( user, () => ( {
			gdnpd_enabled: false,
			gdnpd_rules: [
				{ ...RULES.dateBetween, date: '2024-01-10' },
				{ ...RULES.meta, key: 'colour' },
			],
		} ) );

		const [ date, meta ] = getRuleCards().map( ( card ) => within( card ) );

		expect( date.getByLabelText( 'First day' ).value ).toBe( '2024-01-10' );
		expect( meta.getByRole( 'textbox', { name: 'Posts where the field' } ).value ).toBe( 'colour' );
		expect(
			screen.getByRole( 'checkbox', { name: 'Enable random content redirects' } )
		).not.toBeChecked();
	} );

	it.each( [
		[ 1, 'Settings saved. 1 incomplete rule was removed.' ],
		[ 2, 'Settings saved. 2 incomplete rules were removed.' ],
	] )(
		'says when %d incomplete rules were removed',
		async ( removed, message ) => {
			const { user } = renderSettingsScreen( { rules: [ RULES.meta ] } );

			for ( let i = 0; i < removed; i++ ) {
				await addRule( user, 'Author' );
			}

			await save( user, ( settings ) => ( {
				...settings,
				gdnpd_rules: settings.gdnpd_rules.slice( 0, 1 ),
			} ) );

			expect( getNotices()[ 0 ] ).toHaveTextContent( message );
			expect( getRuleCards() ).toHaveLength( 1 );
		}
	);

	it( 'shows no rules when the server responds without rules', async () => {
		const { user } = renderSettingsScreen( { rules: [ RULES.meta ] } );

		await save( user, () => ( {} ) );

		expect( getRuleCards() ).toHaveLength( 0 );
		expect( getNotices()[ 0 ] ).toHaveTextContent(
			'Settings saved. 1 incomplete rule was removed.'
		);
		expect(
			screen.getByRole( 'checkbox', { name: 'Enable random content redirects' } )
		).not.toBeChecked();
	} );

	it( 'shows the error of a failed request, and keeps the changes', async () => {
		const { user } = renderSettingsScreen( { rules: [ RULES.meta ] } );

		await user.type( screen.getByRole( 'textbox', { name: 'Value' } ), 'dish' );

		apiFetch.mockRejectedValueOnce( {
			code: 'rest_invalid_param',
			message: 'Invalid parameter(s): gdnpd_rules',
		} );

		await user.click( saveButton() );
		await waitFor( () => expect( getNotices() ).toHaveLength( 1 ) );

		expect( getNotices()[ 0 ] ).toHaveClass( 'is-error' );
		expect( getNotices()[ 0 ] ).toHaveTextContent( 'Invalid parameter(s): gdnpd_rules' );
		expect( screen.getByRole( 'textbox', { name: 'Value' } ).value ).toBe( 'reddish' );
		expect( saveButton() ).toBeEnabled();
		expect( window.scrollTo ).toHaveBeenCalledWith( { top: 0, behavior: 'smooth' } );
	} );

	it.each( [
		[ 'nothing', undefined ],
		[ 'null', null ],
		[ 'an error without a message', { code: 'fetch_error' } ],
	] )(
		'shows a generic error when the request fails with %s',
		async ( name, error ) => {
			const { user } = renderSettingsScreen();

			apiFetch.mockRejectedValueOnce( error );

			await user.click( saveButton() );
			await waitFor( () => expect( getNotices() ).toHaveLength( 1 ) );

			expect( getNotices()[ 0 ] ).toHaveClass( 'is-error' );
			expect( getNotices()[ 0 ] ).toHaveTextContent( 'The settings could not be saved.' );
		}
	);

	it( 'can not be started again while the settings are being saved', async () => {
		const { user } = renderSettingsScreen();
		const request = createDeferred();

		apiFetch.mockReturnValueOnce( request.promise );

		await user.click( saveButton() );

		expect( saveButton() ).toBeDisabled();
		expect( saveButton() ).toHaveClass( 'is-busy' );

		await user.click( saveButton() );

		expect( apiFetch ).toHaveBeenCalledTimes( 1 );
		expect( getNotices() ).toHaveLength( 0 );
		expect( window.scrollTo ).not.toHaveBeenCalled();

		request.resolve( { gdnpd_enabled: true, gdnpd_rules: [] } );

		await waitFor( () => expect( saveButton() ).toBeEnabled() );

		expect( saveButton() ).not.toHaveClass( 'is-busy' );
		expect( getNotices() ).toHaveLength( 1 );
	} );

	it( 'removes the previous notice while saving again', async () => {
		const { user } = renderSettingsScreen();

		apiFetch.mockRejectedValueOnce( { message: 'Offline.' } );

		await user.click( saveButton() );
		await waitFor( () => expect( getNotices() ).toHaveLength( 1 ) );

		const request = createDeferred();

		apiFetch.mockReturnValueOnce( request.promise );

		await user.click( saveButton() );

		expect( getNotices() ).toHaveLength( 0 );

		request.resolve( { gdnpd_enabled: true, gdnpd_rules: [] } );

		await waitFor( () => expect( getNotices() ).toHaveLength( 1 ) );

		expect( getNotices()[ 0 ] ).toHaveTextContent( 'Settings saved.' );
	} );

	it( 'lets the notice be dismissed', async () => {
		const { user } = renderSettingsScreen();

		await save( user );
		await user.click(
			within( getNotices()[ 0 ] ).getByRole( 'button', { name: 'Close' } )
		);

		expect( getNotices() ).toHaveLength( 0 );
	} );
} );
