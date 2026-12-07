const defaultConfig = require( '@wordpress/scripts/config/jest-unit.config' );

const transform = defaultConfig.transform ?? {
	'\\.[jt]sx?$': require.resolve( 'babel-jest' ),
};

module.exports = {
	...defaultConfig,
	testMatch: [ '<rootDir>/tests/js/**/*.test.js' ],
	setupFilesAfterEnv: [ '<rootDir>/tests/js/setup.js' ],
	transform: {
		...transform,
		// Some dependencies of @wordpress/components are only published as ES modules.
		'\\.mjs$': Object.values( transform )[ 0 ],
	},
	transformIgnorePatterns: [ '/node_modules/(?!(uuid)/|.*\\.mjs$)' ],
	collectCoverageFrom: [ 'src/**/*.js' ],
	coverageDirectory: 'coverage/js',
	coverageReporters: [ 'text', 'lcov' ],
	coverageThreshold: {
		global: {
			branches: 100,
			functions: 100,
			lines: 100,
			statements: 100,
		},
	},
};
