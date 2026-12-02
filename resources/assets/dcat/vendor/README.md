# Vendor bundle provenance

`jquery-3.8.0.min.js` is copied without modification from the official https://code.jquery.com/jquery-3.8.0.min.js and was byte-compared with `jquery@3.8.0` from npm. Its MIT attribution is retained in the file.

- SHA-256: `42c9beb67d11f78edb63796d0d9bfb074d0fc1a20b47ad72fcb7fb0f3dc6a6fe`
- SRI: `sha256-Qsm+tn0R947bY3ltDZv7B00PwaILR61y/Lf7Dz3Gpv4=`
- Official advisories fixed in jQuery 3.5.0: [CVE-2020-11022](https://github.com/jquery/jquery/security/advisories/GHSA-gxr4-xjj5-5px2), [CVE-2020-11023](https://github.com/jquery/jquery/security/advisories/GHSA-jpcq-cgw6-v4j6).
- The bundled Bootstrap 4 plugin requires jQuery below 4. Version 3.8.0 is the final planned feature release in the 3.x series. [jQuery release notes](https://blog.jquery.com/2026/11/17/jquery-4-1-0-and-3-8-0-released-passing-the-torch/)

`plugins-without-jquery.js` preserves the previous bundle from its `/* popper JS */` boundary onward, without source edits, including its notices.

- Baseline: Dcat fork `2.2.3-patch.1` / `f348e8c180e15a5d1ede359adffcc8581025368a`.
- Remaining plugin bytes SHA-256: `7143a10d96449da7c26e041eabf6e2e1f3befe3dda23e503151b3383a35ce98a`.

Run `npm --prefix tests/Compatibility/javascript run build` after `npm ci` in that directory. The deterministic build writes both `resources/assets/dcat/plugins/vendors.min.js` and `resources/dist/dcat/plugins/vendors.min.js`. CI rebuilds and requires zero generated diff. Do not manually patch only the published copy.
