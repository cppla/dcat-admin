import {build} from 'esbuild';
import {fileURLToPath} from 'node:url';
import {readFileSync, writeFileSync, cpSync, rmSync, readdirSync} from 'node:fs';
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

// Keep both lazy-loaded and standalone Moment copies on the same official release.
const momentHashes = {
    'moment.min.js': 'c111ad2e4447c253765e679bb4a40ba91a3e23d80b4b69d603a0fd25164cb9de',
    'moment-with-locales.min.js': '49dcd7447ac5c61b53b68d352ac218cd2ab6a7bfa520a399f1a2c4161721cfb5',
    'locales.min.js': '832afaf2d46001132ae705a481fd21f81d33e49479d62243daa70bcb1662d8b7',
};
for (const [name, hash] of Object.entries(momentHashes)) {
    const contents = readFileSync(root + 'resources/assets/dcat/plugins/moment/' + name);
    assert.equal(createHash('sha256').update(contents).digest('hex'), hash);
    writeFileSync(root + 'resources/dist/dcat/plugins/moment/' + name, contents);
}
writeFileSync(root + 'resources/dist/dcat/plugins/moment/LICENSE',
    readFileSync(root + 'resources/assets/dcat/plugins/moment/LICENSE'));

// TinyMCE is an unmodified official distribution, with a complete source archive.
// Recreate the destination so removed upstream plugins cannot survive an upgrade.
const tinySource = root + 'resources/assets/dcat/plugins/tinymce';
const tinyManifest = JSON.parse(readFileSync(tinySource + '/MANIFEST.sha256.json', 'utf8'));
function filesUnder(path, prefix = '') {
    return readdirSync(path, {withFileTypes: true}).flatMap(entry =>
        entry.isDirectory() ? filesUnder(path + '/' + entry.name, prefix + entry.name + '/') : [prefix + entry.name]);
}
assert.deepEqual(filesUnder(tinySource).filter(name => name !== 'MANIFEST.sha256.json').sort(), Object.keys(tinyManifest).sort());
for (const [name, hash] of Object.entries(tinyManifest)) {
    assert.equal(createHash('sha256').update(readFileSync(tinySource + '/' + name)).digest('hex'), hash, name);
}
rmSync(root + 'resources/dist/dcat/plugins/tinymce', {recursive: true, force: true});
cpSync(tinySource, root + 'resources/dist/dcat/plugins/tinymce', {recursive: true});
await build({
    absWorkingDir: root,
    entryPoints: ['resources/assets/dcat/extra/tinymce.js'],
    outfile: 'resources/dist/dcat/extra/tinymce.js',
    bundle: true, minify: true, format: 'iife', target: ['es2017'], legalComments: 'inline',
});
