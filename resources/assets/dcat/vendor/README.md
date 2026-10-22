# Vendor bundle provenance

`jquery-3.7.1.min.js` is copied without modification from the official https://code.jquery.com/jquery-3.7.1.min.js and was byte-compared with `jquery@3.7.1` from npm. Its MIT attribution is retained in the file.

- SHA-256: `fc9a93dd241f6b045cbff0481cf4e1901becd0e12fb45166a8f17f95823f0b1a`
- SRI: `sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=`
- Official advisories fixed in jQuery 3.5.0: [CVE-2020-11022](https://github.com/jquery/jquery/security/advisories/GHSA-gxr4-xjj5-5px2), [CVE-2020-11023](https://github.com/jquery/jquery/security/advisories/GHSA-jpcq-cgw6-v4j6).
- 3.7.1 is the latest stable 3.x branch. The legacy Bootstrap 4 plugin requires jQuery below 4; this release does not move to jQuery 4.

`plugins-without-jquery.js` preserves the previous bundle from its `/* popper JS */` boundary onward, without source edits, including its notices.

- Baseline: Dcat fork `2.2.3-patch.1` / `f348e8c180e15a5d1ede359adffcc8581025368a`.
- Remaining plugin bytes SHA-256: `7143a10d96449da7c26e041eabf6e2e1f3befe3dda23e503151b3383a35ce98a`.

Run `npm --prefix tests/Compatibility/javascript run build` after `npm ci` in that directory. The deterministic build writes both `resources/assets/dcat/plugins/vendors.min.js` and `resources/dist/dcat/plugins/vendors.min.js`. CI rebuilds and requires zero generated diff. Do not manually patch only the published copy.
