# WordPress Developer Handoff: Remaining Work

This checklist tracks the work required before providing the Ehrman Blog Discovery plugin and data package to the development company.

Handoff target: plugin **1.0.0**, database schema **1.16.0**.
Implemented capabilities below are distinct from final packaging and acceptance
tasks. This is not confirmation of the version currently deployed on Render.
Verify the staff's WordPress permissions on the sandbox using sections 3 and
5.4 of the Developer Guide. No role changes are made during installation.

## Existing Foundation

The plugin already provides:

- Versioned custom database tables created through WordPress activation and upgrade routines.
- Authoritative JSON validation and import.
- Browse Topics, Keyword Search, and the selected Ask AI implementation.
- AI request analytics, rate limiting, and cost estimates. Helpfulness voting has
  been retired; no feedback endpoint, controls, filters, or CSV column are delivered.
- Title-and-summary vector generation and semantic retrieval.
- Versioned, compressed vector export and transactional, idempotent import by WordPress post ID.
- A post-scoped publisher workflow with analysis, review, approval,
  safe revisions of approved records, audit evidence, and vector generation.
- A Post Metadata panel in the normal WordPress post editor with protected
  endpoints, foreground metadata generation, one approval for AI-selected topics
  and keywords, term removal/undo, duplicate protection, stalled-attempt recovery,
  and a Blog Search > Post Metadata worklist.
- Automatic metadata processing by default after first publication through WordPress cron,
  with the same validation/approval rules and manual failure recovery.
- Autosaving Manual/Automatic site settings and per-post overrides before publication.
- Native-post visibility, restoration, permanent-deletion cleanup, and retry handling
  for explicitly linked records.
- Database-managed approval by default, with an explicit JSON-managed preparation mode.
- A production-equivalent WordPress/MariaDB Docker environment and acceptance suite.

## Capability Status

### 1. Verify The Selected Production Search Options

**Implemented; final package verification remains.**

- Browse Topics is selected: the first hierarchy is retained at `/browse-topics/`
  with `[ehrman_browse_topics]`. The second hierarchy and its JSON file are retired.
- Ask AI is selected. Ask AI 1 is retired from the public plugin; the local
  section-based Ask AI 3 is parked. See [recovery instructions](ask_ai_retirement.md)
  for the GitHub checkpoint and required private vector backups.
- Ask AI is now the public name and `/ask-ai/` the canonical URL.
- Numbered browsing URLs remain only as compatibility redirects. Historical
  implementations and evaluation reports are retained outside the production plugin.
- Reviewer Tools and comparison tooling are separate from the production plugin.
  Verify the final package excludes the demo-only reviewer companion and includes
  the required separate developer-test ZIP.

### 2. Provide One Installation Command

**Implemented; final target-environment acceptance remains.**

Implemented in plugin 0.10.6 as `wp ehrman-discovery install-data`. It validates
the combined package before installation, coordinates metadata/vector writes in
one transaction, verifies coverage, and preserves identical reruns. Replacement
requires explicit consent; later database edits and database-authoritative mode
are protected. See Step 3 of `START-HERE.md` in the extracted handoff package.
Final acceptance still requires running it against the approved production environment.

Historical verification on October 25, 2026 passed on a fresh isolated MariaDB site:
4,446 metadata records and 4,016 supplied vectors installed, identical reruns
preserved data, injected write failures rolled back, and all 22 approved search
cases retained their results and ordering. The extracted developer-test ZIP and
the plugin regression suite passed. No API calls were made. CI has targeted
MariaDB only since October 28; the Oracle MySQL job has been retired.
Those counts describe that test snapshot, not the final delivery package.

The implemented command validates relationships and vector coverage, creates or
upgrades tables, imports metadata and supplied vectors transactionally, supports
verified identical reruns, and stops or rolls back on critical data-load failures.
Schema changes are outside the data transaction; keep a backup for schema rollback.

From the extracted package directory, use the paths confirmed in START-HERE.md:

```bash
wp --path="$WP_ROOT" ehrman-discovery install-data --data-dir="$DATA_DIR" --validate-only
wp --path="$WP_ROOT" ehrman-discovery install-data --data-dir="$DATA_DIR"
wp --path="$WP_ROOT" ehrman-discovery status --verify-package="$PWD"
```

Require a successful package check before Step 4. This checks the release
version, supplied files, database counts, vector coverage and installation
receipt automatically. Do not use a previous test snapshot's totals as targets.

### 3. Standardize Secure API Configuration

**Shared credentials implemented; production configuration and acceptance remain.**

- One server-side `OPENAI_API_KEY` serves search, metadata generation, and embeddings.
- Search and ingestion retain separate model settings and usage records.
- Before installation, the receiving team must configure its key and migrate any
  retired per-feature variables. Never include real keys in delivery files.
