# TinyMCE 8.11.0 — self-hosted GPLv2+ distribution

The runtime files are copied without modification from the official `tinymce@8.11.0` npm package. The integration explicitly selects `license_key: 'gpl'`. TinyMCE is **not MIT licensed**; retain `license.md`, `GPL-2.0.txt`, the notices and corresponding source when redistributing this directory.

- Runtime package: https://registry.npmjs.org/tinymce/-/tinymce-8.11.0.tgz
- npm SHA-512: `HcLyNdkHf5xkYQ8aXNoazZceX6/QrTu8yBhiVw6T9cDRg6ixXWZzj7+2pbRmCwaMQId71aqzmzNoHYEQipWLFg==`
- npm archive SHA-256: `8e78a2a8e3f9f012f7077ea8f9f3d564a4c0633201daa3e0ab30458d49c53ca8`
- `tinymce.min.js` SHA-256: `ad3ef7729d61c2d7ac0f55dec3923909651f3e035bde31c51c5a1377fa7479ef`
- Official source tag: https://github.com/tinymce/tinymce/tree/8.11.0
- Exact source commit: `472adf35a45153e271a261f6c0b68a54d2d2d30a`
- **Included corresponding source:** `source/tinymce-8.11.0.tar.gz` (SHA-256 `798bdbc7e60a485158f9e3c6f71f5643ab957401626c41f8c01ed967e93fbf19`), downloaded from https://codeload.github.com/tinymce/tinymce/tar.gz/472adf35a45153e271a261f6c0b68a54d2d2d30a . This complete upstream monorepo includes TypeScript, skins/icons, build tooling, `bun.lock`, dependency manifests, tests and contribution instructions. It is shipped with the runtime, not merely linked externally. Extract the archive and follow its `CONTRIBUTING.md` for the upstream build. The fork does not modify TinyMCE core or claim a byte-reproduced upstream build.
- Public path after the normal Dcat asset publish: `/vendor/dcat-admin/dcat/plugins/tinymce/source/tinymce-8.11.0.tar.gz` (respect any configured admin asset prefix).

The 61 community language files are the `langs8/*.js` files from `tinymce-i18n@26.10.19`, an independent redistribution of Tiny community translations: https://github.com/mklkj/tinymce-i18n . Its archive https://registry.npmjs.org/tinymce-i18n/-/tinymce-i18n-26.10.19.tgz has SHA-256 `f9f7e40a88e5f801cf7f9ab2c40fe3c4778cdc4c5528151b7bed6c9a11de0976` and npm SHA-512 `E2/xb9FCytp3LHwn0+OfjnedjXAzOO7aKRPsfECiUmMXVfMtGe+2V6+cF+EJHrS15Otwofhk21fuZ49fqtVWqg==`. These readable source translations are included directly. `langs/LICENSE.md` distinguishes MIT-licensed repository tooling from translations licensed on the terms of the corresponding TinyMCE release; do not describe the language files collectively as MIT.

`MANIFEST.sha256.json` covers every file in this directory except the manifest itself. Run `npm --prefix tests/Compatibility/javascript run build` from the Dcat repository root to verify hashes, replace the published TinyMCE directory, and build the Dcat integration adapter. Replacing the directory deliberately removes obsolete TinyMCE 5 plugins and skins. No premium-only plugins or commercial license manager are included.
