# Editor image uploads

The built-in TinyMCE and Editor.md upload endpoints accept only an authenticated editor upload context. The field's existing `disk()` and `imageDirectory()` methods select the storage target on the server; the generated URL includes an authenticated encrypted `_upload_context` bound to that target, editor type and the current session's CSRF token.

The context lasts eight hours. Opening another editor tab does not invalidate existing contexts. After expiration or a login/session-token change, reload the editor to obtain a new context. An editor page left open across this upgrade must also be reloaded. Context validation does not replace the existing admin authentication, permission or CSRF middleware.

The ordinary `disk` and `dir` URL parameters are retained for custom `imageUrl()` handlers. The built-in endpoints reject them if they contradict the authenticated context. Custom upload endpoints remain responsible for their own authorization and validation.

The built-in handlers validate actual image content, the original allowed extension and file size before writing. Allowed types are JPEG, PNG, GIF, WebP and BMP; SVG and executable extensions are rejected. The default maximum is 5120 KiB, configurable on the server with `admin.upload.editor_max_size`. Stored names use a random identifier and an extension inferred from the inspected content. Request input cannot choose a storage disk or directory independently of the server-issued context.

Successful TinyMCE responses retain `{ "location": "..." }`; Editor.md retains `{ "success": 1, "url": "..." }`. Invalid uploads return HTTP 422 JSON even when the client does not send an `Accept` header. The standalone compatibility suite uses real temporary file bytes, including invalid and oversized files; it does not rely on Laravel's fake MIME reporting for content inspection.