- Verify missing-key messages and secret redaction on staging; any shared
  configuration examples must contain placeholders only.

### 4. Handle The WordPress Post Lifecycle

**Implemented; acceptance against the receiving site's real articles remains.**

- Pending approval detects source changes and rejects stale proposals. Later
  article edits require explicit metadata editing or regeneration; Automatic mode
  runs only after first publication, not on every update.
- Approved metadata revisions preserve live data until replacement succeeds.
  Changed title/summary input requires a replacement vector; unchanged input can
  reuse a valid vector. Failed generation and vector writes have recovery controls.
- Native-post ownership drives result visibility, restoration, and permanent-delete
  cleanup. Autocomplete uses retained index metadata without publication checks;
  a suggestion never bypasses the actual post-result visibility checks.
- Imported IDs do not automatically establish native ownership. The separate
  `link-posts` command previews ID/title/permalink matches. Include
  `--verify-package="$PWD"` during preview and application to require full
  coverage. Add `--apply --expect=<fingerprint>` only for a successful reviewed
  preview. Ordinary imports and external demos never link.
- Linked imported baselines support the existing metadata revision workflow and
  native lifecycle cleanup without new AI calls during linking. Unlinked records
  remain read-only. The target must preserve source IDs and permalink paths;
  unresolved records need investigation, not guessed ownership.
- Install the full search data on the sandbox. Without a full copy of Bart's
  posts, skip Step 4 of **START-HERE.md** and record that linking and editing
  imported metadata were not tested. With all original posts, complete Step 4
  and run `wp --path="$WP_ROOT" ehrman-discovery status --verify-package="$PWD" --require-linked`
  to verify every imported record links to a published post with its original ID.
- On production, complete Step 4 after approval regardless of sandbox coverage.
  Verify all imported records are linked and none are unresolved. Before linking
  on either site, confirm the database, pause editorial writes and take a backup.
  Use the same original blog URL but a fresh preview fingerprint for each site.

### 5. Complete The Database Source-Of-Truth Transition

**Implemented; final production import and recovery rehearsal remain.**

- Production defaults to database-managed approval without a source-mode setting.
  The legacy value `mysql` also covers MariaDB; it is not a database selector.
- The four JSON files and supplied vectors seed an empty production index.
  Later publishing updates the database. Verified identical installation reruns
  do not replace data, and database-managed replacements are blocked.
- Local handoff preparation retains explicit `EHRMAN_DISCOVERY_POST_SOURCE=json`.
  Data ownership is independent of the Manual/Automatic publishing selection.
- Render is a separate demo environment. Verify its deployed version and settings
  when testing; a Render deployment is not the production installation procedure.
- Build handoff data only from approved local JSON and validated vectors, never
  from a Render dump. Render test posts do not need to be deleted.
- Confirm the receiving team's backup/restore process and documented recovery
  steps. Later JSON refreshes are not routine production maintenance and must not
  bypass protections on editorial data.

### 6. Prepare The Final Handoff Package

**Pending final release.** A developer-test ZIP builder exists; a repeatable
production-plugin and overall delivery build remains a packaging task.

- Installable, versioned plugin ZIP and corresponding source release.
- The four authoritative JSON files (posts, topics, categories and the selected subject areas).
- The portable vector export.
- **Required separate `ehrman-discovery-developer-tests.zip`**, including cases,
  approved baseline, standalone capture/comparison commands, production regression
  tests, instructions and checksum manifest. The builder and CI checks now exist
  in `developer-tests/` and `scripts/package_wordpress_tests.py`; regenerate and
  verify the extracted ZIP against the final approved data before delivery.
- Installation, upgrade, rollback, and API-configuration instructions.
- Database schema and technical architecture reference.
- Expected counts and acceptance checklist.
- Working demonstration and representative screenshots.

### 7. Run Final Production Testing

**Pending final release.** Focused tests and previous full runs are not a
substitute for acceptance of the exact archives and data delivered.

- Verify the receiving team's WordPress, PHP, MariaDB, theme, REST access,
  foreground-request timeouts, and cron configuration. Test declared minimum
  versions or explicitly revise the supported-version statement.
