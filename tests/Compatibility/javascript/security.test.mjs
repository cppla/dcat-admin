import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {fileURLToPath} from 'node:url';
import {buildSync} from 'esbuild';
import {runInNewContext} from 'node:vm';
import {JSDOM} from 'jsdom';
import jquery from 'jquery';

const root = fileURLToPath(new URL('../../../', import.meta.url));
const {window} = new JSDOM('<body><div id="wrapper"><ul id="files"></ul></div></body>', {url: 'https://example.test/'});
const $ = jquery(window);
const downloads = [];
window.open = url => downloads.push(url);
const sandbox = {
    window, document: window.document, Image: window.Image, jQuery: $, $, console,
    setTimeout() {}, clearTimeout() {},
    Dcat: {helpers: {previewImage() {}, random: () => 'fixture', len: value => Object.keys(value).length}, Translator: () => ({trans: key => key}), error() {}},
    WebUploader: {formatSize: size => `${size} bytes`, create: () => ({})},
};
window.Dcat = sandbox.Dcat;
function loadModule(path) {
    const compiled = buildSync({entryPoints: [root + path], bundle: true, write: false, platform: 'node', format: 'cjs'});
    const module = {exports: {}};
    runInNewContext(compiled.outputFiles[0].text, {...sandbox, module, exports: module.exports});
    return module.exports;
}
const {default: AddUploadedFile} = loadModule('resources/assets/dcat/extra/Upload/AddUploadedFile.js');
const {default: AddFile} = loadModule('resources/assets/dcat/extra/Upload/AddFile.js');
const safe = loadModule('resources/assets/dcat/extra/Upload/SafeMarkup.js');
function parent(isImage) {
    $('#files').empty();
    return {
        options: {sortable: true, downloadable: true, removable: true, disabled: false},
        isImage: () => isImage,
        $wrapper: $('#wrapper'), $files: $('#files'),
        formFiles: {}, percentages: {},
        input: {add() {}, delete() {}},
        helper: {orderFiles() {}},
        getFileViewSelector: id => `file-${id}`,
        lang: {trans: key => key},
    };
}
function assertNoExecutableMarkup() {
    assert.equal(documentCount('script,[onerror],[onload],[onmouseover]'), 0);
    for (const element of window.document.querySelectorAll('[href],[src]')) {
        assert.doesNotMatch(element.getAttribute('href') || element.getAttribute('src') || '', /^\s*(javascript|vbscript|data:text\/html):/i);
    }
}
function documentCount(selector) { return window.document.querySelectorAll(selector).length; }
const marker = `<img src=x onerror="alert(1)">`;
const file = {
    serverPath: marker + "' title='extra",
    serverId: "fixture' onmouseover='alert(1)",
    serverUrl: "https://example.test/a.png' onerror='alert(1)",
};
for (const image of [true, false]) {
    const owner = parent(image);
    new AddUploadedFile(owner).render(file);
    assertNoExecutableMarkup();
    assert.equal($('#files li').attr('title'), file.serverPath);
    assert.ok($('#files .title').first().text().includes(file.serverPath));
    assert.equal(owner.formFiles[file.serverId], file);
}
for (const scheme of ['javascript:alert(1)', 'java\nscript:alert(1)', 'data:text/html,<script>alert(1)</script>']) {
    const owner = parent(false);
    new AddUploadedFile(owner).render({...file, serverUrl: scheme});
    $('#files [data-file-act="download"]').trigger('click');
    assert.equal(downloads.at(-1), '#');
    assertNoExecutableMarkup();
}
for (const image of [true, false]) {
    const owner = parent(image);
    const add = new AddFile(owner);
    add.showImage = () => {};
    add.render({
        name: marker, id: 'fixture" onmouseover="alert(1)', ext: 'png', size: 123,
        getStatus: () => 'queued', on() {},
    });
    assertNoExecutableMarkup();
    assert.equal($('#files li').attr('title'), marker);
    assert.ok($('#files .title').first().text().includes(marker));
}
assert.equal(safe.safeImageUrl('data:image/png;base64,aGVsbG8='), 'data:image/png;base64,aGVsbG8=');
assert.equal(safe.safeImageUrl('data:image/svg+xml;base64,PHN2Zz4='), '');
assert.equal(safe.safeUrl('/uploads/image.png'), '/uploads/image.png');
runInNewContext(readFileSync(root + 'resources/dist/dcat/extra/upload.js', 'utf8'), sandbox);
assert.equal(typeof window.Dcat.Uploader, 'function');
for (const image of [true, false]) {
    $('#files').empty();
    const built = window.Dcat.Uploader({selector: '#wrapper', isImage: image, sortable: true, downloadable: true});
    built.$files = $('#files');
    built.$wrapper = $('#wrapper');
    built.input = {add() {}, delete() {}};
    built.addUploadedFile.render(file);
    assertNoExecutableMarkup();
    assert.equal($('#files li').attr('title'), file.serverPath);
    $('#files').empty();
    built.addFile.showImage = () => {};
    built.addFile.render({name: marker, id: 'fixture', ext: 'png', size: 1, getStatus: () => 'queued', on() {}});
    assertNoExecutableMarkup();
    assert.equal($('#files li').attr('title'), marker);
}
console.log('PASS: stored and new upload names/URLs remain data; executable download schemes blocked; generated bundle loads.');
window.close();
