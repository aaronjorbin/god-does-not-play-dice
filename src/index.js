import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	ComboboxControl,
	DropdownMenu,
	ExternalLink,
	Flex,
	FlexItem,
	Notice,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import {
	createInterpolateElement,
	createRoot,
	useEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __, _n, sprintf } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';

import './style.css';

const data = window.gdnpdData;

const RULE_TYPES = [
	{ type: 'taxonomy', title: __( 'Taxonomy terms', 'god-does-not-play-dice' ) },
	{ type: 'post_type', title: __( 'Post type', 'god-does-not-play-dice' ) },
	{ type: 'post', title: __( 'Individual posts', 'god-does-not-play-dice' ) },
	{ type: 'author', title: __( 'Author', 'god-does-not-play-dice' ) },
	{ type: 'date', title: __( 'Publish date', 'god-does-not-play-dice' ) },
	{ type: 'meta', title: __( 'Custom field', 'god-does-not-play-dice' ) },
];

const DATE_KINDS = [
	{ value: 'specific', label: __( 'A specific date', 'god-does-not-play-dice' ) },
	{ value: 'relative', label: __( 'Relative to today', 'god-does-not-play-dice' ) },
];

const DATE_OPERATORS = {
	specific: [
		{ value: 'before', label: __( 'before', 'god-does-not-play-dice' ) },
		{ value: 'on_or_after', label: __( 'on or after', 'god-does-not-play-dice' ) },
		{ value: 'between', label: __( 'between', 'god-does-not-play-dice' ) },
	],
	relative: [
		{ value: 'within_last', label: __( 'in the last', 'god-does-not-play-dice' ) },
		{ value: 'older_than', label: __( 'more than', 'god-does-not-play-dice' ) },
	],
};

const DATE_UNITS = [
	{ value: 'day', label: __( 'days', 'god-does-not-play-dice' ) },
	{ value: 'week', label: __( 'weeks', 'god-does-not-play-dice' ) },
	{ value: 'month', label: __( 'months', 'god-does-not-play-dice' ) },
	{ value: 'year', label: __( 'years', 'god-does-not-play-dice' ) },
];

const DATE_UNITS_AGO = [
	{ value: 'day', label: __( 'days ago', 'god-does-not-play-dice' ) },
	{ value: 'week', label: __( 'weeks ago', 'god-does-not-play-dice' ) },
	{ value: 'month', label: __( 'months ago', 'god-does-not-play-dice' ) },
	{ value: 'year', label: __( 'years ago', 'god-does-not-play-dice' ) },
];

const META_COMPARES = [
	{ value: '=', label: __( 'is', 'god-does-not-play-dice' ) },
	{ value: '!=', label: __( 'is not', 'god-does-not-play-dice' ) },
	{ value: '>', label: __( 'is greater than', 'god-does-not-play-dice' ) },
	{ value: '>=', label: __( 'is at least', 'god-does-not-play-dice' ) },
	{ value: '<', label: __( 'is less than', 'god-does-not-play-dice' ) },
	{ value: '<=', label: __( 'is at most', 'god-does-not-play-dice' ) },
	{ value: 'LIKE', label: __( 'contains', 'god-does-not-play-dice' ) },
	{ value: 'NOT LIKE', label: __( 'does not contain', 'god-does-not-play-dice' ) },
	{ value: 'EXISTS', label: __( 'exists', 'god-does-not-play-dice' ) },
	{ value: 'NOT EXISTS', label: __( 'does not exist', 'god-does-not-play-dice' ) },
];

const MODES = [
	{ value: 'exclude', label: __( 'Exclude', 'god-does-not-play-dice' ) },
	{ value: 'include', label: __( 'Only include', 'god-does-not-play-dice' ) },
];

const isRelative = ( operator ) =>
	operator === 'within_last' || operator === 'older_than';

const hasNoValue = ( compare ) =>
	compare === 'EXISTS' || compare === 'NOT EXISTS';

