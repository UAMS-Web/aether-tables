# Decision log

The canonical record of **why** this repository is the way it is: the reasoning and the **rejected alternatives** behind decisions that have closed. It is the guard against silently reopening a settled decision.

**Consult it before acting.** Before proposing a change, reopening a question, or picking an approach, check here first: the path under consideration may already be a decided-and-recorded one, or an explicitly rejected one. If it is, follow the record (or make the case to revisit it); do not quietly re-decide.

**When a seam closes, record the verdict in both places.** Capture the *what*, *why* and rejected alternatives **here** (the cross-ticket index) **and** in the GitHub issue's `## Decision` section (the per-ticket record), keeping the two in sync. This file does not replace the issue tracker, which stays the system of record for a single ticket's status.

See the [`design-decision-forks`](../.claude/rules/design-decision-forks.md) rule for how a fork is surfaced and driven to resolution before its verdict lands here.

## How to add an entry

Oldest first, one entry per closed decision, so **a new entry is appended to the end of the file**. Keep it terse; the issue carries the depth. Each entry is preceded by exactly one blank line, which `.claude/skills/decision-log/scripts/check-decision-log-order.mjs` enforces along with the date order. The file is marked `merge=union` in `.gitattributes`, so two branches that each append an entry merge without a conflict.

```markdown
## YYYY-MM-DD: <short decision title> (<#issue or area>)

**Decision.** <what was decided, in a sentence or two>

**Why.** <the reasoning that settled it>

**Rejected.** <the alternatives considered, and why each lost>

**Companion.** <link to the GitHub issue holding the full reasoning>
```

---

## 2026-10-14: Started from the add-on template (repository setup)

**Decision.** This repository started from `UAMS-Web/statamic-addon-template`. It carries no synced files (`.agents/`, `.claude/`, `.cursor/`) and no `LICENSE`, and `composer.json` has no `license` field.

**Why.** The shared rules and skills reach a repository by onboarding it to the sync in `UAMS-Web/uams-claude-skills`, not by copying a snapshot that goes stale. The license waits on the general decision from UAMS legal in `UAMS-Web/uams-statamic#261`.

**Rejected.** Snapshotting the synced files into the template: every new add-on would begin with a stale copy that conflicts with its first sync pull request. Copying a license from an existing add-on: legal has not decided which license applies.

**Companion.** `UAMS-Web/uams-statamic#261`.

---

## 2026-11-02: Named the package `uams-web/aether-tables` and kept the config file

**Decision.** The package is `uams-web/aether-tables`, namespace `UAMSWeb\Aether\Tables\`, handle `aether-tables`. `config/aether-tables.php` stays as an empty file, published with the tag `aether-tables-config`.

**Why.** The template's name would collide on Packagist. The table sanitizer and pasted-table code that moves in next is expected to need settings, so the publish path is wired from the start instead of added later.

**Rejected.** Dropping the config file and its test now: it would have to be added back when the code move needs its first setting.

**Companion.** `UAMS-Web/aether-tables#2`.

---

## 2026-11-02: Moved the table sanitizer and paste handling in without the site

**Decision.** The sanitizer, the pasted-table parser, the `sanitize_table_cell` modifier and the two trigger listeners live here, with their tests. The config file is `config/tables.php`, merged under the unchanged `tables` key and published with the tag `aether-tables-config`; this replaces the `config/aether-tables.php` of the entry above. The listeners take the site's trigger event as an object with `entry`, `triggerHandle` and `formValues`, registered for the class named in `tables.trigger_event` (default `App\Events\TriggerActivated`), so nothing under `src/` imports from `App\`. The add-on adds its modifier to `statamic.antlers.allowedContentModifiers`. It carries its own `SpreadsheetImport`. The Table set's template, script and styles stay in the site.

**Why.** Every handle and key stays as it is, so stored entries and the importer's writes are unaffected. Statamic runs only allowlisted modifiers on content data, and its default list covers `App\Modifiers` but not an add-on's, so without the allowlist entry the sanitizer would be skipped silently and cells would render without sanitizing once the site deletes its copy. The site's `SpreadsheetImport` is also used by another site class, so the site keeps its copy.

**Rejected.** Moving `TriggerActivated` into the add-on: the site's route and its other listeners use it. Depending on the site class by import: it fails the rule that the add-on imports nothing from `App\`. Moving the template, script and styles: they are tied to the site's theme.

**Companion.** `UAMS-Web/aether-tables#3`.

---

## 2026-11-12: Submitted to Packagist and licensed under MIT ahead of the legal decision

**Decision.** The add-on is listed on Packagist and licensed under MIT. `LICENSE` reads `Copyright (c) 2026 University of Arkansas for Medical Sciences`, `composer.json` declares `"license": "MIT"`, and the README's License section points at `LICENSE`. `SubmissionReadinessTest` lists `license` and fails when `composer.json` and `LICENSE` disagree. This replaces the license position of the 2026-10-14 entry.

