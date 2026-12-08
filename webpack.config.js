/**
 * Extends the build of @wordpress/scripts to say where the source code of the built scripts is.
 */
const webpack = require( 'webpack' );
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

module.exports = {
	...defaultConfig,
	plugins: [
		...defaultConfig.plugins,
		new webpack.BannerPlugin( {
			banner: 'Source Code available at https://github.com/aaronjorbin/god-does-not-play-dice',
			test: /\.js$/,
			// Added after the scripts are minified, which would otherwise remove the comment.
			stage: webpack.Compilation.PROCESS_ASSETS_STAGE_REPORT,
		} ),
	],
};
