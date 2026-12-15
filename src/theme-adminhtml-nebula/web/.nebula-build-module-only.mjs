// Untracked helper: build ONLY the EmailTemplateEditor module bundles (JS + CSS)
// into the module's web/, mirroring build.mjs's module options. Does NOT touch
// the theme js/dist or Tailwind app.css. Lives in web/ so ESM resolves esbuild.
import { build } from 'esbuild';
import { join } from 'node:path';

const web = '/home/jakub/qoliber-extensions/nebula-admin-theme/m2-nebula/design/adminhtml/Nebula/backend/web';
const moduleWeb = '/home/jakub/qoliber-extensions/nebula-admin-theme/m2-nebula/code/Nebula/EmailTemplateEditor/view/adminhtml/web';

const moduleJsOptions = {
    bundle: true, format: 'iife', target: ['es2022'], platform: 'browser',
    minify: false, sourcemap: false, logLevel: 'info', legalComments: 'none',
    charset: 'utf8', treeShaking: true,
};
const moduleCssOptions = {
    bundle: true, minify: false, sourcemap: false, logLevel: 'info',
    legalComments: 'none', charset: 'utf8', loader: { '.css': 'css' },
};

await Promise.all([
    build({ ...moduleJsOptions, entryPoints: [join(web, 'ts/pages/email-builder.ts')], outfile: join(moduleWeb, 'js', 'email-builder.js') }),
    build({ ...moduleCssOptions, entryPoints: [join(web, 'css/email-builder.css')], outfile: join(moduleWeb, 'css', 'email-builder.css') }),
]);
console.log('[nebula] built module email-builder.js + email-builder.css only');
