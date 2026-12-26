# WordPress Developer Handoff Package

This document defines the materials to provide to the development company for integrating the Ehrman Blog Discovery functionality into Bart's production WordPress site.

Handoff target: plugin **1.0.0**, database schema **1.16.0**. The plugin and
schema use independent version numbers. Earlier migration descriptions are
historical, not confirmation of final package testing or production deployment.

## 1. Installable WordPress Plugin

- `ehrman-blog-discovery.zip`
- Access to the corresponding source-code repository or tagged release

The plugin contains Keyword Search, Browse Topics, the selected title-and-summary semantic Ask AI search, autocomplete, result ranking, category filtering, database integration, data importing, REST endpoints, and administrative tools.

The **Blog Search** administration menu groups **Post Metadata** (the default),
**Manage Topics**, **AI Analytics**, **Settings**, and **Guide & System Info**. These screens
remain restricted to administrators with `manage_options`. Existing plugin
`tools.php?page=...` links redirect to their `admin.php?page=...` equivalents;
WordPress's other Tools entries are unchanged.

**Blog Search > Manage Topics** provides Subject Areas (the default), Categories,
and Topics tabs for creating records and managing their many-to-many links. Categories
have separate Subject Area and Topic selectors, saved together. Existing names stay
read-only; **Edit Description** saves descriptions separately, with guidance to preserve
topic meaning and an explanation of the pending-metadata vocabulary check.
The fourth **Export** tab downloads the current hierarchy as PDF or CSV, for all
Subject Areas or selected ones. The PDF generator and fonts are bundled locally
with their licenses under `assets/vendor/pdfmake/`; include this directory in the
plugin package. No external PDF service or server-side dependency is required.
See [Manage Topics](wordpress_topic_organization.md)
for the workflow and the explicit limitation that database edits are not exported
to the JSON handoff/rebuild sources automatically.

Reviewer Tools is now an optional **demo-only companion plugin**, stored at
`wordpress-demo-plugins/ehrman-reviewer-tools`. It is excluded from the production
plugin and handoff package, including its renderer, frontend controls and export
code. Our demos retain the outlines, category/topic indexes, CSV/PDF downloads,
menu link and evaluation note. The production plugin neither creates the review
page nor registers its shortcode. Ingestion approval/review and Ask AI relevance
review are unrelated features and remain in the production plugin.

The retired topic/keyword Ask AI interpreter and experimental section-search
plugins are not part of the production plugin. Package the active plugin directory,
not the repository root. Browse Topics uses the selected first structure; the
second structure is retired. **Blog Search > AI Analytics** contains Overview, Ask AI,
and Post Metadata tabs. The Ask AI tab reports on the active semantic method;
retired-method records are retained locally but excluded from that report and
its exports. Historical test data is not part of the discovery data package.

### Ask AI Naming and Compatibility

The public page is **Ask AI** at `/ask-ai/`, using `[ehrman_ask_ai]` and the
`ehrman_discovery_page_ask_ai` page option. Version 0.10.2 reconnects the existing
canonical page, or reuses the former numbered page when it is the only one.
It preserves surrounding page content and retains a superseded managed page as
a draft rather than deleting it. The migration is repeatable and requires no
discovery-table or analytics-data migration.

Old `/ask-ai-2/` links redirect to `/ask-ai/`, preserving the reader's question
but discarding stale request IDs and method-specific filters. Other retired
Ask AI URLs retain the same redirect behavior. The `[ehrman_ask_ai_2]` and
`[ehrman_ask_question]` shortcodes remain compatibility aliases for the same
semantic form. The REST endpoint, stored request types, vector model, retrieval
algorithm, reviewer prompt and caches are unchanged. Historical comparison
reports keep their original names.

### Browse Topics Naming and Upgrade

