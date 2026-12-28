/*
 | Targeted build of one screen bundle, with the same Mix settings as webpack.mix.js.
 | A full build compiles 22 bundles and the Tailwind CSS; a fix in one screen only needs
 | its own bundle. No shared chunks are emitted into public/js, so other bundles are untouched.
 |
 |   MIX_BUNDLE=portal/apps NODE_ENV=production MIX_FILE=webpack.bundle.mix.js \
 |     node node_modules/webpack/bin/webpack.js --mode=production \
 |     --config=node_modules/laravel-mix/setup/webpack.config.js
 */
const mix = require('laravel-mix');

const bundle = process.env.MIX_BUNDLE;

if (! /^[a-z-]+\/[a-z-]+$/.test(bundle || '')) {
    throw new Error('Set MIX_BUNDLE, e.g. MIX_BUNDLE=portal/apps');
}

mix
    .setPublicPath('public/')
    .webpackConfig({
        output: {
            publicPath: 'public/js/',
            filename: '[name].js',
            chunkFilename: '[name].js',
        },
    })
    .options({
        terser: {
            extractComments: false,
        },
        manifest: false,
    })
    .js(`resources/assets/js/views/${bundle}.js`, `public/js/${bundle}.min.js`)
    .vue();
