# EldersTalent Polylang package

## Default branch integration

The current branch integrates upstream `master` at `ea404ab8a411f067f0ab67806aff5645163d465a` (`4.0.0-dev`), as recorded in UPSTREAM.json. Fork package, plugin, core and block versions now use `4.0.0-dev`; the EldersTalent package identity, translation extensions and bundled runtime artifacts are retained. The local clone was shallow; fetching its complete history restored the common ancestor before merging, without combining unrelated histories.

The following release notes describe the previous 3.9.2-based package. This integration does not move existing release tags, change Bedrock's package pin or establish browser verification for 4.0.0-dev. Browser verification recorded for the previous package must be repeated before deploying this development version.

Subsequent local browser verification passed for Job Category Add/Edit on disposable term `#821`: live RunPod preview returned all eight languages, all 16 title/description fields survived Add and Edit saves and full reload, and English source/UI remained unchanged. Other 4.0.0-dev dashboard forms remain pending; this does not replace the previous full-form QA. The local streaming server requires a real plugin directory inside its web root, because junctions to sibling source repositories correctly receive HTTP 403 for static assets.

Merge validation passed: Composer validation and production install with regenerated autoloaders; production webpack build; PHP syntax checks for all 27 merged PHP files; `composer test:elderstalent`; standalone profile, Tutor Add Instructor, quiz-string, publication and RunPod batch tests; editor and batch-editor browser fixture tests; dashboard-save and Vendor-tag tests; and an autoload smoke check for the new upstream block parser. The fork translation source files are unchanged by this merge. These checks use isolated fixtures and do not translate existing site data. The full upstream WordPress integration suite and live dashboard browser testing were not run for this development version. Composer retains its existing explicit-version warning; the build succeeded despite Node engine warnings for optional upstream WordPress Playground tooling.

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