Version 0.10.15 retains the first hierarchy as **Browse Topics** at
`/browse-topics/`, using `[ehrman_browse_topics]`. The upgrade reuses the first
managed page and leaves a retired second page as a recoverable draft. Both old
numbered URLs redirect permanently to the new page. Category/topic selections,
search filters and pagination are preserved; obsolete subject-area selections
fall back to the current hierarchy. Subject Areas, Categories, and Topics default
to Most posts, with alphabetical ties. Readers can choose Alphabetical (A-Z);
their selection is remembered for the browser session. Reviewer Tools remain alphabetical.

The data migration removes only the second hierarchy's subject areas and their
category links, then renames the retained browse-path record. Shared categories,
topics, posts, keywords, vectors, ingestion history and analytics are not replaced.
New packages contain only the four JSON sources listed below. Historical
presentations, reports and retired prototypes retain their original labels.

For an installation with a saved data receipt, the migration checks its database
fingerprint before changing the hierarchy. Only a matching receipt advances to
the migrated fingerprint, in the same transaction. Existing editorial drift is
not accepted, missing receipts are not invented, and a receipt-write failure
rolls back the hierarchy changes. Already-mismatched receipts are not silently repaired.
Source and vector checksums remain unchanged: the new four-file package is not
assumed identical to an old five-file package. Loading a different package still
requires an intentional JSON-managed replacement; database-managed replacements
remain blocked. Pause editorial writes during plugin/data upgrades.

## 2. Discovery Data

Provide the four authoritative JSON files:

- `ehrman_post_search_index.json`
- `ehrman_post_topics.json`
- `ehrman_post_categories.json`
- `ehrman_post_subject_areas.json`

The data includes post metadata, concise descriptions, optional AI-refinement summaries, secondary keywords, organizational structures, and relationships among posts, topics, categories, and subject areas. It does not include the full text of Bart's posts.

Also provide `ehrman_post_embeddings.jsonl.gz`, the versioned, compressed
title-and-summary vector index. The plugin imports it by WordPress post ID and
rejects stale, malformed, duplicate, or incompatible records before changing
the database. The vector package does not contain full post text.

Build these files from the approved **local** `data/index/` sources, never a
Render database dump. Render-only publishing test posts are not handoff data and
do not need to be deleted. `wordpress-production/export-vector-package.ps1`
validates exported vectors against the four local JSON files before replacing
the local package. Unknown/test IDs, missing records and stale content hashes
fail validation; the previous package remains untouched on failure. The same
validation runs during initial installation with `--validate-only`.

## 3. Integration and Maintenance Guide

Provide a consolidated guide explaining how to:

- Install and configure the plugin
- Import the JSON data and portable vector package
- Match imported records to published WordPress posts by original ID, title and permalink
- Add the search and browsing pages to the production site
- Integrate the plugin with the existing WordPress theme
- Use the plugin's shortcodes, REST endpoints, administrative tools, and WP-CLI commands
- Update the discovery data when new posts are added
- Back up, validate, and roll back an import

Include the database schema and technical architecture as appendices.

### Initial Data Installation

Use the delivered **START-HERE.md** for the installation sequence. Rehearse on
a separate sandbox database, then repeat the installation on production after
approval. Do not deploy a copy of the sandbox database. The commands below use
`WP_ROOT` for the selected WordPress directory and `DATA_DIR` for that server's
private data directory. Set these paths and verify the home URL, database host,
database name and table prefix as described in Step 1 before making changes.

**Blog Search > Settings** provides the administrator-only Manual/Automatic
metadata default and Allow Deletion controls. **Blog Search > Guide & System Info**
provides database information, record counts, and the bundled publisher guide
with Read Guide and Download PDF links. Keep the plugin's `docs/` directory in
the installation package; the guide works without the demo theme or demo URLs.
The existing settings URL (`admin.php?page=ehrman-blog-discovery`) is unchanged;
the information page is `admin.php?page=ehrman-info-documentation`.
Usage and costs are
available separately under **Blog Search > AI Analytics**.
Metadata generation defaults to Automatic when no site preference is saved.
Verify WordPress cron and the OpenAI key before the first new publication,
or select Manual. Posts can override this choice before first publication. See
`wordpress_post_ingestion_handoff.md` for configuration and recovery.
The former browser JSON-import form and
`admin_post_ehrman_discovery_import` handler have been removed in all source modes.
Use the validated WP-CLI installation below for the initial handoff data. The
CLI importer and local JSON-managed rebuild workflow remain available; publishers
create metadata through the normal WordPress post editor.

