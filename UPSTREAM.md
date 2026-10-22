# Maintained Dcat Admin compatibility fork

This package is maintained in [cppla/dcat-admin](https://github.com/cppla/dcat-admin), branch `codex/laravel13-compat`. It derives from [jqhph/dcat-admin](https://github.com/jqhph/dcat-admin) and retains the upstream MIT [LICENSE](LICENSE). It is not an official upstream release.

- Upstream branch: `2.0`
- Upstream commit: `315658a8f9b079a3ff018ad386f3738869cb44bb`
- Source archive: https://codeload.github.com/jqhph/dcat-admin/tar.gz/315658a8f9b079a3ff018ad386f3738869cb44bb
- Archive SHA-256: `976eaa9536288a31bb1b3171fa327bdb509b7e841f8ea57306817da495cdc11e`
- Maintained release version: `2.2.3-patch.2`
- Supported target for this fork: PHP 8.3 / Laravel 13

The version identifies a compatibility patch line. Its number is not evidence that a security advisory has been resolved. The application should lock the reviewed fork commit in its Composer lock file. Keep this provenance when publishing or updating the fork.

## Release 2.2.3-patch.2

- Replace the actually shipped jQuery 3.4.1 in both vendor source and published bundle with official jQuery 3.7.1. Merely upgrading the npm test helper did not upgrade the application bundle.
- Add actual vendor DOM regression cases for CVE-2020-11022 / CVE-2020-11023, prototype pollution protection and Bootstrap modal behavior. The main application additionally runs the payloads in offline Chromium against all storefronts and Dcat.
- Preserve the remaining legacy plugins byte-for-byte. This release does not claim that every historical frontend dependency has been audited or modernized.
- The already published `2.2.3-patch.1` tag is unchanged.

## Changes from the fixed upstream commit

- Require PHP 8.3, Laravel 13, Spatie Eloquent Sortable 5.0.1+ and Easy Excel 1.1+. Menu/permission model ordering is exercised with real SQLite tables.
- Fix `VersionManager::getNewFileVersions()` to start after the installed version, preserving the existing behavior for a missing/unknown version. The upstream post-increment incorrectly included the current version.
- Render JSON dump content as escaped text after JSON encoding. This covers nested data and object keys without passing arrays into `htmlspecialchars()` or altering scalar types in nested values.
- Escape stored menu titles/icons/URLs, extension logo/homepage metadata, and grid/detail image attributes. Restrict rendered URLs to local paths or HTTP(S); image data URLs are limited to base64 raster image formats. Menu titles are text, not an HTML customization point.
- Escape upload filenames, stored paths, IDs and URL attributes in the source uploader components. Block executable schemes in download links and image sources. Both source and built bundle are tested against injected HTML attributes and tags.
- Replace serialized menu model caches with arrays of attributes plus roles/permissions and pivot attributes. Restore models using configured relationship types. A new `dcat-admin-menus-v2-*` key isolates this regenerable cache from old serialized objects. No business cache keys are deleted and no global unserialization allowlist is widened.
- Add a standalone Orchestra Testbench 11 / PHPUnit compatibility suite and isolated JavaScript DOM tests. Archive the old PHP 7 / Laravel 5–8 Dusk workflow in `.github/legacy/dusk.yml`; it is not an active CI workflow.
- Report the fork version consistently through `Admin::VERSION`.

## Verification and repeatable commands

From this package directory on PHP 8.3 with mbstring, sqlite3, pdo_sqlite, dom, fileinfo and zip:

```sh
composer install --prefer-dist --no-interaction
composer validate --strict --no-check-version
composer audit --abandoned=report
composer test
```

The explicit version identifies this maintained compatibility release; consuming applications use a VCS tag and lock the exact commit. Validation skips only Composer's recommendation to omit a version field. Dependency vulnerability checks remain enabled. `box/spout`, required by Easy Excel, is abandoned; audit reports that maintenance limitation without classifying it as a fixed security issue.

To reproduce the maintained uploader and vendor bundles, use Node 24.15+ and the isolated, locked build tooling:

```sh
npm --prefix tests/Compatibility/javascript ci --no-audit --no-fund
npm --prefix tests/Compatibility/javascript run build
npm --prefix tests/Compatibility/javascript test
```

`build.mjs` uses pinned esbuild 0.28.2 to bundle the existing uploader ES modules into `resources/dist/dcat/extra/upload.js` and its source map. It also deterministically assembles the vendor bundle from the official jQuery 3.7.1 bytes and the unchanged non-jQuery plugins, writing both the asset source and published copy. Provenance and hashes are recorded in `resources/assets/dcat/vendor/README.md`. This does not rebuild unrelated legacy webpack assets. CI verifies that rebuilding produces no diff. Publish/synchronize the complete `resources/dist` directory when deploying a new fork revision. Never copy only the PHP files.

The standalone suite uses isolated SQLite and temporary file cache data. It covers version selection, nested JSON, stored image attributes, menu rendering, extension metadata, login old-input escaping, Sortable 5 ordering, and object-free menu cache round trips with roles/permissions/pivots. It does not replace the application's MariaDB/Redis, payment, queue, browser and upgrade regressions. The legacy Dusk tests remain historical source and are not the maintained test gate.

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
2. Keep the MIT license and upstream attribution; record each new base commit and local compatibility/security change here.
3. Update PHP/Laravel/Sortable/Testbench constraints only with a passing standalone gate and the application's integration/browser/upgrade tests.
4. Rebuild modified frontend sources with the locked tooling, verify the generated diff, and synchronize published assets.
5. Publish a reviewed compatibility branch/release and update consuming applications to an exact commit. Do not move an existing release tag.
6. Treat database migrations separately: do not automatically run every upstream migration against databases initialized from `install.sql`. Back up and inspect the existing migration history/schema before an intentional schema change.
