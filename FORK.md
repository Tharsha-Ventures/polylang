# EldersTalent Polylang package

Prepared 2026-12-07 as tharsha/polylang-elderstalent 3.9.2.3. The exact upstream tag and commit are recorded in UPSTREAM.json. Organization fork: https://github.com/Tharsha-Ventures/polylang. Custom packaging and translations are maintained on `codex/bedrock-package`, based on the exact pinned upstream revision.

## Attribution and changes

Polylang is by WP SYNTEX; copyright 2011-2019 Frédéric Demarle and 2019-2026 WP SYNTEX. Original LICENSE, readmes, source notices, plugin author and text domain are preserved. This package remains GPL-3.0-or-later independently of Bedrock's MIT license. Bundled dependencies retain their own licenses under vendor/.

Tharsha Ventures adds the translation extensions documented in CUSTOM-TRANSLATIONS.md, plus Composer packaging and runtime artifacts. The fork plugin header is version 3.9.2.3; POLYLANG_VERSION retains upstream 3.9.2 for compatibility. Original author and license notices are retained.

## Rebuilding

In this directory run:

    composer install --no-dev --prefer-dist --optimize-autoloader
    npm ci --ignore-scripts --no-audit --no-fund
    npm run build

Commit source, composer.lock, vendor/, generated loaders, js/build/ and css/build/. Node dependencies stay untracked. Bedrock does not execute dependency build scripts: these runtime artifacts must ship. Use locked installs instead of upstream's npm update helper.

The standalone development checkout is C:/Users/krish/Projects/polylang-elderstalent. Bedrock uses this absolute Composer path repository and mirrors it into web/app/plugins/polylang-elderstalent. After rebuilding, run composer update tharsha/polylang-elderstalent at the Bedrock root to refresh the installed copy. Do not edit the installed copy. This local path must exist wherever Composer runs; Docker and CI need a published VCS package or an explicitly mounted checkout.

Google Language Translator remains installed until staging verification in a later task. No activation or language migration is performed. Do not activate with stock Polylang or Polylang Pro.

## Organization publication

Create an organization fork preserving upstream history at the pinned commit. Overlay these packaging changes and runtime artifacts. Retain LICENSE, source notices, readmes and dependency licenses; review changes against the pinned tag. Tag the fork 3.9.2.3 and distribute the corresponding source with the package. Replace the root path repository with a VCS repository for the organization fork, retain the exact requirement, and regenerate composer.lock to pin the fork commit. Verify clean installation and staging activation before replacing Google Language Translator. The existing organization fork is used; its default branch is preserved. Release packaging is published from `codex/bedrock-package` as tag `3.9.2.3`.

Validation: production webpack build, root and package Composer validation, local autoload smoke check, and upstream source comparison during initial packaging. The custom translation extension now adds one bootstrap include and fork identification in polylang.php. WordPress activation remains a staging check. Keep node_modules outside the package before root Composer mirroring; path installations may copy ignored build tools.
