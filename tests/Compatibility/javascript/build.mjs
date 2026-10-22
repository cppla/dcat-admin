import {build} from 'esbuild';
import {fileURLToPath} from 'node:url';

const root = fileURLToPath(new URL('../../../', import.meta.url));
await build({
    absWorkingDir: root,
    entryPoints: ['resources/assets/dcat/extra/upload.js'],
    outfile: 'resources/dist/dcat/extra/upload.js',
    bundle: true,
    minify: true,
    format: 'iife',
    target: ['es2017'],
    sourcemap: 'external',
    legalComments: 'inline',
});
