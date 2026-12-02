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

// Exercise the drag-enter decision and the queue used by both drop and picker.
{
    const dom = new JSDOM('<div id="upload"><div class="web-uploader"><div class="queueList"></div></div></div>', {
        url: 'https://example.test/', runScripts: 'outside-only',
    });
    const browser = dom.window;
    browser.Dcat = {helpers: {random: () => 'test', len: value => Object.keys(value).length},
        Translator: () => ({trans: key => key}), error() {}};
    for (const asset of ['plugins/vendors.min.js', 'plugins/webuploader/webuploader.min.js', 'extra/upload.js']) {
        browser.eval(readFileSync(root + 'resources/dist/dcat/' + asset, 'utf8'));
    }
    async function createUploader(accept) {
        const field = browser.Dcat.Uploader({selector: '#upload', upload: {accept, runtimeOrder: 'html5', formData: {}}});
        field.build();
        await new Promise(resolve => field.uploader.once('ready', resolve));
        return field.uploader;
    }
    const item = type => ({kind: 'file', type});
    const text = await createUploader({extensions: 'txt'});
    assert.ok(text.trigger('dndAccept', [item('text/plain')]));
    assert.ok(text.trigger('dndAccept', [item('')]));
    const errors = [];
    text.on('error', code => errors.push(code));
    // Observe the real queue without rendering its thumbnail and status controls.
    text.onFileQueued = () => {};
    text.addFiles([
        new browser.File(['one'], 'other.png', {type: 'image/png'}),
        new browser.File(['two'], 'codes.TXT', {type: ''}),
        new browser.File(['three'], 'more.txt', {type: 'text/plain'}),
    ]);
    assert.deepEqual(Array.from(text.getFiles(), file => file.name), ['codes.TXT', 'more.txt']);
    assert.deepEqual(errors, ['Q_TYPE_DENIED']);
    const image = await createUploader({mimeTypes: 'image/*'});
    assert.equal(image.trigger('dndAccept', [item('text/plain')]), false);
    assert.ok(image.trigger('dndAccept', [item('text/plain'), item('image/png')]));
    assert.ok(image.trigger('dndAccept', [item('application/octet-stream')]));
    assert.ok(image.trigger('dndAccept', [item('')]));
    assert.ok(image.trigger('dndAccept', []));
    const imageErrors = [];
    image.on('error', (code, file) => imageErrors.push([code, file.name]));
    image.onFileQueued = () => {};
    image.addFiles([
        new browser.File(['text'], 'note.txt', {type: 'text/plain'}),
        new browser.File(['image'], 'photo.png', {type: 'image/png'}),
        new browser.File(['unknown'], 'untyped.test', {type: ''}),
    ]);
    assert.deepEqual(Array.from(image.getFiles(), file => file.name), ['photo.png', 'untyped.test']);
    assert.deepEqual(imageErrors, [['Q_TYPE_DENIED', 'note.txt']]);
    dom.window.close();
}
console.log('PASS: uploader accepts TXT drops and defers unknown types to the configured file checks');

// Exercise the actual maintained vendor bundle, not the npm test helper alone.
for (const asset of ['resources/assets/dcat/plugins/vendors.min.js', 'resources/dist/dcat/plugins/vendors.min.js']) {
    const dom = new JSDOM('<body><div id="payload"></div><div id="modal" class="modal"><div class="modal-dialog"><div class="modal-content">test</div></div></div></body>',
        {url: 'https://example.test/', runScripts: 'dangerously'});
    dom.window.eval(readFileSync(root + asset, 'utf8'));
    const jq = dom.window.jQuery;
    assert.equal(jq.fn.jquery, '3.8.0');
    for (const html of [
        '<style><style /><img src=x onerror="window.securityHit=true">',
        '<img alt="<x" title="/><img src=x onerror=window.securityHit=true>">',
        '<option><style></option></select><img src=x onerror="window.securityHit=true"></style>',
    ]) {
        jq('#payload').html(html);
        assert.equal(dom.window.document.querySelectorAll('#payload [onerror]').length, 0);
        assert.equal(dom.window.securityHit, undefined);
    }
    jq.extend(true, {}, JSON.parse('{"__proto__":{"securityPolluted":true}}'));
    assert.equal(dom.window.Object.prototype.securityPolluted, undefined);
    jq('#modal').modal('show');
    assert.ok(jq('#modal').hasClass('show'));
    jq('#modal').modal('hide');
    assert.ok(!jq('#modal').hasClass('show'));
    dom.window.close();
}
console.log('PASS actual source/published vendor DOM: jQuery 3.8.0, inert CVE payloads, prototype protection and Bootstrap modal');