function createRule( type ) {
	const rule = {
		id: Math.random().toString( 36 ).slice( 2, 12 ),
		type,
		mode: 'exclude',
	};

	switch ( type ) {
		case 'taxonomy':
			return {
				...rule,
				taxonomy: data.taxonomies[ 0 ]?.slug ?? 'category',
				terms: [],
			};
		case 'post_type':
			return { ...rule, post_types: [] };
		case 'post':
			return { ...rule, posts: [] };
		case 'author':
			return { ...rule, authors: [] };
		case 'date':
			return {
				...rule,
				operator: 'before',
				date: '',
				date_end: '',
				amount: 30,
				unit: 'day',
			};
		default:
			return { ...rule, key: '', compare: '=', value: '' };
	}
}

// Whether the rule has everything it needs. The server removes the rules that do not.
function isComplete( rule ) {
	switch ( rule.type ) {
		case 'taxonomy':
			return rule.terms?.length > 0;
		case 'post_type':
			return rule.post_types?.length > 0;
		case 'post':
			return rule.posts?.length > 0;
		case 'author':
			return rule.authors?.length > 0;
		case 'date':
			if ( isRelative( rule.operator ) ) {
				return Number( rule.amount ) >= 1;
			}
			return (
				!! rule.date && ( rule.operator !== 'between' || !! rule.date_end )
			);
		default:
			return (
				!! rule.key?.trim() &&
				( hasNoValue( rule.compare ) || rule.value !== '' )
			);
	}
}

const search = {
	posts: ( term ) =>
		apiFetch( {
			path: addQueryArgs( '/wp/v2/search', {
				search: term,
				type: 'post',
				per_page: 20,
				_fields: 'id,title',
			} ),
		} ).then( ( results ) =>
			results.map( ( { id, title } ) => ( {
				id,
				label:
					decodeEntities( title ) ||
					__( '(no title)', 'god-does-not-play-dice' ),
			} ) )
		),
	terms: ( term, taxonomy ) =>
		apiFetch( {
			path: addQueryArgs( '/wp/v2/search', {
				search: term,
				type: 'term',
				subtype: taxonomy,
				per_page: 20,
				_fields: 'id,title',
			} ),
		} ).then( ( results ) =>
			results.map( ( { id, title } ) => ( {
				id,
				label: decodeEntities( title ),
			} ) )
		),
	users: ( term ) =>
		apiFetch( {
			path: addQueryArgs( '/wp/v2/users', {
				search: term,
				per_page: 20,
				_fields: 'id,name',
			} ),
		} ).then( ( results ) =>
			results.map( ( { id, name } ) => ( { id, label: name } ) )
		),
};

/**
 * Searches for items and lists those selected.
 *
 * @param {Object}   props
 * @param {string}   props.label    Label of the search field.
 * @param {number[]} props.ids      Selected IDs.
 * @param {Function} props.onChange Receives the selected IDs.
 * @param {Function} props.onSearch Receives a search term, returns a promise of `{ id, label }` items.
 * @param {Object}   props.labels   Known labels, keyed by ID.
 * @param {Function} props.onLabel  Receives the ID and label of an item when it is selected.
 */
function ItemPicker( { label, ids, onChange, onSearch, labels, onLabel } ) {
	const [ results, setResults ] = useState( [] );
	const timer = useRef();
	const request = useRef( 0 );

	useEffect( () => () => clearTimeout( timer.current ), [] );

	const onFilter = ( input ) => {
		clearTimeout( timer.current );
		const current = ++request.current;

		if ( ! input.trim() ) {
			setResults( [] );
			return;
		}

		timer.current = setTimeout( () => {
			onSearch( input )
				.then( ( items ) => {
					if ( current === request.current ) {
						setResults( items );
					}
				} )
				.catch( () => {} );
		}, 250 );
	};

	const options = results
		.filter( ( item ) => ! ids.includes( item.id ) )
		.map( ( item ) => ( { value: String( item.id ), label: item.label } ) );

	return (
		<div>
			<ComboboxControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ label }
				placeholder={ __( 'Type to search…', 'god-does-not-play-dice' ) }
				value={ null }
				options={ options }
				onFilterValueChange={ onFilter }
				onChange={ ( value ) => {
					const item = results.find(
						( result ) => String( result.id ) === value
					);

					if ( item ) {
						onLabel( item.id, item.label );
						onChange( [ ...ids, item.id ] );
					}
				} }
			/>
			{ ids.length > 0 && (
				<ul className="gdnpd-picked">
					{ ids.map( ( id ) => {
						const name = labels[ id ] ?? `#${ id }`;

						return (
							<li key={ id }>
								{ name }
								<Button
									size="small"
									icon="no-alt"
									label={ sprintf(
										/* translators: %s: Name of the item. */
										__( 'Remove %s', 'god-does-not-play-dice' ),
										name
									) }
									onClick={ () =>
										onChange( ids.filter( ( other ) => other !== id ) )
									}
								/>
							</li>
						);
					} ) }
				</ul>
			) }
		</div>
	);
}

