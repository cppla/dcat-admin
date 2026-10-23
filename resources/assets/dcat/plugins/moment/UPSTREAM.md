# Moment source and maintenance

All three JavaScript files are unmodified files from `package/min/` in official npm `moment@2.31.0`, downloaded from `https://registry.npmjs.org/moment/-/moment-2.31.0.tgz`. `LICENSE` is copied from that package.

Tarball integrity: `sha512-0acOTfMiWOheYS4eoWb80yYMb/JLvVv9SHbs2PehaDzfUG0Bw855SKyk0IKTnPGa5+U2bmi3W68l1+sGLX/pvw==`.

| File | SHA-256 |
| --- | --- |
| moment.min.js | c111ad2e4447c253765e679bb4a40ba91a3e23d80b4b69d603a0fd25164cb9de |
| moment-with-locales.min.js | 49dcd7447ac5c61b53b68d352ac218cd2ab6a7bfa520a399f1a2c4161721cfb5 |
| locales.min.js | 832afaf2d46001132ae705a481fd21f81d33e49479d62243daa70bcb1662d8b7 |

Run `npm --prefix tests/Compatibility/javascript run build` to verify these hashes and copy the source files and license to `resources/dist`. The independent JavaScript gate loads both trees with the shipped Bootstrap datetimepicker and checks locale/format, set/show/hide/destroy, and bounded invalid RFC2822 input parsing.

This replaces the lazily loaded 2.24.0 copy as well as its standalone alternative. It addresses the dependency range in [CVE-2022-31129](https://github.com/moment/moment/security/advisories/GHSA-wc69-rhjr-hc9g). Version 2.31.0 also includes the [CVE-2026-17495](https://github.com/moment/moment/security/advisories/GHSA-4p3w-j4w9-5jqw) fix; that advisory's Node.js locale-loading mechanism is not exercised by Dcat's browser deployment. The separate moment-timezone library is not upgraded here.