for (const tree of ['assets', 'dist']) {
    const dom = new JSDOM('<body><div style="position:relative"><input id="date"></div></body>',
        {url: 'https://example.test/', runScripts: 'dangerously'});
    for (const asset of ['vendors.min.js', 'moment/moment-with-locales.min.js', 'bootstrap-datetimepicker/bootstrap-datetimepicker.min.js']) {
        dom.window.eval(readFileSync(root + `resources/${tree}/dcat/plugins/${asset}`, 'utf8'));
    }
    const moment = dom.window.moment, jq = dom.window.jQuery;
    assert.equal(moment.version, '2.31.0');
    assert.equal(moment('2026-10-22').locale('zh-cn').format('MMMM'), '十月');
    const started = performance.now();
    assert.equal(moment('('.repeat(20000), moment.RFC_2822, true).isValid(), false);
    assert(performance.now() - started < 1000);
    jq('#date').datetimepicker({format: 'YYYY-MM-DD HH:mm:ss', locale: 'zh-cn', useCurrent: false});
    const picker = jq('#date').data('DateTimePicker');
    picker.date('2026-10-22 12:34:56');
    assert.equal(jq('#date').val(), '2026-10-22 12:34:56');
    picker.show();
    assert.equal(dom.window.document.querySelectorAll('.bootstrap-datetimepicker-widget').length, 1);
    picker.hide();
    picker.destroy();
    assert.equal(jq('#date').data('DateTimePicker'), undefined);
    dom.window.close();
}
console.log('PASS actual source/published Moment 2.31.0: locales, bounded invalid parsing, datepicker set/show/hide/destroy');

// Exercise source and generated lifecycle adapters with real DOM/form/PJAX events.
// The application browser suite separately runs the complete TinyMCE iframe UI.
for (const tree of ['assets', 'dist']) {
    const dom = new JSDOM('<body><main id="page"><form><textarea id="body"></textarea></form></main><aside id="other"></aside></body>',
        {url: 'https://example.test/', runScripts: 'dangerously'});
    const jq = jquery(dom.window);
    dom.window.jQuery = jq;
    dom.window.Dcat = {};
    const instances = new Map();
    let lastOptions, setupCount = 0, initCount = 0;
    dom.window.tinymce = {
        get: id => instances.get(id),
        init(options) {
            lastOptions = options;
            const events = new Map();
            const editor = {
                initialized: true, removed: false, content: '', saves: 0,
                on(names, callback) { for (const name of names.split(' ')) { events.set(name, [...(events.get(name) || []), callback]); } },
                fire(name) { for (const callback of events.get(name) || []) callback(); },
                save() { this.saves++; options.target.value = this.content; },
                remove() { this.removed = true; this.fire('remove'); instances.delete(options.target.id); },
            };
            instances.set(options.target.id, editor);
            options.setup(editor);
            options.init_instance_callback(editor);
            return Promise.resolve([editor]);
        },
    };
    dom.window.eval(readFileSync(root + `resources/${tree}/dcat/extra/tinymce.js`, 'utf8'));
    const element = dom.window.document.getElementById('body');
    const [editor] = await dom.window.Dcat.initTinyMCE(element, {
        selector: '#ignored', setup: () => setupCount++, init_instance_callback: () => initCount++,
    });
    assert.equal(lastOptions.target, element);
    assert.equal(lastOptions.selector, undefined);
    assert.equal(setupCount, 1);
    assert.equal(initCount, 1);
    editor.content = '<p>中文 retained without a blur</p>';
    editor.fire('input');
    assert.equal(element.value, editor.content);
    editor.content = '<p>programmatic content before serialize</p>';
    jq('form').trigger('form-pre-serialize');
    assert.equal(element.value, editor.content);
    const beforeRemove = editor.saves;
    jq('#other').trigger('pjax:beforeReplace');
    assert.equal(editor.removed, false);
    jq('#page').trigger('pjax:beforeReplace');
    assert.equal(editor.removed, true);
    jq('form').trigger('form-pre-serialize');
    assert.equal(editor.saves, beforeRemove);
    const [replacement] = await dom.window.Dcat.initTinyMCE(element, {});
    const [next] = await dom.window.Dcat.initTinyMCE(element, {});
    assert.equal(replacement.removed, true);
    element.remove();
    lastOptions.init_instance_callback(next);
    assert.equal(next.removed, true);
    assert.equal(instances.size, 0);
    dom.window.close();
}
console.log('PASS TinyMCE adapter source/dist: typed content, serialization, callbacks, PJAX scoping, re-entry and late initialization cleanup');