**Why.** A public Packagist listing needs a license, and `UAMS-Web/aether-redirects` already ships under MIT with the same copyright line, so the two add-ons read alike. `UAMS-Web/uams-statamic#261` is still open and no longer gates the listing.

**Rejected.** Waiting for the decision in `UAMS-Web/uams-statamic#261`: the package is already tagged and listed, and a listing with no license grants consumers nothing. A license other than MIT: the precedent repository uses MIT and nothing recorded favors a different one.

**Companion.** `UAMS-Web/aether-tables#48`.

---

## 2026-11-29: Moved the tables blueprint and Table set in, and registered the set with the page builder

**Decision.** The `table` blueprint is served here as the `tables` collection's own (`Blueprint::addNamespace('collections.tables', ...)`), and the `table` Bard set is registered with `uams-web/aether-page-builder` under the fieldset `aether-tables::uamsweb_set_table`. Every handle is unchanged, and both files are byte-identical to the site's copies. The add-on requires the page builder (`>=0.1 <1.0`). The set is registered only when the registry does not already hold `table` and the installed page builder's shipped `sets.json` does not name it, because the registry refuses a second fieldset for a handle and the page builder v0.1.0 still ships an identical copy. The collection definition, its entries, and the fieldsets the blueprint and set import stay in the site.

**Why.** Stored entries and Bard content refer to the handles by name, so a rename would strand them. Registering after every provider has registered, and yielding to the page builder's own copy, lets this add-on and a page builder that drops the set install in either order without a collision, as `aether-knowledge-base` does for its topics block.

**Rejected.** Registering unconditionally: it throws on the page builder v0.1.0's copy. A soft dependency guarded by `class_exists`: the registry class is needed to test the registration, and the sibling add-ons already require the page builder. Moving the shared `uamsweb_common_table*` fieldsets with the blueprint: the page builder's blocks import the same fieldsets by their unprefixed handles, so they move on their own ticket.

**Companion.** `UAMS-Web/aether-tables#91`.

---

## 2026-12-02: Moved the three table fieldsets in under the add-on's namespace

**Decision.** The 19 fields of `uamsweb_common_table` (5), `uamsweb_common_table_features` (11) and `uamsweb_common_table_style` (3) are served from `resources/fieldsets` as `aether-tables::<fieldset>`, with every field handle unchanged. The blueprint and the Table set name them with that prefix. Each file is the site's copy at `UAMS-Web/uams-statamic@4fc645a49`, except that the features file's `column_filter_columns` instructions use a colon where the site's copy has an em dash, and the set's references carry the prefix.

**Why.** A field only one add-on uses belongs to that add-on (`UAMS-Web/uams-statamic#1646`). Only the namespace a field is served under changes, so stored entries and Bard content, which refer to handles, are unaffected.

**Rejected.** Keeping the fieldsets in the site and leaving the 2026-11-29 note standing: the inventory on `UAMS-Web/uams-statamic#1698` assigns all 19 fields to this add-on. Copying the em dash: the repository writes none.

**Companion.** `UAMS-Web/aether-tables#120`. The site deletes its copies and requires the tagged version in its own pull request; until then both resolve, because the site's bare handles and this add-on's prefixed ones do not collide.

## 2026-12-03: Pointed the Table set's shared fields at `aether-shared` (#125)

**Decision.** The Table set's four references to `uamsweb_common` fields (`true_false` twice, `heading_level`, `align_other`) read `aether-shared::uamsweb_common.<handle>`, and the package requires `uams-web/aether-shared` `>=0.3 <1.0`, locked at `v0.3.0`. No field is added, removed or renamed.

**Why.** Statamic resolves an unprefixed fieldset handle only from the site's own `resources/fieldsets`, so the references broke as missing fields once the site deletes its copies (`UAMS-Web/uams-statamic#1703`). The shared add-on serves those fields under its own namespace with the handles unchanged.

**Rejected.** Leaving the bare handles for the site to keep: the site's deletion of its copies is the point of `UAMS-Web/uams-statamic#1646`. Copying the three fields into this add-on: they are shared by many add-ons, and a second copy would drift.

**Companion.** `UAMS-Web/aether-tables#125`. The test stand-in `uamsweb_common` stays in `tests/Fixtures/HostFieldsets/` because the locked page builder (`v0.1.0`) still reads the host's copy in its common block fieldset.

## 2026-12-14: Raise the `statamic/cms` floor to `^6.43.2` (#180)

**Decision.** `composer.json` requires `statamic/cms` `^6.43.2`. Every repository raises its floor to the same release, decided by the repository owner.

**Why.** `uams-web/patches-statamic-cms` pins an exact 6.43 release and the version in use is on 6.43 or later, so the older releases that `^6.35` allowed were not tested.

**Rejected.** Keeping `^6.35`: it promises releases that nothing in use runs.

**Companion.** https://github.com/UAMS-Web/aether-tables/issues/180