Activate the plugin and stay in the extracted package directory outside
WordPress. Keep `release.json` and the `ehrman-data` subdirectory together.
Use the `WP_ROOT` and `DATA_DIR` paths from Step 1 of START-HERE.md.
No source-mode setting is required:
database-managed publishing and administrator approval are enabled by default.
Back up the database and pause editors, scheduled ingestion and other imports during installation.
The database user needs table/index creation and upgrade permissions, and named
lock support. All plugin tables and the WordPress options table must use InnoDB.

```sh
wp --path="$WP_ROOT" ehrman-discovery install-data --data-dir="$DATA_DIR" --validate-only
wp --path="$WP_ROOT" ehrman-discovery install-data --data-dir="$DATA_DIR"
wp --path="$WP_ROOT" ehrman-discovery status --verify-package="$PWD"
```

The first command validates the entire package without installation writes.
Normal WordPress bootstrap/activation can independently create or upgrade schema.
Validation checks JSON relationships, vector
model/dimensions, content hashes, duplicates, binary values and complete coverage.
Coverage follows the existing search rules: Ignore posts and posts without a search
summary are excluded. Validation and installation report two known exceptions
as `Info:`: the hidden Ignore topic has no category, and the original post
3242 (Forgery and Counterforgery) has no summary. The latter exception requires
both the original ID and URL. Investigate any `Warning:` or `Error:` before
continuing.
The second command imports supplied vectors; it never generates them or calls OpenAI.

The third command is read-only. It checks the running plugin version against
`release.json`, validates the four JSON files and vector package, and checks
their totals against the release and installed database. Expected keywords
are counted after normalization and deduplication. It also checks the connection,
import state, validation warnings, vector coverage and installation receipt
(source checksums and database fingerprint). Every row must pass. Look for
`Success: Installation verified. Proceed to Step 4.` A mismatch or unreadable
package returns a nonzero exit code. Stop and investigate; do not force a reload.
Use plain `wp --path="$WP_ROOT" ehrman-discovery status` for routine checks
once editors resume work and the index diverges from the original package.

Installation completes schema setup first, then writes metadata, relationships,
vectors, import status and a receipt in one transaction. A failed data load rolls
all those writes back. Schema changes cannot be rolled back by that transaction;
restore the backup if a schema upgrade itself must be undone. No WordPress articles,
users or analytics records are imported/replaced. Auto-increment counters can advance
after a rolled-back attempt even though the rows remain unchanged.

The default permits installation into an empty discovery index and verified
identical reruns. An identical rerun verifies the receipt's data fingerprint and
performs no data replacement, preserving IDs. Later database edits, ingestion
history, different packages, and existing data without a matching receipt cannot
be overwritten in database-managed mode, even with `--replace-existing`.
Read-only `--validate-only` remains available in either mode.

The local preparation workflow explicitly sets `EHRMAN_DISCOVERY_POST_SOURCE=json`.
Only that JSON-managed mode permits an intentional `--replace-existing` after
backup; it still refuses edits detected since installation and ingestion history.
The legacy `import --force` also requires JSON-managed mode. Do not change the
source mode merely to bypass protection of production editorial data.
Production needs no post-import setting change to enable approval. **Manual**
requires explicit review and approval. **Automatic** generates, validates,
approves, and indexes new posts after first publication through WordPress cron.
Neither installation nor linking starts generation for existing posts. Invalid
results and failures require recovery; Automatic does not bypass validation or
the JSON-mode lock. Later edits do not automatically regenerate metadata.