function RuleFields( { rule, onChange, labels, onLabel } ) {
	switch ( rule.type ) {
		case 'taxonomy':
			return (
				<div className="gdnpd-rule__stack">
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Taxonomy', 'god-does-not-play-dice' ) }
						value={ rule.taxonomy }
						options={ data.taxonomies.map( ( { slug, label } ) => ( {
							value: slug,
							label,
						} ) ) }
						onChange={ ( taxonomy ) => onChange( { taxonomy, terms: [] } ) }
					/>
					<ItemPicker
						key={ rule.taxonomy }
						label={ __( 'Posts in any of these terms', 'god-does-not-play-dice' ) }
						ids={ rule.terms }
						onChange={ ( terms ) => onChange( { terms } ) }
						onSearch={ ( term ) => search.terms( term, rule.taxonomy ) }
						labels={ labels.terms }
						onLabel={ ( id, name ) => onLabel( 'terms', id, name ) }
					/>
				</div>
			);

		case 'post_type':
			return (
				<fieldset className="gdnpd-rule__stack">
					<legend className="screen-reader-text">
						{ __( 'Post types', 'god-does-not-play-dice' ) }
					</legend>
					{ data.postTypes.map( ( { slug, label } ) => (
						<CheckboxControl
							key={ slug }
							__nextHasNoMarginBottom
							label={ label }
							checked={ rule.post_types.includes( slug ) }
							onChange={ ( checked ) =>
								onChange( {
									post_types: checked
										? [ ...rule.post_types, slug ]
										: rule.post_types.filter(
												( other ) => other !== slug
										  ),
								} )
							}
						/>
					) ) }
				</fieldset>
			);

		case 'post':
			return (
				<ItemPicker
					label={ __( 'These posts', 'god-does-not-play-dice' ) }
					ids={ rule.posts }
					onChange={ ( posts ) => onChange( { posts } ) }
					onSearch={ search.posts }
					labels={ labels.posts }
					onLabel={ ( id, name ) => onLabel( 'posts', id, name ) }
				/>
			);

		case 'author':
			return (
				<ItemPicker
					label={ __( 'Posts by any of these authors', 'god-does-not-play-dice' ) }
					ids={ rule.authors }
					onChange={ ( authors ) => onChange( { authors } ) }
					onSearch={ search.users }
					labels={ labels.users }
					onLabel={ ( id, name ) => onLabel( 'users', id, name ) }
				/>
			);

		case 'date':
			return (
				<div className="gdnpd-rule__inline">
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Compare to', 'god-does-not-play-dice' ) }
						value={ isRelative( rule.operator ) ? 'relative' : 'specific' }
						options={ DATE_KINDS }
						onChange={ ( kind ) =>
							onChange( {
								operator: DATE_OPERATORS[ kind ][ 0 ].value,
								amount: rule.amount || 30,
								unit: rule.unit || 'day',
							} )
						}
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Posts published', 'god-does-not-play-dice' ) }
						value={ rule.operator }
						options={
							DATE_OPERATORS[
								isRelative( rule.operator ) ? 'relative' : 'specific'
							]
						}
						onChange={ ( operator ) => onChange( { operator } ) }
					/>
					{ isRelative( rule.operator ) ? (
						<>
							<TextControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								type="number"
								min={ 1 }
								label={ __( 'Amount', 'god-does-not-play-dice' ) }
								value={ rule.amount ?? '' }
								onChange={ ( amount ) =>
									onChange( {
										amount: amount === '' ? '' : parseInt( amount, 10 ),
									} )
								}
							/>
							<SelectControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={ __( 'Unit', 'god-does-not-play-dice' ) }
								value={ rule.unit ?? 'month' }
								options={
									rule.operator === 'older_than'
										? DATE_UNITS_AGO
										: DATE_UNITS
								}
								onChange={ ( unit ) => onChange( { unit } ) }
							/>
						</>
					) : (
						<>
							<TextControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								type="date"
								label={
									rule.operator === 'between'
										? __( 'First day', 'god-does-not-play-dice' )
										: __( 'Date', 'god-does-not-play-dice' )
								}
								value={ rule.date ?? '' }
								onChange={ ( date ) => onChange( { date } ) }
							/>
							{ rule.operator === 'between' && (
								<TextControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									type="date"
									label={ __( 'Last day', 'god-does-not-play-dice' ) }
									value={ rule.date_end ?? '' }
									onChange={ ( dateEnd ) =>
										onChange( { date_end: dateEnd } )
									}
								/>
							) }
						</>
					) }
				</div>
			);

		default:
			return (
				<div className="gdnpd-rule__inline">
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Posts where the field', 'god-does-not-play-dice' ) }
						placeholder={ __( 'meta_key', 'god-does-not-play-dice' ) }
						value={ rule.key }
						onChange={ ( key ) => onChange( { key } ) }
					/>
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Comparison', 'god-does-not-play-dice' ) }
						value={ rule.compare }
						options={ META_COMPARES }
						onChange={ ( compare ) => onChange( { compare } ) }
					/>
					{ ! hasNoValue( rule.compare ) && (
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __( 'Value', 'god-does-not-play-dice' ) }
							value={ rule.value ?? '' }
							onChange={ ( value ) => onChange( { value } ) }
						/>
					) }
				</div>
			);
	}
}

