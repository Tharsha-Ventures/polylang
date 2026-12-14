# Batch translation and publication checks — 2026-12-14

Implemented locally on feature/multilanguage in the Polylang fork.

- One Translate all languages action prepares hi, ta, te, kn, mr, bn, ml and gu. Requests run sequentially against the existing provider. Fill-missing resumes completed work; stopping or failures retain completed languages. Switching tabs does not cancel the batch; changing source cancels stale results.
- Shared-ID content publishing and scheduling require a translated title and every nonempty English content/excerpt field in all eight languages when either rollout policy is enabled. Draft saves remain available. REST stages translations in the same save. Classic writes and scheduled publishing also enforce completeness.
- Existing published items are preserved if an incomplete edit is rejected. Existing incomplete publications are not automatically unpublished. Completeness does not certify translation quality or source freshness; editorial review remains required.

Validation: 85 translation contract checks, 17 publication checks, deterministic batch editor checks and PHP/JS syntax checks passed. Actual local WordPress REST publish request for incomplete Event 26804 returned 400 et_translations_required with seven missing languages, preserving its then-draft status and English source. Chrome then ran one all-language RunPod batch to completion. Database read-back confirmed saved title/content for all eight languages on 26804. Its status at final read-back was publish; no Publish action was performed during this verification and its current status was preserved. The editor had displayed Draft saved while its Saving indicator remained disabled; this indicator alone is not authoritative for final status.

Installed local plugin files were synchronized for testing, retaining the installed release loader dependencies. Composer version pin is unchanged. No release, push, merge or deployment performed.