Imported `source_wp_id` values are not automatically assigned native
`wordpress_post_id` ownership. Search continues to use external metadata and URLs
until the explicit linking step below is performed. Do not blindly match IDs on
a demo or unrelated staging database.

### Link Existing WordPress Articles

Install the full search data in every environment. Follow **Step 4 in
START-HERE.md** according to the native WordPress articles available:

- **Sandbox without a full copy of Bart's posts:** Skip linking and go to
  Step 5. Imported results link to the original blog. Their metadata remains
  read-only.
- **Production or a sandbox with all original posts:** Link every imported
  record. Always run a fresh preview on production, even if you skipped
  linking in the sandbox.

Before linking, confirm the target, take a pre-link backup and pause editors,
scheduled ingestion, imports and other maintenance writes on that site.

**Preview (read-only).** By default, the command lists only unresolved posts
with their source WordPress IDs, titles and reasons, followed by a summary.
Use `--show-all` to include the complete table. With `--format=json`, the
full plan, including both URLs, is always returned without a text summary.
These output options apply to both preview and application. They never
change the fingerprint or select which records to link.

```sh
wp --path="$WP_ROOT" ehrman-discovery link-posts --source-site=https://ehrmanblog.org --verify-package="$PWD"
```

The WordPress installation selected by `--path` supplies the database connection.
`--source-site` is the original WordPress **home URL** in the imported records,
including any subdirectory. Keep it the same on staging and production. It is
not a connection to the live site. The command compares the stored source URL
with the native permalink under the selected site's home URL. This permits a staging
host to differ while requiring the original WordPress ID, normalized title and
relative permalink path/query to match. Titles normalize only HTML entities and
whitespace. HTTP/HTTPS and trailing slashes are tolerated; different hosts,
ports, paths, queries, titles, post types or nonpublished status are not guessed.
IDs must be preserved; remapped IDs or changed permalinks require investigation
and a separately reviewed mapping process, not manual blanket SQL updates.

**Review and apply.** Review the report privately. With `--verify-package`,
the command rechecks the package and requires a complete plan with zero
unresolved records. Never omit this option during installation. If the preview
fails, resolve the issue and repeat it. If every record is already linked,
skip to verification. Otherwise look for **Success: All imported posts matched.
Ready to apply links.** Replace `PREVIEW_FINGERPRINT` below with the
fingerprint printed by the reviewed preview on this site (the `fingerprint`
field in JSON). Do not reuse a sandbox fingerprint on production.

```sh
wp --path="$WP_ROOT" ehrman-discovery link-posts --source-site=https://ehrmanblog.org --verify-package="$PWD" --apply --expect=PREVIEW_FINGERPRINT
```

The command revalidates the plan in a transaction. Any unresolved record
blocks the entire batch. Already-linked records remain unchanged.
The summary reports **Newly linked** separately from **Already linked**.
The full table and JSON describe the reviewed plan before the writes.
The fingerprint includes the source and target sites, database name, table
prefix and reviewed data. A stale fingerprint stops the command without writes;
preview again after any changes. It does not replace checking the destination.
Applying requires database-managed mode, InnoDB and named-lock support. It uses
the installation lock and one transaction for ownership, imported baselines and
any verified receipt update. A write failure rolls back the entire batch.

**Verify.** Repeat the read-only package check with the link requirement:

```sh
wp --path="$WP_ROOT" ehrman-discovery status --verify-package="$PWD" --require-linked
```

The **Linked posts** check counts distinct published WordPress posts whose
IDs match both the stored link and original ID. Require **Success: All imported
posts are linked to their published WordPress articles.** Check a linked post
in the editor before resuming publication.