function Rule( { rule, onChange, onRemove, labels, onLabel } ) {
	const title = RULE_TYPES.find( ( { type } ) => type === rule.type )?.title;

	return (
		<Card className="gdnpd-section" size="small">
			<CardHeader>
				<h3 className="gdnpd-rule__title">{ title }</h3>
				<Button variant="tertiary" isDestructive size="small" onClick={ onRemove }>
					{ __( 'Remove rule', 'god-does-not-play-dice' ) }
				</Button>
			</CardHeader>
			<CardBody>
				<div className="gdnpd-rule__fields">
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Action', 'god-does-not-play-dice' ) }
						value={ rule.mode }
						options={ MODES }
						onChange={ ( mode ) => onChange( { mode } ) }
					/>
					<RuleFields
						rule={ rule }
						onChange={ onChange }
						labels={ labels }
						onLabel={ onLabel }
					/>
				</div>
				{ ! isComplete( rule ) && (
					<p className="gdnpd-rule__incomplete">
						{ __(
							'This rule is incomplete and will be removed when you save.',
							'god-does-not-play-dice'
						) }
					</p>
				) }
			</CardBody>
		</Card>
	);
}

function App() {
	const [ enabled, setEnabled ] = useState( data.enabled );
	const [ rules, setRules ] = useState( data.rules );
	const [ labels, setLabels ] = useState( () => ( {
		terms: { ...data.labels.terms },
		posts: { ...data.labels.posts },
		users: { ...data.labels.users },
	} ) );
	const [ isSaving, setIsSaving ] = useState( false );
	const [ notice, setNotice ] = useState( null );

	const onLabel = ( kind, id, name ) =>
		setLabels( ( current ) => ( {
			...current,
			[ kind ]: { ...current[ kind ], [ id ]: name },
		} ) );

	const updateRule = ( id, changes ) =>
		setRules( ( current ) =>
			current.map( ( rule ) =>
				rule.id === id ? { ...rule, ...changes } : rule
			)
		);

	const save = () => {
		setIsSaving( true );
		setNotice( null );

		apiFetch( {
			path: '/wp/v2/settings',
			method: 'POST',
			data: {
				gdnpd_enabled: enabled,
				gdnpd_rules: rules.map( ( rule ) => ( {
					...rule,
					amount: Number( rule.amount ) || 0,
				} ) ),
			},
		} )
			.then( ( settings ) => {
				const saved = settings.gdnpd_rules ?? [];
				const removed = rules.length - saved.length;

				setEnabled( !! settings.gdnpd_enabled );
				setRules( saved );
				setNotice( {
					status: 'success',
					message:
						removed > 0
							? sprintf(
									/* translators: %d: Number of rules. */
									_n(
										'Settings saved. %d incomplete rule was removed.',
										'Settings saved. %d incomplete rules were removed.',
										removed,
										'god-does-not-play-dice'
									),
									removed
							  )
							: __( 'Settings saved.', 'god-does-not-play-dice' ),
				} );
			} )
			.catch( ( error ) =>
				setNotice( {
					status: 'error',
					message:
						error?.message ??
						__( 'The settings could not be saved.', 'god-does-not-play-dice' ),
				} )
			)
			.finally( () => {
				setIsSaving( false );
				window.scrollTo( { top: 0, behavior: 'smooth' } );
			} );
	};

	return (
		<>
			{ notice && (
				<Notice
					className="gdnpd-section"
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }

			<p className="gdnpd-intro">
				{ createInterpolateElement(
					__(
						'Visiting <a>the random URL</a> redirects to a randomly selected post. The rules below decide which posts may be selected. A post must pass every rule.',
						'god-does-not-play-dice'
					),
					{ a: <ExternalLink href={ data.randomUrl } /> }
				) }
			</p>

			{ ! data.coreEnabled && (
				<Notice status="warning" isDismissible={ false } className="gdnpd-section">
					{ __(
						'Random content redirects are turned off by another plugin or theme, so these settings have no effect.',
						'god-does-not-play-dice'
					) }
				</Notice>
			) }

			<Card className="gdnpd-section" size="small">
				<CardBody>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Enable random content redirects', 'god-does-not-play-dice' ) }
						help={ createInterpolateElement(
							__(
								'When turned off, the random URL is no longer available. Its address can be changed on the <a>Permalinks</a> screen.',
								'god-does-not-play-dice'
							),
							// eslint-disable-next-line jsx-a11y/anchor-has-content -- The content is the translated text.
							{ a: <a href={ data.permalinksUrl } /> }
						) }
						checked={ enabled }
						onChange={ setEnabled }
					/>
				</CardBody>
			</Card>

			<h2>{ __( 'Rules', 'god-does-not-play-dice' ) }</h2>

			{ rules.length === 0 && (
				<p className="gdnpd-empty gdnpd-section">
					{ __(
						'No rules yet. Every published post without a password may be selected.',
						'god-does-not-play-dice'
					) }
				</p>
			) }

			{ rules.map( ( rule ) => (
				<Rule
					key={ rule.id }
					rule={ rule }
					labels={ labels }
					onLabel={ onLabel }
					onChange={ ( changes ) => updateRule( rule.id, changes ) }
					onRemove={ () =>
						setRules( ( current ) =>
							current.filter( ( other ) => other.id !== rule.id )
						)
					}
				/>
			) ) }

			<DropdownMenu
				icon={ null }
				text={ __( 'Add rule', 'god-does-not-play-dice' ) }
				label={ __( 'Add rule', 'god-does-not-play-dice' ) }
				toggleProps={ { variant: 'secondary', __next40pxDefaultSize: true } }
				controls={ RULE_TYPES.map( ( { type, title } ) => ( {
					title,
					onClick: () =>
						setRules( ( current ) => [ ...current, createRule( type ) ] ),
				} ) ) }
			/>

			<Flex className="gdnpd-actions" justify="flex-start" gap={ 4 }>
				<FlexItem>
					<Button
						__next40pxDefaultSize
						variant="primary"
						isBusy={ isSaving }
						disabled={ isSaving }
						onClick={ save }
					>
						{ __( 'Save Changes', 'god-does-not-play-dice' ) }
					</Button>
				</FlexItem>
			</Flex>
		</>
	);
}

createRoot( document.getElementById( 'gdnpd-root' ) ).render( <App /> );
