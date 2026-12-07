import esbuild from 'esbuild';

/**
 * nft-core's module asset registry links view/frontend/web/css/module.css and nft.css as is, with no
 * minification step, so the minified output is COMMITTED. Edit css/*.css, then `npm run build`.
 */
await esbuild.build({
    entryPoints: ['css/module.css', 'css/nft.css'],
    outdir: '../view/frontend/web/css',
    minify: true,
    legalComments: 'none',
    logLevel: 'info',
});