Linking does not change article content, metadata fields, terms or vector bytes,
copy full posts into the baseline, call AI, or manufacture generation charges.
It creates a baseline labeled **Imported metadata; no new approval**, with no
approval timestamp. That active baseline enables **Edit Metadata** in the
editor and Post Metadata. **Regenerate Metadata** also requires a configured
OpenAI key and usable source text. Edits create a separate
pending revision; cancellation retains imported data, and approval atomically
replaces it. Regeneration and a changed title/summary vector may incur normal AI
charges, but linking itself does not. Native visibility/restore and permanent
deletion cleanup now cover the linked records. Unlinked records remain external
and read-only. Schema version remains 1.16.0; no new tables are needed.

A previously matching installation receipt advances with the links, preserving
verified identical installation reruns. Missing/mismatched receipts are never
invented or repaired. Later editorial changes remain protected against replacement.
There is no automatic unlink command: restore the pre-link backup if the wrong
site was deliberately supplied and a completed linking operation must be undone.

Maintainers can run `wordpress-production/verify-installation.ps1` after building
the image. It creates a uniquely named, isolated WordPress/database stack, exercises
failure and rerun cases, installs the full package and runs regression checks with
API access disabled. It stops that test stack afterward and preserves its volumes
as evidence; it never resets the normal demo. CI now targets MariaDB only.

### Integrate Search Into the Website

Follow **Step 5 of START-HERE.md** on each site, whether or not you linked
the imported posts. The plugin supplies the search pages and their content.
The existing theme still controls the layout and navigation. You do not need
to install the demo theme.

| WordPress page | Shortcode | Default URL |
| --- | --- | --- |
| Browse Topics | `[ehrman_browse_topics]` | `/browse-topics/` |
| Keyword Search | `[ehrman_keyword_search]` | `/keyword-search/` |
| Ask AI | `[ehrman_ask_ai]` | `/ask-ai/` |

1. **Find the pages.** On a fresh installation the plugin creates and
   publishes all three. In **Pages > All Pages**, verify each page renders
   the intended search. On upgrades, check existing pages before changing
   them. If a URL is occupied by unrelated content, resolve the conflict
   without overwriting that page.
2. **Apply the site's layout.** Keep the existing page IDs. If using a
   custom template or builder, render the corresponding shortcode once in
   the page content. Forms, pagination and redirects can target the original
   page even if the shortcode is placed on a duplicate page.
3. **Add the links.** In the theme's navigation editor, add each page to
   the main menu or a Search submenu. Use the site's own page links, not
   shortcode text or hardcoded sandbox URLs. Check any separate mobile menu.
4. **Configure Ask AI** as described below, then perform Step 6 of START-HERE.md.

### Shared API Credentials

Ask AI, post-ingestion analysis, and semantic embeddings use one server-side
`OPENAI_API_KEY` through `OpenAI_Credentials::api_key()`. Supply it as an
environment variable. A PHP constant of the same name takes precedence; an
explicitly blank or invalid constant disables all AI calls instead of falling
back. Values are trimmed. Never expose resolved keys in browser configuration,
status output, logs or exports.

Migration: configure `OPENAI_API_KEY` before updating a deployment that only has
`EHRMAN_DISCOVERY_OPENAI_API_KEY` or `EHRMAN_INGESTION_OPENAI_API_KEY`. Those old
per-feature variables/constants are no longer read and can be removed from the
server's secret configuration. Deployments already using `OPENAI_API_KEY` need
no additional key. Check for queued ingestion jobs before enabling the key.

Model settings remain independent: `EHRMAN_DISCOVERY_AI_MODEL` for search and
`EHRMAN_INGESTION_OPENAI_MODEL` for metadata. Reader usage stays in search
analytics; ingestion analysis and embedding metrics stay with the ingestion
draft. Ingestion embeddings do not create reader-analytics entries. Regression
tests exercise shared credentials and model independence without API calls.

### Ask AI Retrieval

`Semantic_Search_Service` coordinates query-vector caching and API calls, then
applies the candidate limit and returns the existing result contract.
`Semantic_Post_Repository` owns eligible-vector and assigned-term SQL reads.
`Semantic_Post_Ranker` performs vector validation, cosine scoring, lexical and
assigned-term matching, rank fusion and tie-breaking on supplied arrays without
database, API or cache access. The extraction preserves the `hybrid-1` pipeline,
weights, ordering, cache keys and candidate-review prompt; it is not a memory
optimization or a change to relevance behavior.

