# TinyMCE 8.11.0 integration

This maintained fork ships the complete, unmodified official TinyMCE 8.11.0 runtime under **GPLv2 or later**, selected by the default `license_key: 'gpl'`. It contains no premium plugins. Dcat's own PHP/JavaScript adapter retains its existing license; the bundled TinyMCE code must not be described as MIT. Redistributors must retain TinyMCE's notices, license and corresponding source. See [`resources/dist/dcat/plugins/tinymce/UPSTREAM.md`](resources/dist/dcat/plugins/tinymce/UPSTREAM.md) for provenance, verified hashes and the included complete upstream source archive.

The 8.11.0 release includes DOMPurify 3.4.17. See the [TinyMCE security fixes](https://www.tiny.cloud/docs/tinymce/latest/8.11.0-release-notes/#security-fixes).

## Upgrade behavior

- Replace the entire published `dcat/plugins/tinymce` directory; copying only `tinymce.min.js` leaves incompatible plugins, themes and skins. The maintained JavaScript build performs a complete replacement from verified source assets.
- Publish the new `dcat/extra/tinymce.js` adapter too. The `@tinymce` asset group loads both core and adapter. Custom views that used `tinymce.init` directly should use `Dcat.initTinyMCE(textareaElement, options)` to participate in Dcat's form/PJAX lifecycle.
- Default toolbar controls use TinyMCE 8's `styles` and `fontsize` names. All 13 configured default plugins ship with the runtime. Removed or now-commercial TinyMCE 5 plugins are not silently retained.
- Application `zh_CN` / `zh_TW` locales map to bundled `zh-CN` / `zh-TW`. Common short-language aliases map to the corresponding community translation; unsupported application locales fall back to built-in English. `language_url()` remains available for custom translations, whose locale is converted from underscores to hyphens.
- Custom `setup` and `init_instance_callback` callbacks are preserved. Input, content changes and undo/redo synchronize the textarea. The adapter also synchronizes on jQuery Form's `form-pre-serialize`, before Dcat captures AJAX fields.
- Editors inside a PJAX replacement container are removed before replacement. Re-initializing an element removes the prior instance; late asynchronous initialization of a detached element is discarded. Other containers' editors remain active.
- The upstream security defaults for iframe sandboxing, unsafe embeds and HTML filtering remain enabled. Existing unsafe embeds can consequently render differently. Internet Explorer is not supported by TinyMCE 8. No unsafe compatibility flags are enabled to reproduce TinyMCE 5 behavior.
- Image uploads keep the established response shape and field configuration, but now require a server-issued storage context and validated image bytes. See [EDITOR-UPLOAD.md](EDITOR-UPLOAD.md), including the eight-hour context lifetime and reload requirement for old editor pages.

## Verification boundaries

`npm --prefix tests/Compatibility/javascript run build` verifies a full SHA-256 inventory and generates the adapter. The companion `npm ... test` exercises source and published adapters with actual DOM/form/PJAX events, plus the actual Moment 2.31.0 and datepicker script chain. Those adapter tests use a small editor lifecycle double; they do **not** replace full-browser TinyMCE iframe, image upload, saving and re-entry checks. The application integration suite supplies that independent gate before release.

The additional `npm --prefix tests/Compatibility/javascript run test:browser` gate loads both source and published TinyMCE 8.11.0 in Chromium from a temporary loopback-only HTTP server. It blocks every request to another origin. Twenty-one fixtures adapted from the corresponding upstream GPLv2+ tests cover the data-mce attribute serialization, enabled media plugin and undo/redo mutation patterns. Each case passes through setContent/getContent, undo, redo and a second parse; four serialized results are rendered into a real DOM and checked for executable attributes and event counters. Safe formatted Chinese text and ordinary links must survive too. It does not enable or claim coverage for absent `protect`, `noneditable_regexp` or autosave configurations. Install the pinned browser with `npm --prefix tests/Compatibility/javascript exec -- playwright install chromium`; an existing local Chrome may be selected with `PLAYWRIGHT_CHANNEL=chrome`.

The PHP compatibility suite inspects real temporary upload bytes (not fake MIME metadata), rejects invalid storage/session/expiry contexts, checks supported locale/plugin options and preserves TinyMCE/Editor.md response formats. None of these tests probes a production service.

Official references:

- https://www.tiny.cloud/docs/tinymce/latest/migration-from-5x-to-8x/
- https://www.tiny.cloud/docs/tinymce/latest/ui-localization/
- https://www.tiny.cloud/docs/tinymce/latest/license-key/
- https://github.com/tinymce/tinymce/security/advisories/GHSA-q742-qvgc-gc2f
- https://github.com/tinymce/tinymce/security/advisories/GHSA-vg35-5wq7-3x7w
