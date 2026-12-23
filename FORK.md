# EldersTalent Polylang package

## Stable beta candidate: 3.9.3.1

The current EldersTalent package is version `3.9.3.1`, based on official stable Polylang `3.9.3`, revision `50c04ba9cd3cbdd84a46e3faaf68c5e20cb9f0b6`. `POLYLANG_VERSION` retains upstream `3.9.3`; the extra package version component identifies this fork. The eight-language translation extensions are retained from `875d7c939c011321ebedbb720216614047de7f29`. This candidate excludes the upstream 4.0.0-dev integration previously tested on a separate branch. UPSTREAM.json identifies the stable source used for this package.

The earlier release notes below describe the 3.9.2-based package. Beta preparation requires a rebuilt runtime package, targeted automated checks and four representative local Add/Edit save/reload checks in all eight languages, with labels and UI kept in English. This preparation does not deploy beta or production.

Prepared 2026-12-07 as tharsha/polylang-elderstalent 3.9.2.3. The exact upstream tag and commit are recorded in UPSTREAM.json. Organization fork: https://github.com/Tharsha-Ventures/polylang. Custom packaging and translations are maintained on `codex/bedrock-package`, based on the exact pinned upstream revision.

## Attribution and changes

Polylang is by WP SYNTEX; copyright 2011-2019 Frédéric Demarle and 2019-2026 WP SYNTEX. Original LICENSE, readmes, source notices, plugin author and text domain are preserved. This package remains GPL-3.0-or-later independently of Bedrock's MIT license. Bundled dependencies retain their own licenses under vendor/.

Tharsha Ventures adds the translation extensions documented in CUSTOM-TRANSLATIONS.md, plus Composer packaging and runtime artifacts. The fork plugin header and Composer package are version `3.9.2.5`. `POLYLANG_VERSION` retains upstream `3.9.2` for compatibility. Original author and license notices are retained.

## Rebuilding

In this directory run:

    composer install --no-dev --prefer-dist --optimize-autoloader
    npm ci --ignore-scripts --no-audit --no-fund
    npm run build

Commit source, composer.lock, vendor/, generated loaders, js/build/ and css/build/. Node dependencies stay untracked. Bedrock does not execute dependency build scripts: these runtime artifacts must ship. Use locked installs instead of upstream's npm update helper.

Bedrock installs the plugin into `web/app/plugins/polylang-elderstalent` from the organization fork. Make changes in the fork source. After publishing a tag, update Bedrock's exact package requirement and lock the tag's Git commit.

Google Language Translator remains installed until staging verification in a later task. No activation or language migration is performed. Do not activate with stock Polylang or Polylang Pro.

## Organization publication

Release `3.9.2.5` is maintained on `feature/multilanguage` and supersedes Bedrock's `3.9.2.4` pin. It includes the subsequent routing, rollout, RunPod recovery, quiz and provider dashboard changes, plus single-ID coverage for course bundles, offline courses, assignments, challenges, resume options and report types. Optional BuddyPress group/activity and bbPress topic/reply translations preserve canonical IDs without imposing the catalog publication requirement. The standard `composer test:elderstalent` command includes taxonomy form-option and Socialize authorization/save checks. Publish the immutable release tag before updating Bedrock's exact requirement and lock reference; local copies of the installed plugin are not a deployment mechanism.

Validation: production webpack build, root and package Composer validation, local autoload smoke check, and upstream source comparison during initial packaging. The custom translation extension now adds one bootstrap include and fork identification in polylang.php. WordPress activation remains a staging check. Keep node_modules outside the package before root Composer mirroring; path installations may copy ignored build tools.