### Add Post Transition

Start on a staging copy of Bart's site. The existing Add Post screen may
combine theme settings, plugins and custom code. Do not assume there is a
single extension to uninstall.

1. Back up the site and record which components provide the editor controls,
   save actions and membership rules. Keep the original settings for rollback.
2. Activate Ehrman Blog Discovery with the existing setup intact. Its Add Post
   form uses WordPress's built-in classic editor. The separate Classic Editor
   plugin is not required, but need not be removed. Check for duplicate
   controls and conflicting save actions using the publishers' accounts.
3. Disable only confirmed conflicts or obsolete controls. Keep MemberPress,
   Yoast SEO and Avada in place. Retire legacy classification fields or AJAX
   Search Pro only after verifying that nothing else depends on them and
   the replacement searches work. Preserve existing post data.
4. Test drafts, scheduling, publishing, featured images, proofreading status,
   manual and automatic metadata, and editing older posts. Check the public
   preview cutoff and Gold and Platinum tags as a visitor and at each
   membership level. Verify actual access, not just the saved tags.
5. Record the approved changes for production. If the old extension is no
   longer needed, deactivate it first. Keep it available to restore the old
   workflow until the team signs off on the new one.

### Post-Editor Integration

`Post_Ingestion_Editor` registers only the Gutenberg panel's assets and configuration.
`Http/Post_Ingestion_REST_Controller` owns seven protected editor routes under
`/ehrman-discovery/v1/ingestion/post/<post_id>`: GET status and POST actions
`analyze`, `reanalyze`, `approve`, `retry-embedding`, `edit-metadata`, and
`cancel-revision`. `Rest_Controller` registers them.
`Post_Ingestion_Post_Source` builds input from the saved WordPress post and
detects changes, shared by REST approval and admin status. Administrator/post-edit
capabilities and WordPress REST nonce protection remain required.

In Manual mode, **Create Metadata** waits for AI generation in the request while
displaying progress; it does not queue a new background job. The editor shows
Description, Summary, AI-selected Topics, and one Keywords list. Description and
Summary can be edited; an X removes a selected term and Undo restores it before
approval. **Add topic** and **Add keyword** select existing terms only. There
is no separate new-keyword field or reviewer notes field.
**Approve and Add to Search** saves the retained selections, including
retained new keyword labels, then generates the vector. Revision checks, the
JSON-mode lock, source checks, and vocabulary validation still apply. The status
payload includes a revision fingerprint, not full post text.

The latest approved record linked to a published WordPress post supports
**Edit Metadata** or **Regenerate Metadata** through a separate pending revision.
Live metadata remains active until **Approve Changes** succeeds. **Cancel Changes**
discards only that revision. Changed title/summary input requires a replacement
vector; unchanged input can reuse a valid vector. Imported, unlinked records are
read-only. Automatic mode uses the same validation and approval services after
first publication, but runs through cron rather than these foreground actions.
See the post-ingestion guide for the publisher workflow and its current limits.

### Analytics Presentation

`src/Analytics/AI_Analytics_Renderer.php` loads reports and prepares display values.
The dashboard HTML lives in `templates/admin/analytics/`: `dashboard.php` composes
the filters, question and review tables, period totals, and reset controls.
The source and token partials are reused in the summary and detail displays.
Templates receive explicit context through `Template::render()` and escape values
where they are output; they do not query or modify the database.

Keep authorization in `AI_Analytics_Page`, calculations in `AI_Analytics_Report`,
and CSV/reset operations in their existing handlers. Presentation edits should
not change those behaviors. The analytics PHP and browser regression tests in
`wordpress-production/tests/` cover these boundaries, including escaping,
pagination, empty states, cached/failed requests, exports, and reset protection.

