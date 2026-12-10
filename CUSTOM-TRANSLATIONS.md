# EldersTalent custom translations

Implemented 2026-12-07 in `src/elderstalent/`, GPL-3.0-or-later. Plugin/package version 3.9.2.4 is based on upstream Polylang 3.9.2. The bootstrap is included directly from `polylang.php` so upstream's generated module list cannot omit it on a rebuild.

## Languages and content identity

The first administrator request after activation idempotently creates missing languages: en (en_US), hi (hi_IN), ta (ta_IN), te (te_IN), kn (kn_IN), mr (mr), bn (bn_IN), ml (ml_IN), gu (gu_IN). Existing languages/default language are preserved. A fresh language setup defaults to English. Catalog changes also rerun the seeder on already configured sites. The seeder retries after a failed addition and records completion only after all nine exist. It does not assign languages to existing posts: use Polylang's content-language setup on staging before switching the public site.

Posts/pages use native linked Polylang translations. Edit from the English source; new translated posts are drafts and must be reviewed/published individually. Existing linked translations retain their status. Each target must be editable by the current user before a linked save proceeds. The source ID is retained.

Courses, lessons, topics, tutor_quiz, job_listing, event_listing, product, tip, thought, humour_zone and spiritual_zone use a single canonical ID. The module excludes these from Polylang's linked model and stores `_et_i18n_{slug}_title`, `_excerpt`, `_content`, `_meta`. Translation metadata records provider, verification, last editor and timestamp. Existing progress, purchases, applications and references continue to use the original IDs; their full application workflows still need staging checks.

Course/product/job/event categories and tags/types in `Translations::taxonomies()` similarly use term metadata (title = term name; content = description). Native linked categories/tags remain Polylang-managed. Filter `et_pll_single_id_types` and `et_pll_single_id_taxonomies` to adjust actual registered names. Languages → App & API strings includes a registered/missing content type inventory.

## Editor and rendering

The compatible Classic/Gutenberg metabox offers language tabs, editable title/excerpt/HTML fields, provider selection, fill-missing behavior, verification and an opaque sandboxed HTML preview. It reads live unsaved source fields. Changing fields or tabs invalidates an outstanding AI response to protect newer edits. AI previews never write posts or terms; Update/Publish or Update term explicitly saves drafts. Missing translations fall back to the English field. List columns show missing, draft, AI or verified status. Term editors are available on existing terms in the configured single-ID taxonomies.

Native Polylang string inputs have an AI preview button using the default provider. The native Save changes action remains responsible for persistence. Nonces, per-object capabilities, revision/autosave guards, text/HTML sanitization and linked-target permission checks protect writes. No arbitrary post metadata is accepted.

## Direct translation providers

Copy the required entries in `.env.example` to the Bedrock environment. Credentials stay server-side. Previews call provider APIs directly from WordPress; Laravel is not involved. An English source is assumed, with one selected target language per preview.

- Sarvam: fixed HTTPS `/translate` endpoint, configurable translation model, English/Indian BCP-47 codes.
- AWS Translate: fixed regional endpoint and SigV4-signed TranslateText; supports session tokens. The server requires mbstring, but no AWS SDK is needed.
- RunPod: `/run` followed by `/status/{id}` with the existing EldersIndia worker contract: input `{texts: [...], target_languages: ["hin_Deva"]}`, output `{status: "success", translations: {hin_Deva: [...]}}`. Configure the endpoint for that worker; arbitrary worker contracts are not supported.

Text is segmented with markup, Gutenberg comments, shortcodes, URLs and common placeholders retained verbatim. Providers receive text fragments of at most 600 Unicode characters. Completed fragments are cached per user/provider/target/input and requests return HTTP 202 while work remains. Polling resumes existing jobs. Confirmed RunPod token-limit responses split the text further; ambiguous submissions are blocked from automatic resubmission for 30 minutes and require operator reconciliation. Failed jobs require investigation or another provider. Preview requests are limited to 100 KB and 60 requests per minute per editor. Unfinished previews can be resumed by clicking preview again. Transient preview text expires after one hour (AWS/Sarvam) or one day (RunPod); no content is sent until an editor clicks preview.