- Rehearse the [Add Post transition](wordpress_developer_handoff_package.md#54-add-post-transition)
  on staging. Document which legacy controls to disable and how to restore
  them. Keep the old extension available until the publishers sign off.
- Test a fresh WordPress installation and an upgrade from the current plugin version.
- Test JSON and vector import, repeat import, rollback, and duplicate handling.
- Test editor capabilities, nonces, authorization, and audit records.
- Test API failures, timeouts, malformed responses, and vector retry behavior.
- Test caching, CDN behavior, permalinks, and result links.
- Test responsive layout, keyboard navigation, accessibility, and supported browsers.
- Run representative Browse Topics, Keyword Search, and Ask AI acceptance cases.
- Run the exact delivered test ZIP from a clean private directory on staging;
  confirm both comparison and PHP regression commands pass without repository
  dependencies. Record the archive checksum with the final handoff results.

## Remaining Handoff Work

1. Validate the implemented native-post linking and imported-metadata maintenance
   against the receiving team's staging articles; resolve any unmatched records.
2. Build versioned production and data packages with explicit file inclusion,
   checksums, expected counts, and the required separate developer-test ZIP.
3. Verify compatibility and operation on the receiving team's staging environment.
4. Run final regression, standards/static analysis, installation, upgrade/rollback,
   browser/accessibility, and extracted-package checks; retain release-specific results.

The README and handoff guides now describe the current Manual/Automatic workflow,
UI labels, release/schema versions, and integration limits. Keep dated historical
test reports as evidence, but do not present them as current release acceptance.
No new search algorithm, permissions change, or broad module refactor is required
by this checklist update.

## Deferred Follow-Up: Video Posts

Recorded November 29, 2026. The owner subsequently authorized an optional video
insertion control, but deferred automatic transcript retrieval/transcription.

- Signed-in Platinum inspection confirmed that the nine archived posts with no
  captured body text display hosted video players, with no accompanying article
  text. Vimeo is used by post IDs 40331, 38864, 38811, 38532, 36760 and 34201;
  Cloudflare Stream is used by 37896, 37604 and 37464. Public posts also use YouTube.
- Several Vimeo players expose a Transcript control. Transcripts were not
  downloaded or imported. The August 2023 Gold Q&A (36760) displayed a Vimeo
  player error during inspection; its cause was not determined.
- As of December 9, the publisher uses native **Add Media** for uploads, the
  Media Library and URL insertion. YouTube and Vimeo are the confirmed current
  publishing services. The earlier Add Video insertion button is retired.
  Its compatibility handler still accepts supported URLs or iframe embed code, rebuilds
  a validated player, and stores an `ehrman_video` shortcode in native post content.
  WordPress's Visual editor provides preview, edit/replace and removal; Code mode
  retains the shortcode. Supported privacy hashes and signed paths are preserved;
  expiring provider tokens still require the production site's renewal mechanism.
  Verify actual private-player playback on the production domain and the site's
  membership protections during integration; the plugin does not replace them.
  Existing `ehrman_video` content remains editable; do not bulk-rewrite old embeds.
- Metadata generation uses written post content plus an optional private transcript,
  not video/audio. The video shortcode is excluded from that input. No transcripts
  are fetched by the metadata pipeline, and embedding incurs no transcription charge.
  Automatic publishing from the custom form requires text; an explicit Manual choice
  allows video-only publication with Needs text status and no new search record.
  Add text from the metadata worklist returns to the editor. Save a transcript or
  article text before generating and approving metadata. Publisher Guide Sections
  2.1-2.4 cover media, transcripts and publication. Recheck screenshots if the
  production editor integration changes.
- The nine video bodies/embeds are not present in the text-only local migration
  fixture. Treat them as an explicit media-fidelity limitation, not a failed
  native-ID import or proof that their live WordPress content is empty.

## Open Decisions: Add Post

Recorded December 14, 2026. These findings are tracked for discussion only.
No fixes have been approved or scheduled, and these are not handoff requirements.

1. **Text after the closing preview code.** A paragraph added after the closing
   code is outside the protected portion. Open question: should the editor warn
   before publishing, or leave placement entirely to the publisher?
2. **Gold or Platinum tag save failure.** WordPress saves the post before the
   plugin applies the selected audience tag. If that write fails, the publisher
   sees an error, but the post may already be live with the wrong audience.
   Confirmed on the isolated WordPress site on December 16, 2026: a simulated
   WordPress error adding Gold to a new post produced the publisher warning
   but left the post published with no audience tag. When switching from
   Platinum to Gold, the same error preserved Platinum and unrelated tags.
   Open question: should publication wait until the tag is confirmed?

   Separately, on a fresh site with neither tag, selecting Gold succeeded
   but WordPress logged a warning removing the absent Platinum tag.
   Confirm both terms exist before testing the membership rules on staging.

## Open Browser Test: Save Draft Without JavaScript

**Open, low priority (December 14, 2026).** In the isolated Add Post browser
test, disable JavaScript, insert public-preview codes, change the preview word
count, then click **Save Draft**. The button is visible, but the click does not
reach WordPress. The same draft-saving workflow passed with JavaScript enabled.

The isolated browser rerun on December 16, 2026 passed, including Save Draft
without JavaScript. The earlier failure has not been reproduced consistently.
If JavaScript-free editing is required,
repeat those steps manually on staging and confirm the new word count persists
after reopening the draft. Until then, this is not a handoff blocker.
Test: `wordpress-production/tests/post-public-preview-ui.cjs`.
