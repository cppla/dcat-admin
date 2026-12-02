# Maintained Dcat Admin compatibility fork

This package is maintained in [cppla/dcat-admin](https://github.com/cppla/dcat-admin), branch `main`. It derives from [jqhph/dcat-admin](https://github.com/jqhph/dcat-admin) and retains the upstream MIT [LICENSE](LICENSE) for Dcat code. TinyMCE 8 assets are separately licensed under GPLv2+; the package metadata records both obligations, and their complete corresponding source and notices are included. It is not an official upstream release.

- Upstream branch: `2.0`
- Upstream commit: `315658a8f9b079a3ff018ad386f3738869cb44bb`
- Source archive: https://codeload.github.com/jqhph/dcat-admin/tar.gz/315658a8f9b079a3ff018ad386f3738869cb44bb
- Archive SHA-256: `976eaa9536288a31bb1b3171fa327bdb509b7e841f8ea57306817da495cdc11e`
- Maintained release version: `3.0.4`
- Compatibility suite target: PHP 8.6 with Laravel 13

The Git release tag supplies the Composer package version. Consuming applications should lock the reviewed fork commit in their Composer lock file.

## Release 3.0.4 — 2026-12-02

- Read all pages of an Eloquent Grid export in one transaction on MySQL, MariaDB, PostgreSQL and SQLite. An export that starts its own MySQL, MariaDB or PostgreSQL transaction uses repeatable read. An existing transaction keeps its caller’s isolation level. Standard model queries use the primary key to break sort ties.
- Allow text files to reach the upload queue when the field accepts them, including files dragged from the desktop.
- Pin Grid exports to [OpenSpout 6.0.3](https://github.com/cppla/openspout/tree/6.0.3).

## Release 3.0.3 — 2026-12-02

- Pin Grid exports to [OpenSpout 6.0.2](https://github.com/cppla/openspout/tree/6.0.2), which uses integer arithmetic to generate spreadsheet column letters.

## Release 3.0.2 — 2026-12-02

- Update the self-hosted TinyMCE editor to 8.11.0, including DOMPurify 3.4.17 and the corresponding source archive.
- Update the jQuery bundled with the admin panel to 3.8.0.
- Require OpenSpout 6.0.1, which includes fixes for worksheet iteration and shared-string parsing.

## Release 3.0.1 — 2026-11-27

- Declare the exporter's cached queries and remove an unused model assignment when resetting the Grid after each export chunk. This fixes both PHP 8.6 dynamic-property deprecations during filtered exports.

## Release 3.0.0 — 2026-11-24

- Raise the minimum supported PHP version to 8.6 and keep Laravel 13.
- Use the maintained [OpenSpout 6.0.0 fork](https://github.com/cppla/openspout/tree/6.0.0) for Grid exports.
- Read the installed Composer version for the public `Admin::VERSION` constant, the displayed admin version and asset versioning.

## Release 2.2.3-patch.4 — 2026-11-24

- Declare nullable parameter types explicitly in the form, grid, helpers and related classes. Optional calls and callers that pass null retain their previous behavior.
- Remove the unused return value from the radio filter presenter constructor. Construction still normalizes and stores the supplied options.
- Run the maintained PHP compatibility suite and lint the package source and tests on PHP 8.3 and 8.6. The browser and asset checks run once per workflow.

## Release 2.2.3-patch.3 — 2026-10-23

- Replace TinyMCE 5.8.0 with complete official TinyMCE 8.10.0, 61 community language files, updated toolbar/language configuration, and the Dcat form/PJAX lifecycle adapter. The default is explicitly `license_key: 'gpl'`. Preserve upstream security defaults; no premium plugins are added. See [TINYMCE-8.md](TINYMCE-8.md) for behavior changes and supported APIs.
- Ship the exact official TinyMCE source commit `38ca1054e63ee89e2887a4e38d03e22ed480eb48` as `resources/dist/dcat/plugins/tinymce/source/tinymce-8.10.0.tar.gz`, with licenses, build inputs and SHA-256 inventory. This source accompanies the runtime rather than depending on an external download offer. TinyMCE is not relicensed as MIT.
- Protect both built-in TinyMCE and Editor.md image upload handlers with authenticated encrypted, session-bound, eight-hour storage contexts. Validate real image bytes, allowed original extensions and size before saving a random filename with content-derived extension. Existing code-side `disk()` / `imageDirectory()` and success response formats remain; old editor pages must reload. See [EDITOR-UPLOAD.md](EDITOR-UPLOAD.md).
- Upgrade all three standalone/lazy-loaded Moment distributions to official 2.31.0, with locale/datepicker regression coverage. This does not update or certify unrelated legacy components such as moment-timezone.
- Replace `dcat/easy-excel` and its abandoned `box/spout` transitive dependency in the built-in Grid exporter with `openspout/openspout:5.12.2-patch.1` from [cppla/openspout](https://github.com/cppla/openspout/tree/5.12.2-patch.1), reviewed commit `44147e3e0aa83db9601ba591897dd51dfe23c197`. That fork backports the current OpenSpout writer to PHP 8.3 and has its own test/maintenance gate; it is not an official OpenSpout release.
- Preserve XLSX/ODS/CSV, selected/current/all/filter scopes, column mappings and paginated export. String cells preserve card data, leading zeros and formula-like text; CSV formula-like strings receive a leading apostrophe because CSV has no cell types. Downloads are private/no-store. Reused styles keep streaming memory bounded, and the final file plus private XML working directory are removed on success or failure without following symlinks.
- Removing the EasyExcel dependency is a maintenance and concrete exporter-hardening change, not a claim that "abandoned" itself is a CVE. This fork does **not** provide or emulate `Dcat\EasyExcel` APIs. Extensions that use that package directly must be migrated or explicitly manage their own dependency; only Dcat's Grid export API is covered here.
- Add actual Chromium parsing/serialization/rendering regression cases for the enabled TinyMCE paths and real-byte upload/expiry/target tests. The application additionally validates real editor upload/save/reopen/PJAX, date filtering and export UI/HTTP behavior in synthetic fixtures. Neither gate touches production or establishes universal security.
- Prior tags `2.2.3-patch.1` and `2.2.3-patch.2` remain unchanged. A future correction receives a new commit and release tag.

## Release 2.2.3-patch.2

- Replace the actually shipped jQuery 3.4.1 in both vendor source and published bundle with official jQuery 3.7.1. Merely upgrading the npm test helper did not upgrade the application bundle.
- Add actual vendor DOM regression cases for CVE-2020-11022 / CVE-2020-11023, prototype pollution protection and Bootstrap modal behavior. The main application additionally runs the payloads in offline Chromium against all storefronts and Dcat.
- Preserve the remaining legacy plugins byte-for-byte. This release does not claim that every historical frontend dependency has been audited or modernized.
- The already published `2.2.3-patch.1` tag is unchanged.

## Changes from the fixed upstream commit

- Require PHP 8.6, Laravel 13, Spatie Eloquent Sortable 5.0.1+ and the maintained OpenSpout 6.0.3 fork. Menu/permission model ordering is exercised with real SQLite tables.
- Fix `VersionManager::getNewFileVersions()` to start after the installed version, preserving the existing behavior for a missing/unknown version. The upstream post-increment incorrectly included the current version.
- Render JSON dump content as escaped text after JSON encoding. This covers nested data and object keys without passing arrays into `htmlspecialchars()` or altering scalar types in nested values.
- Escape stored menu titles/icons/URLs, extension logo/homepage metadata, and grid/detail image attributes. Restrict rendered URLs to local paths or HTTP(S); image data URLs are limited to base64 raster image formats. Menu titles are text, not an HTML customization point.
- Escape upload filenames, stored paths, IDs and URL attributes in the source uploader components. Block executable schemes in download links and image sources. Both source and built bundle are tested against injected HTML attributes and tags.
- Replace serialized menu model caches with arrays of attributes plus roles/permissions and pivot attributes. Restore models using configured relationship types. A new `dcat-admin-menus-v2-*` key isolates this regenerable cache from old serialized objects. No business cache keys are deleted and no global unserialization allowlist is widened.
- Add a standalone Orchestra Testbench 11 / PHPUnit compatibility suite and isolated JavaScript DOM tests. Archive the old PHP 7 / Laravel 5–8 Dusk workflow in `.github/legacy/dusk.yml`; it is not an active CI workflow.
- Report the fork version consistently through `Admin::VERSION`.

## Verification and repeatable commands

From this package directory on PHP 8.6 with mbstring, sqlite3, pdo_sqlite, dom, fileinfo and zip:

```sh
composer install --prefer-dist --no-interaction
composer validate --strict --no-check-all
composer audit --abandoned=report
composer test
```

Composer resolves the package version from its Git tag. The application must configure both maintained VCS repositories in its root `composer.json` and lock the reviewed releases. The `--no-check-all` flag permits the exact OpenSpout version selected for this fork. Schema, license and advisory checks remain enabled.

To reproduce the maintained uploader and vendor bundles, use Node 24.15+ and the isolated, locked build tooling:

```sh
npm --prefix tests/Compatibility/javascript ci --no-audit --no-fund
npm --prefix tests/Compatibility/javascript run build
npm --prefix tests/Compatibility/javascript test
npm --prefix tests/Compatibility/javascript exec -- playwright install --with-deps chromium
npm --prefix tests/Compatibility/javascript run test:browser
```

`build.mjs` uses pinned esbuild 0.28.2 to bundle the existing uploader ES modules into `resources/dist/dcat/extra/upload.js` and its source map. It also deterministically assembles the vendor bundle from the official jQuery 3.8.0 bytes and the unchanged non-jQuery plugins, writing both the asset source and published copy. Provenance and hashes are recorded in `resources/assets/dcat/vendor/README.md`. It verifies and synchronizes all maintained Moment/TinyMCE files, including the complete TinyMCE source archive, and builds the editor lifecycle adapter. This does not rebuild unrelated legacy webpack assets. CI verifies that rebuilding produces no diff. Publish/synchronize the complete `resources/dist` directory when deploying a new fork revision. Never copy only the PHP files.

The standalone suite uses isolated SQLite, temporary files and file cache data. The patch.3 release gate contains 24 PHP tests / 295 assertions, actual source/published DOM checks, and 21 TinyMCE browser fixtures per source/published tree (168 serialized DOM renders in total). Browser fixtures bind only to loopback and block other origins. It also tests image content/context rejection and all three export formats/scopes, string integrity and failure-path working-directory cleanup. It covers version selection, nested JSON, stored image attributes, menu rendering, extension metadata, login old-input escaping, Sortable 5 ordering, and object-free menu cache round trips with roles/permissions/pivots. It does not replace the application's MariaDB/Redis, payment, queue, browser and upgrade regressions. The legacy Dusk tests remain historical source and are not the maintained test gate.

## Advisory assessment boundary

Reviewed on 2026-10-22 against the fixed upstream source, not inferred from version comparisons:

| Advisory | Evidence and scope in this fork |
| --- | --- |
| [CVE-2023-33736](https://github.com/jqhph/dcat-admin/issues/2027) | The upstream issue describes stored image/file URL injection. PHP image attributes and both uploader preview components contained direct interpolation; this fork changes those output paths and tests injected names/URLs against real DOM parsing. No claim of an upstream official patch. |
| [CVE-2024-54775](https://github.com/advisories/GHSA-37x3-j9jq-vrjx) | Menu and extension metadata output paths are hardened here and covered by rendering tests, including unsafe URL schemes. GitHub lists no official patched release. |
| [CVE-2024-29644](https://github.com/advisories/GHSA-mr24-cf69-5chq) | The selected source's login template uses Blade escaping for old username input and validation messages. A regression test preserves that behavior. This is bounded evidence for that template, not a universal authentication/security audit. |
| [CVE-2024-54774](https://github.com/advisories/GHSA-9q34-7hfr-h8jm) | The report refers to an `admin/articles/create` integration not supplied by this package. Application-provided rich HTML, custom renderers, and third-party extensions need their own review; this fork does not claim to resolve every possible article editor integration. |

Do not add blanket Composer advisory ignores because the package has a different version. Record any future advisory assessment and its reproducer separately. Rendering tests do not prove that every extension or custom HTML renderer is safe.

## Maintaining the fork

1. Fetch upstream separately and compare against the recorded commit. Review changes rather than replacing the maintained source wholesale.
2. Keep the Dcat MIT license and upstream attribution, and the separate TinyMCE GPLv2+ license, notices and complete corresponding source; record each new base commit and local compatibility/security change here.
3. Update PHP/Laravel/Sortable/Testbench constraints only with a passing standalone gate and the application's integration/browser/upgrade tests.
4. Rebuild modified frontend sources with the locked tooling, verify the generated diff, and synchronize published assets.
5. Publish a reviewed compatibility branch/release and update consuming applications to an exact commit. Do not move an existing release tag.
6. Treat database migrations separately: do not automatically run every upstream migration against databases initialized from `install.sql`. Back up and inspect the existing migration history/schema before an intentional schema change.