Provider references: [AWS TranslateText](https://docs.aws.amazon.com/translate/latest/APIReference/API_TranslateText.html), [Sarvam text translation](https://docs.sarvam.ai/api-reference/text/translate-text), [RunPod requests](https://docs.runpod.io/serverless/endpoints/send-requests).

## REST contracts

- `GET /wp-json/et-pll/v1/languages`: supported language catalog.
- `GET /wp-json/et-pll/v1/strings/{slug}`: public string bundle, content-derived version, English fallback through Polylang.
- Native REST post/term collections support `?lang=hi`; returned objects include `lang` and `translations`. Single-ID translations map back to the same ID. Linked unreadable post drafts are omitted from public maps. Native post controllers still enforce access/password checks; translated HTML runs through normal rendering filters.
- `POST /wp-json/et-pll/v1/preview`: authenticated cookie/REST nonce or WordPress application authentication. Body `{kind:"post"|"term"|"strings", id:42, locale:"hi", driver:"default"|"aws"|"sarvam"|"runpod", fields:{title:"...",content:"..."}}`. Returns `{status:"completed",fields:{...},provider:"..."}` or HTTP 202 `{status:"pending",retry_after:5}`. String previews require manage_options; other previews require object editing permission.

Public bundles deliberately export only an explicit catalog, keeping administrative strings private. Register the source strings with Polylang, then expose intended public keys:

```php
add_action('init', function () {
    if (function_exists('pll_register_string')) {
        pll_register_string('app.welcome', 'Welcome', 'EldersTalent app');
    }
});
add_filter('et_pll_public_strings', function ($strings) {
    $strings['app.welcome'] = 'Welcome';
    return $strings;
});
```

## App/API strings dependency

Languages → App & API strings loads editable JSON and explicitly saves via a server-side proxy. Configure `ET_PLL_API_URL` (HTTPS base including `/api`) and `ET_PLL_API_TOKEN` for a scoped service account. The token is never sent to the browser. The required Laravel contract is:

```
GET /api/admin/translations?locale=hi
=> {"translations":{"app.welcome":"..."}}
PUT /api/admin/translations?locale=hi
<= {"locale":"hi","translations":{"app.welcome":"..."}}
=> {"translations":{"app.welcome":"..."}}
```

Those Laravel routes do not yet exist in EldersTalent-API. The plugin reports an explicit configuration/upstream error until they are implemented and configured. This module provides the WordPress integration; it does not create Laravel migrations/endpoints or install Expo localization. No credentials or live provider calls were used for testing.

## Validation and staging

### User-visible language availability

WordPress admin controls separate `wordpress` and `app` policies in `et_pll_language_rollout`. English is always visible; translation generation and editing retain the complete language catalog. Public WordPress switchers, REST language selection, hidden-language URL fallback and Polylang's `hreflang` alternates follow the WordPress policy. Regional alternate tags follow their base language; `x-default` remains unchanged. Re-enabling a language restores its alternate links without modifying stored translations.

`tests/rollout-wordpress.php` is an additional `wp eval-file` integration check for the disposable, loopback-only `etc1209_` fixture titled `Canonical workflow fixture`. It renders Polylang's actual head output with synthetic translation URLs, verifies hide/disable/re-enable behavior, and restores the fixture policy. It deliberately refuses ordinary WordPress databases. This check does not establish Yoast sitemap, search, canonical URL or full-site SEO acceptance.

The WordPress visibility policy also filters core sitemap language indexes, Yoast's active sitemap language list and additional archive languages, and Yoast's linked post/term entries. Canonical single-ID/unassigned entries are retained. Yoast's transient sitemap caching is disabled to apply policy changes at generation time; external page/CDN caches still require separate validation. `tests/sitemap-wordpress.php` exercises actual WordPress core and installed Yoast providers in the disposable fixture, including linked pages, category terms, disable/re-enable and preservation of a canonical product. Both integration scripts require the fixture guard; sitemap checks additionally require Yoast to be active. Full HTTP routing, external cache behavior and production SEO acceptance remain open.

`tests/http-setup-wordpress.php` seeds the guarded disposable fixture (or switches its policy using the `visible`/`disabled`/`restored` WP-CLI argument). After initial seeding, run its `manifest <seed-json-path>` mode in a fresh WordPress request to obtain URLs after the directory migration and rewrite rebuild. `tests/http-rollout.php <manifest.json> <phase>` checks real loopback HTTP output for `visible`, `disabled`, `restored`, `core`, `core-restored` and `urls` phases. The fixture needs an active theme, registered synthetic product type, correct rewrite rules, and loopback-only sitemap visibility. Switch Yoast off only inside that fixture for the core phases. The original language-query rendering finding is resolved by the language-directory implementation described below; full real-theme/plugin acceptance remains open.

### Language URL format

With pretty permalinks enabled, the first authorized administrator request configures Polylang for language directories, including English: `/en/`, `/hi/`, `/ta/`, etc. Existing permalink structure is retained. A one-time migration records `et_pll_language_urls_version`; the next request rebuilds rewrite rules and clears cached language URLs. Plain permalinks and unmigrated settings retain their old behavior to avoid redirect loops.

Canonical single-ID entities keep their original database IDs. For example, `/en/product/item/` and `/ta/product/item/` resolve to the same product; Tamil reads its in-place translation metadata. Their canonical and alternate links use the corresponding prefixed URLs. Missing fields retain the existing English fallback. Existing `?lang=ta` URLs without a directory temporarily redirect to `/ta/...`; an explicit directory takes precedence over a conflicting query. Hidden languages redirect to the English version of the same canonical entity. POST, preview, AJAX and product action queries are not redirected by the legacy URL handler.

`tests/url-wordpress.php` verifies the directory rewrite captures, unchanged single-ID policy, explicit English home, and safety with plain/unmigrated permalink settings. The HTTP `urls` phase verifies translated body/SEO title/document language, same product ID, canonical/alternate links and legacy redirects. This establishes the synthetic product path; native Woo/Tutor/job/event/theme and transactional acceptance remain separate release gates.

`composer test:elderstalent` runs deterministic PHP boundary tests for storage, sanitization, canonical IDs, preview permissions, pending/cached jobs, ambiguous submission protection, signing headers, password protection and linked draft handling. `node tests/editor.cjs` runs browser tests with Playwright (`PLAYWRIGHT_MODULE`, `CHROME_PATH` and `PHP_BINARY` can select existing installations).

PHP lint, Composer validation, the PHP contract suite and browser interaction tests pass. The browser tests use rendered PHP editor fixtures and intercepted provider/API responses. The local WordPress database could not be exercised because Docker is stopped. Before activation, verify seeding, real REST queries, Classic/Gutenberg saves, registered types, WooCommerce checkout, Tutor progress and job applications on staging. Google Language Translator remains installed and no production plugin was activated. Bedrock's external absolute path still requires a published fork or an explicitly mounted checkout for CI/Docker.