### Post Ingestion Presentation

`src/Ingestion/Post_Ingestion_Page.php` retains page authorization, asset loading,
notice consumption, and display-data preparation.
`src/Ingestion/Post_Ingestion_Admin_Actions.php` registers the six existing
admin-post handlers and owns form authorization, input parsing, progress-request
validation, service dispatch, notices, and redirects. `Plugin::register()` wires
both classes; the existing actions, nonces, URLs, permissions, and service calls
are unchanged. The page delegates progress authorization without starting AI work.
Its remaining page, draft,
review, approved-result, history, and action markup lives in
`templates/admin/post-ingestion/`. **Blog Search > Post Metadata** uses the existing
`ehrman-post-ingestion` page slug to preserve review links. The manual-entry form
and its submit handler have been removed. New metadata creation starts in the
normal WordPress post editor's **Post Metadata** panel or from a published post
listed as **Not generated** on the worklist. `Post_Ingestion_Worklist` handles
database-side counts, filters, and 25-row pagination, including existing imported
metadata without a generation-history record. The default status is **All**;
**Clear filters** resets status, title, dates, and pagination without deleting
data. Worklist creation/regeneration opens a progress screen before making the
foreground request, then opens the resulting proposal. Templates escape display
values and render nonce-protected forms; they do not query the database or run ingestion.

Analysis, review, revisions, approval, automatic publication, legacy-job recovery,
and vector generation remain in the ingestion services. The production regression suite exercises
the page's workflow states, form nonces, JSON-mode approval lock, escaping,
history, and notices with rolled-back fixtures and no API calls.

### Public Search Presentation

`src/KeywordSearch/Search_Page_Renderer.php` prepares the Keyword Search page
and the controls and post results reused by Browse Topics. Its HTML lives in
`templates/public/search/`: the page, search panel, selected terms, category
selector, results summary, post list, and pagination each have a template.
Templates receive explicit display values and escape them when output; they do
not query the database or change search state. Search selection, ranking,
pagination URLs, and control IDs remain in their existing PHP services and
renderer. The existing JavaScript hooks, field names, and accessibility
attributes must be preserved when updating these templates.

`wordpress-production/tests/search-page-tests.php` is included in the production
acceptance suite. It covers term limits and modes, category selection, sorting,
escaping, empty states, result ordering, pagination, and repeated control IDs.
`search-page-ui.cjs` checks the live Keyword Search and the Browse Topics path
at desktop and mobile sizes, including keyboard controls and no-JavaScript
pagination. Run it with Node from the repository root while the local demo is
running. Optional `--capture-before` and `--compare-before` modes save and compare
local DOM/screenshot baselines under `.tmp/search-page-ui/`; capture before a
code refresh, never overwrite the baseline with the changed page. These checks
are read-only and block AI requests.

## 4. Testing and Acceptance Package

Use **Step 6 of START-HERE.md** as the acceptance checklist on both sites.
Record the site, release, results and any checks not performed. If Step 4 was
skipped in the sandbox, explicitly record that editing imported metadata was
not tested. A successful search alone does not establish that posts are linked.

**Sandbox:** Run the tests below with scheduled jobs and editing paused.
Then allow the publishing team to exercise the workflows in **Add Post
Transition**, enabling scheduled processing for those tests. Obtain sign-off
before starting a fresh installation session on the production server.

**Production:** Verify search, existing article links, membership access and
editor controls using existing content. Do not run the test ZIP, create test
posts or save trial metadata changes. Resume publishing and scheduled jobs
only after the required checks pass. Keep backups and rollback instructions.

### Required Separate Test ZIP

**Do not omit `ehrman-discovery-developer-tests.zip` from the handoff.** It is a
separate deliverable alongside the installable plugin, not code to install on
the live blog. Its maintained instructions are in
[developer-tests/README.md](../developer-tests/README.md).

