import {build} from 'esbuild';
import {fileURLToPath} from 'node:url';
import {readFileSync, writeFileSync} from 'node:fs';
import {createHash} from 'node:crypto';
import assert from 'node:assert/strict';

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

// The legacy plugin bundle is copied by webpack.mix.js. Build both its source
// and published copy deterministically, with one maintained jQuery instance.
const jquery = readFileSync(root + 'resources/assets/dcat/vendor/jquery-3.7.1.min.js');
assert.equal(createHash('sha256').update(jquery).digest('hex'),
    'fc9a93dd241f6b045cbff0481cf4e1901becd0e12fb45166a8f17f95823f0b1a');
const plugins = readFileSync(root + 'resources/assets/dcat/vendor/plugins-without-jquery.js');
const bundle = Buffer.concat([jquery, Buffer.from('\n;\n'), plugins]);
for (const target of ['resources/assets/dcat/plugins/vendors.min.js', 'resources/dist/dcat/plugins/vendors.min.js']) {
    writeFileSync(root + target, bundle);
}
