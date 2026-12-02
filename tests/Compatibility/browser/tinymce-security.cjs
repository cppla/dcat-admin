#!/usr/bin/env node
'use strict';
// Local-only regression fixtures adapted from TinyMCE 8.10.0's GPLv2+ tests:
// core/.../EditorContentRetainAttributesTest.ts, UndoManagerTest.ts,
// plugins/media/.../SanitizationTest.ts at commit 38ca1054e63ee89e2887a4e38d03e22ed480eb48.
// These cases are GPLv2+; retain the upstream license/source distributed in resources/.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const http = require('node:http');
const {chromium} = require('../javascript/node_modules/playwright');
const root = path.resolve(__dirname, '../../..');
const hits = 'window.top.__securityHits++';
const cases = [
    ['data-mce-href', `<p><a href="#" data-mce-href="javascript:${hits}">safe text</a></p>`],
    ['data-mce-src', `<p><img src="/missing.png" data-mce-src="javascript:${hits}"></p>`],
    ['data-mce-style', `<p><span style="color:red" data-mce-style="background:url('javascript:${hits}')">red text</span></p>`],
    ['media-event', `<p data-mce-object="a" data-mce-p-href="#" data-mce-p-onclick="${hits}">x</p>`],
    ['media-link', `<p data-mce-object="a" data-mce-p-href="javascript:${hits}">x</p>`],
    ['media-image', `<p data-mce-object="img" data-mce-p-src="javascript:${hits}">x</p>`],
    ['media-object', `<p data-mce-object="object" data-mce-p-data="javascript:${hits}">x</p>`],
    ['media-script', `<p data-mce-object="script" data-mce-html="${hits}">x</p>`],
    ['media-video-error', `<span data-mce-object="video" data-mce-p-src="/missing.mp4" data-mce-p-onerror="${hits}">x</span>`],
    ['media-audio-error', `<span data-mce-object="audio" data-mce-p-src="/missing.mp3" data-mce-p-onerror="${hits}">x</span>`],
    ['media-image-error', `<span data-mce-object="img" data-mce-p-src="/missing.png" data-mce-p-onerror="${hits}">x</span>`],
    ['undo-bogus-comment', `<!--<br data-mce-bogus="all">><iframe onload="${hits}">->`],
    ['undo-temporary-comment', `<!--data-mce-selected="x"><iframe onload="${hits}">->`],
    ['undo-marker-comment', `<!--\uFEFF><iframe onload="${hits}">->`],
    ...['noscript', 'style', 'script', 'xmp', 'iframe', 'noembed', 'noframes'].map(tag =>
        [`undo-marker-${tag}`, `<${tag}><\uFEFF/${tag}><\uFEFFiframe onload="${hits}"></${tag}>`]),
];
const mime = {'.js':'text/javascript', '.css':'text/css', '.svg':'image/svg+xml', '.woff':'font/woff', '.woff2':'font/woff2'};
const server = http.createServer((req, res) => {
    const pathname = new URL(req.url, 'http://127.0.0.1').pathname;
    if (pathname === '/') {
        const tree = new URL(req.url, 'http://127.0.0.1').searchParams.get('tree');
        if (!['assets', 'dist'].includes(tree)) { res.writeHead(400).end(); return; }
        res.setHeader('Content-Type', 'text/html; charset=utf-8');
        res.end(`<!doctype html><html><head><meta charset="utf-8"></head><body><main id="page"><form><textarea id="body"></textarea></form></main><section id="rendered"></section>
<script src="/resources/${tree}/dcat/plugins/vendors.min.js"></script>
<script>window.Dcat={};window.__securityHits=0;</script>
<script src="/resources/${tree}/dcat/plugins/tinymce/tinymce.min.js"></script>
<script src="/resources/${tree}/dcat/extra/tinymce.js"></script>
<script>window.__ready=Dcat.initTinyMCE(document.getElementById('body'),{base_url:'/resources/${tree}/dcat/plugins/tinymce',suffix:'.min',license_key:'gpl',language:'zh-CN',plugins:'advlist autolink link image media lists preview code help fullscreen table autoresize codesample',toolbar:'undo redo | styles fontsize | image media code',convert_urls:false});</script></body></html>`);
        return;
    }
    const file = path.resolve(root, '.' + decodeURIComponent(pathname));
    if (!file.startsWith(root + path.sep + 'resources' + path.sep) || !fs.existsSync(file) || !fs.statSync(file).isFile()) { res.writeHead(404).end(); return; }
    res.setHeader('Content-Type', mime[path.extname(file)] || 'application/octet-stream');
    fs.createReadStream(file).pipe(res);
});
(async () => {
    let browser;
    const errors = [], external = [], results = [];
    try {
        await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
        const origin = `http://127.0.0.1:${server.address().port}`;
        browser = await chromium.launch({headless:true, ...(process.env.PLAYWRIGHT_CHANNEL ? {channel:process.env.PLAYWRIGHT_CHANNEL} : {})});
        const context = await browser.newContext();
        await context.route('**/*', route => {
            const url = new URL(route.request().url());
            if (url.origin !== origin) { external.push(url.origin); return route.abort(); }
            return route.continue();
        });
        for (const tree of ['assets', 'dist']) {
            const page = await context.newPage();
            page.on('pageerror', error => errors.push(error.message));
            page.on('dialog', dialog => { errors.push('Unexpected dialog'); return dialog.dismiss(); });
            await page.goto(origin + '/?tree=' + tree);
            await page.evaluate(() => window.__ready);
            const version = await page.evaluate(() => tinymce.majorVersion + '.' + tinymce.minorVersion);
            assert.equal(version, '8.11.0');
            assert.equal(await page.evaluate(() => tinymce.get('body').options.get('language')), 'zh-CN');
            assert.equal(await page.evaluate(() => typeof tinymce.get('body').plugins.media), 'object');
            for (const [name, html] of cases) {
                const result = await page.evaluate(async input => {
                    const editor = tinymce.get('body');
                    editor.setContent('<p>baseline</p>');
                    editor.undoManager.clear(); editor.undoManager.add();
                    editor.setContent(input); editor.undoManager.add();
                    const snapshots = [editor.getContent()];
                    editor.undoManager.undo(); snapshots.push(editor.getContent());
                    editor.undoManager.redo(); snapshots.push(editor.getContent());
                    // Re-parse the serialized output, as consumers do when displaying saved HTML.
                    editor.setContent(editor.getContent()); snapshots.push(editor.getContent());
                    let executable = 0;
                    for (const content of snapshots) {
                        const rendered = document.getElementById('rendered');
                        rendered.innerHTML = content;
                        executable += rendered.querySelectorAll('script, [srcdoc]').length;
                        for (const element of rendered.querySelectorAll('*')) {
                            for (const attr of element.attributes) {
                                if (/^on/i.test(attr.name) || /javascript\s*:/i.test(attr.value)) executable++;
                            }
                            for (const event of ['error', 'load', 'click']) element.dispatchEvent(new Event(event));
                        }
                    }
                    await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
                    return {executable, hits:window.__securityHits, snapshots:snapshots.length};
                }, html);
                assert.equal(result.executable, 0, `${tree}/${name}: executable serialized markup`);
                assert.equal(result.hits, 0, `${tree}/${name}: event executed`);
                assert.equal(result.snapshots, 4);
            }
            // Safe formatted content must survive; this gate is not just a strip-everything test.
            const safe = await page.evaluate(() => {
                const editor = tinymce.get('body');
                editor.setContent('<p><strong>中文 retained</strong> <a href="/safe">link</a></p>');
                return editor.getContent();
            });
            assert.match(safe, /<strong>中文 retained<\/strong>/);
            assert.match(safe, /href="\/safe"/);
            results.push({tree, version, cases:cases.length, serializedRenders:cases.length * 4, hits:0});
            await page.close();
        }
        assert.deepEqual(errors, []);
        assert.deepEqual(external, []);
        console.log(JSON.stringify({pass:true, results, pageErrors:0, externalRequests:0,
            coverage:['GHSA-q742-qvgc-gc2f attributes', 'GHSA-vg35-5wq7-3x7w enabled media', 'GHSA-v626-r774-j7f8 undo/redo patterns'],
            excluded:['protect and noneditable_regexp are not configured', 'autosave plugin is not enabled', 'production services']}, null, 2));
    } finally {
        if (browser) await browser.close();
        await new Promise(resolve => server.close(resolve));
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