The bundle includes a standalone WordPress capture command, deterministic cases,
the approved baseline, a Python-standard-library comparison command, production
PHP regression tests and their required partials, and a checksum/version manifest.
It needs neither the retired Python/SQLite app nor a paid API call. Developers
run it on a staging copy with matching imported JSON and vectors. An optional
token-protected HTTP compatibility add-on is supplied for staging only.

`Parity_Service` and `Parity_REST_Controller` now live in `developer-tests/test-tools`,
not the production plugin. The production plugin never registers the comparison
route, even if a legacy parity token is configured. Reviewer Tools remains a
separate demo feature and is not bundled with these developer tests.

Build with `scripts/package_wordpress_tests.py --baseline <approved-capture.json>
--output <new-zip-path>`. CI checks the explicit delivery manifest and runs the
extracted ZIP against clean WordPress/database setups. Final release acceptance
must regenerate a reference against the approved final data/search options,
verify the extracted bundle, and record the ZIP checksum and successful results.
The final handoff is incomplete without this test ZIP and its instructions.

### Frontend Source and Build

The public JavaScript and CSS are organized by functionality under the plugin's
`assets/src/`. See [the frontend source map and build instructions](../wordpress-plugin/ehrman-blog-discovery/assets/README.md).
Include those sources and the checked-in generated `assets/js/discovery.js` and
`assets/css/discovery.css` in the source release. Include the root package files,
`scripts/build_wordpress_assets.cjs`, and frontend tests with developer tooling.
The pinned build dependency is not required on the WordPress server. CI checks
that generated files match their sources before running WordPress regressions.
The build detects the optional demo companion only when it is present; the
`--production-only` flag explicitly limits builds/checks to production assets.
Keep reviewer-specific test fixtures with internal demo tests, not the installable
production plugin. Deliver the production search and ingestion regression tests.

### Acceptance Materials

- JSON and relationship validation scripts
- Expected database-count checks
- Search-parity test cases and results
- WordPress coding-standard and static-analysis configuration
- Security-scan results
- Accessibility, responsive-layout, and browser-testing checklist
- Final production acceptance checklist

These materials allow the developers to verify that their implementation behaves like the approved demo.

## 5. Working Reference Materials

- Publisher-facing [Ehrman Blog Publisher Guide](user-guide/ehrman_blog_publisher_guide.html),
  plus its PDF at `output/pdf/ehrman_blog_publisher_guide.pdf`. Both are also bundled
  in the plugin's `docs/` directory for its Guide & System Info page. Deliver both;
  see [guide maintenance instructions](user-guide/README.md) for rebuilding them.
- Live demonstration website
- Companion demo theme as an optional visual reference
- Search and browsing diagrams
- Presentation deck
- Screenshots and examples of expected behavior

The production site should continue using Bart's existing WordPress theme. The demo theme is only a reference for the intended layout and interactions.

The demo home page links directly to Browse Topics, Keyword Search, and Ask AI
above the main photo; it has no Search dropdown. This placement belongs to the
optional demo theme, not the plugin. The production theme may place links to the
same shortcode-backed search pages wherever appropriate.

## Materials Not Required

Do not include:

- Render deployment documentation
- Bart's complete post contents
- Passwords or hosting credentials
- Internal auditing files and temporary working scripts
- The old Python, PHP, or standalone HTML implementations
- `wordpress-demo-plugins/`, including Reviewer Tools and its internal tests
- `experiments/`, including Ask AI 3 and other experimental plugins, section
  vectors, benchmark inputs/results, private full-text data and runtime bundles
- Local recovery archives and database backups

The demo Docker build excludes all of `experiments/` through `.dockerignore` and
copies the production plugin, optional Reviewer Tools companion, demo theme,
explicit canonical data files and regression checks. This demo image is not the
production plugin ZIP. The repository retains experimental source for recovery; that
does not make it part of the installable plugin or the handoff package.

## Summary

The focused handoff package consists of the plugin, authoritative discovery data, integration instructions, validation materials, and a working reference implementation.
