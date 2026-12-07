require( '@testing-library/jest-dom' );

jest.mock( '@wordpress/api-fetch', () => ( {
	__esModule: true,
	default: jest.fn(),
} ) );

/*
 * The script of the settings screen renders the screen as soon as it loads. Instead of
 * rendering it, what it would have rendered is kept, so each test can render the screen
 * anew. See `renderSettingsScreen()`.
 */
jest.mock( '@wordpress/element', () => ( {
	...jest.requireActual( '@wordpress/element' ),
	createRoot: jest.fn( ( container ) => ( {
		render: jest.fn( ( element ) => {
			globalThis.gdnpdMount = { container, element };
		} ),
	} ) ),
} ) );

// jsdom does not implement scrolling.
window.HTMLElement.prototype.scrollIntoView = jest.fn();
