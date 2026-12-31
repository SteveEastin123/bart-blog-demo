# WordPress Post Ingestion Handoff

This guide describes the publisher workflow that prepares newly published
WordPress posts for the Ehrman Blog Search index. It is intended for the
development team that will install, operate, and maintain the production
plugin.

Handoff target: plugin **1.0.0**, database schema **1.16.0**.
The dated verification records at the end describe earlier snapshots, not
acceptance of the final handoff package or the current live Render deployment.

## Purpose And Boundaries

The normal WordPress post remains the source for its ID, title, URL, author,
publication date, and complete text. The ingestion workflow generates and
stores only discovery metadata: a description, search summary, topics,
secondary keywords, review evidence, and a title-and-summary vector.

Analysis produces a validated proposal before live discovery data changes.
Automatic mode is the installation default. It approves a valid proposal and
creates its vector after first publication. Manual mode requires publisher
review and approval.
Database-managed approval is enabled by default;
no source-mode setting is needed for production. Explicit JSON-managed mode locks
approval. The local preparation copy remains JSON-managed;
Render testing and the eventual production installation use database-managed mode.

## Configuration

Supply secrets as server-side environment variables. Never store them in
WordPress options, source control, JSON, browser code, logs, or exports.

- `OPENAI_API_KEY`: shared with Ask AI and embeddings. No separate ingestion key
  is needed. An optional server-side PHP constant with the same name overrides
  the environment; a blank constant disables AI calls.
- `EHRMAN_INGESTION_OPENAI_MODEL`: optional; defaults to `gpt-6.2-sol`.
  Ask AI retains its separate `EHRMAN_DISCOVERY_AI_MODEL` setting (`gpt-5.4-mini`).
  Metadata requests use Standard processing. Cost estimates include cached reads,
  30-minute/12-hour cache writes, and output (including reasoning), using the
  November 23, 2026 rate schedule. GPT-5.6 remains supported as an override;
  recheck its promotional pricing before using it after November 30. Stored
  historical charges are not recalculated when a model or rate changes.
- `EHRMAN_INGESTION_REASONING_EFFORT`: optional; defaults to `high`.
- `EHRMAN_DISCOVERY_POST_SOURCE`: optional. Unset or blank defaults to `mysql`,
  enabling database-managed approval on MariaDB too. Set `json` explicitly to
  disable approval in the local handoff-preparation copy. An optional PHP constant
  of the same name overrides the environment. Unrecognized values keep approval
  disabled. This controls data ownership, not the database product or automatic approval.

Search and ingestion still use separate model settings and usage records.
Metadata analysis and post-vector metrics stay on the ingestion draft, not in
reader-search analytics. The old `EHRMAN_INGESTION_OPENAI_API_KEY` is no longer
read; configure `OPENAI_API_KEY` before upgrading a server that only has the old
key. Check for queued ingestion jobs before enabling the shared key.

## Publishing Mode

### Video Posts And Private Transcripts

The custom Add Post form accepts an optional **Audio/Video Transcript** below the article.
It is stored as protected WordPress post metadata (`_ehrman_metadata_transcript`),
not inserted into public content or exposed through the public posts REST response.
Native revisions include this field. Generation uses saved article text plus the
transcript; changing either invalidates an unapproved generation snapshot.
The plugin does not retrieve captions, download media, or transcribe recordings.

Automatic first publication or scheduling from this form requires written text.
The browser explains a missing-text problem before submission. The server fallback
saves a draft without publishing or silently selecting Manual. An explicit Manual
choice permits a video-only post to be published with **Needs text** status, no AI
request, and no new discovery-index record. The worklist's **Add text** action opens
the post. After saving text or a transcript, the normal Create Metadata, approval,
and vector workflow is available. Existing approved search records are not removed.

Blank, punctuation-only, and URL-only inputs are not generation sources. No new
word-count minimum is imposed: publishers must supply enough actual content for
accurate metadata. Titles and video links are not substitutes for the video text.
Other editorial integrations retain their publication behavior, while shared
ingestion validation still rejects missing text before an AI request is made.

### Metadata Generation

**Blog Search > Settings > Metadata Generation** sets the site default:
**Automatic** when no preference is saved, or **Manual**. These radio buttons save
immediately and show Saving/Saved feedback; there is no separate Save button.
Only administrators can change the setting, through WordPress's authenticated
`/wp/v2/settings` endpoint. Failed saves restore the confirmed setting and show
an error. A lost response is checked before the selection is restored.
On Add Post, **Publish > Metadata > Edit** offers **Manual** or **Automatic**,
initially selecting and labeling the site default. Existing
block-editor posts retain the **Metadata mode** selector with **Use site default**,
**Manual**, or **Automatic**. Save the choice with the post; it locks after publication.
It does not change the separate JSON/database-authority setting.

Automatic mode queues one background job when a new post is first published.
Publication itself does not wait for OpenAI. The job generates and validates
metadata, approves it through the existing transactional writer, and generates
the title-and-summary vector. Validated new keywords are included. Ignore-only
posts do not receive vectors. The editor checks status and shows progress and
completion; Post Metadata history identifies the approval as **Automatic**.
Usage and costs are recorded in the existing post-ingestion analytics.

On the form-style Add Post screen, a successful first publication in Automatic
mode returns the publisher to the Posts list. A dismissible confirmation shows
whether metadata is generating, complete, or needs attention, with a **View Metadata**
link to its record (or the filtered worklist if no job could be created).
The browser does not need to remain open. Manual publication stays in the editor
for review; saving drafts, scheduling, and updating published posts keep their
normal destinations. Scheduled publication still relies on the cron runner.

Automatic mode requires a working WordPress cron runner, database-managed mode,
the shared OpenAI key, and a publisher authorized to edit the post.
Scheduled publication retains the authorizing publisher from the saved post.
Permissions, the effective mode, the saved post and vocabulary are rechecked
before approval. Changing the site default does not process existing posts.
Source comparisons apply the same validation and text normalization used when
storing the draft, so unchanged editor line endings cannot falsely flag an edit.
Changes to the normalized source fields or invalid current input still stop processing.
Updates, autosaves and republication do not regenerate metadata. Restoring an
unpublished draft or scheduled post from Trash leaves its mode editable and
its first publication eligible for automation. Restoring a previously published
or private post does not unlock its mode or queue new work.
Existing imported records are not automatically linked or overwritten.

Invalid/held output, changed source, missing configuration or revoked permissions
stop automatic approval and leave a recoverable status. There are no automatic
job retries; the existing one-time retry for truncated model output still applies.
If the initial vector fails, approved metadata remains available to Browse Topics
and Keyword Search; **Retry Vector** retries only that stage. A queue or worker
stalled for ten minutes becomes actionable in **Needs attention/Failed**. Use
manual regeneration or review to recover; do not repeatedly republish the post.
Background processing failures do not undo publication. The form checks the
text requirement and any protected cutoff before publication or scheduling.

Schema 1.16.0 adds automatic-work status and approval-mode audit columns in place.
Saved site and post preferences are preserved. No upgrade starts a bulk job.

## Add Post Form

**Posts > Add Post** uses WordPress's built-in classic editor for staff
with `publish_posts` and permission to edit the post. No Classic Editor plugin
or separate storage system is required. WordPress handles drafts, previews,
scheduling, revisions, post IDs and permalinks.

Authors can generate, review, approve and revise metadata on their own posts.
Editors can do the same on other writers' posts. Ownership follows the current
WordPress author, not the byline in the import. Only administrators see unlinked
records, Manage Topics, AI Analytics, Settings and Guide & System Info.

### Main column

The writing area contains **Title**, **Author** (when the publisher can
edit others' posts) and **Post**, followed by
**Audio/Video Transcript (optional)**, **Public Preview Cutoff** and
**Post Metadata**. The transcript is private; see the text requirements above.

**Add Media** uses WordPress's native upload, Media Library and Insert from URL
workflows, including YouTube and Vimeo oEmbed. Upload permissions, file types,
size limits and provider availability remain WordPress/server responsibilities.
The earlier Add Video insertion button is no longer displayed; existing
`ehrman_video` shortcodes still render and can be edited or removed in Visual mode.

**Public Preview Cutoff** is independent of the audience tag. New forms start
with the site's **Blog Search > Settings > Public Preview Cutoff** preferences
(initially 100 words and **Finish the paragraph** checked). Neither changing
these controls nor saving a post inserts codes. **Insert Cutoff**, **Update
Cutoff** and **Remove Cutoff** operate on plugin-managed boundaries. Save the
edited post and check that the closing shortcode follows all protected text.
Leave manually entered access shortcodes under editorial control.

For access control, configure the `standardcta` and `mepr-show` shortcodes and
a published MemberPress partial rule. In the same settings section, enter
the site's **MemberPress Rule ID** (not a membership ID) and confirm the
opening and closing codes shown. The defaults are **Current** and `674`:
`[standardcta][mepr-show rules="674"]`. **Legacy** instead inserts
`[standardcta][mepr-show if="rule: 674"]`. Both end with `[/mepr-show]`.
The existing `ehrman_discovery_public_preview_rule_id` filter still takes
precedence; the field is read-only if the filter overrides the saved value.

The administrator setting `ehrman_public_preview_shortcodes` applies on
**Insert Cutoff** only. **Update Cutoff** preserves the original syntax and
rule. To change an existing article's codes, remove and reinsert the cutoff
before saving. If the editor cannot verify the setup, it warns that
the full article may be public. The warning does not block publishing,
scheduling, or updating a post. Damaged plugin-managed cutoff codes still
block publication. Verify the public and member views on staging, including
scheduled posts. See the [membership and public preview checks](wordpress_developer_handoff_package.md#53-membership-and-public-previews).

### Publish sidebar

The **Publish** box places **Audience**, **Proofreading Status** and
**Metadata** in that order below the native controls and any Yoast analysis
rows. The optional **Featured Image** uses the native Media Library. If the
theme supports **Format**, that box sits between Publish and Featured Image.

**Audience** uses All Users (the new-post default), Gold and Platinum radios.
`Post_Publisher_Audience` reads and updates native `post_tag` terms, not discovery
topics or secondary keywords. A changed selection adds the chosen membership tag
and removes only the other membership tag; All Users removes both from that post.
Unrelated tags and other posts are preserved. An unchanged selection also preserves
legacy posts with both tags. Existing membership rules, previews, search visibility
and full-article permissions are not modified. The audience is saved through the
nonce/capability-protected native form, including after publication and without JS.

**Proofreading Status** starts at **In Progress**. Saving **Complete** signals
that recording can begin; it does not publish or change metadata generation.
Staff with post-edit permission can also see the status in **Posts > All Posts**.
Other editors get a separate proofreading box when permitted. Readers do not
see this field.

**Metadata** displays the current choice. Saving the post persists it before
first-publication automation runs. Scheduling alone does not lock it. Changing
only the mode counts as an unsaved edit; switching back clears that change.

### Editor integration

New posts remember this editor when the form opens, before native autosave can
promote an auto-draft to a draft. Explicit form saves also retain that preference.
Video previews check publishing and post-editing permissions independently
of this screen preference, including for older already-open autosaved drafts.
Existing unmarked posts, Pages, custom post types, non-publishers, and posts containing
block markup retain their existing editor. This avoids silently converting
existing block content. The form hides standard category/tag and miscellaneous
boxes without removing stored values. With JavaScript enabled, remaining boxes
such as Yoast SEO and discussion settings are grouped under **Additional
Settings** when present. The transcript and Additional Settings have independent
site-wide opening preferences in **Blog Search > Settings**.

The metadata box reuses the block editor's existing metadata component and
protected REST endpoints. Unsaved post changes disable metadata actions; manual
generation displays progress and review inline. Automatic publication retains
the existing background worker. Without JavaScript, WordPress handles form
submissions and metadata actions remain available from **Post Metadata**.
If publishers work without JavaScript, test **Save Draft** on staging after
changing the preview word count. Reopen the draft and confirm the change persisted.

Implementation: `Post_Publisher` configures the editor and verifies submissions.
`Post_Public_Preview` and `Post_Metadata_Text` check the pending form save.
`Post_Publisher::save_preferences` runs before `Post_Ingestion_Automation::after_save`,
which records first publication and queues eligible work. The `untrash_post`
hook preserves publication history before WordPress discards the prior status.
`Post_Publication_Confirmation` manages only the request-scoped redirect and
Posts-list notice; it reads job state without starting or waiting for AI work.

The form uses `templates/admin/post-publisher.php` and
`assets/js/post-publisher.js`. Regression coverage includes mode persistence,
publication ordering, permission/nonce checks, locked settings, native saving,
inline review and responsive layouts in `post-publisher-tests.php` and
`post-publisher-ui.cjs`.

## Manual Editor Workflow

1. Save and publish the WordPress post normally.
2. Open **Post Metadata** below the article in the Add Post form, or in the
   sidebar when editing an existing block-editor post.
3. Select **Create Metadata**. The REST request validates the saved post, persists
   a draft, and runs analysis in that request. It returns HTTP `200` with the
   completed metadata, or an error if generation fails. New requests do not
   schedule a WordPress cron job.
4. The panel displays **Creating metadata...** while waiting, then shows the
   results and approval button in the same panel. Keep the page open until
   generation finishes. **Blog Search > Post Metadata** provides a worklist and
   administrative fallback, not a required step in routine publishing.
5. When analysis finishes, WordPress displays a persistent administrative
   notice, a count beside **Post Metadata**, and a **Needs approval** status
   on the Posts screen. These reminders remain
   until the proposal is approved or discarded.
6. Review **Description**, **Summary**, the AI-selected **Topics**, and one
   combined **Keywords** list. Description and Summary remain editable. Topics
   and keywords start from the stored AI result. In both the editor panel and
   Post Metadata review page, an X removes a term from this proposal and its undo button
   restores it before saving or approving. Removal does not delete shared terms
   or change other posts. At least one topic must remain for a ready proposal;
   all keywords may be removed. **Add topic** and **Add keyword** open inline
   autocomplete fields for existing terms only. Focusing either field opens the
   full alphabetical list in a limited-height, scrollable area. Typing filters
   the list; clearing the field restores it. Topic aliases also match the
   canonical topic label; selected terms are excluded. Selecting a suggestion
   adds the term, closes the picker, and returns focus to the Add button. Reopen
   the picker to add another term; unmatched text is never saved. Escape or
   moving outside also closes the picker. These controls make no AI calls and
   cannot create vocabulary entries.
   There is no separate new-keyword form or Reviewer Notes field. Overall approval
   includes the retained AI selections and existing-term additions. The server
   validates removals against the saved proposal and additions against the current
   vocabulary, while preserving its review-state rules.
   A held result cannot be approved; its
   blocking warnings remain visible. Correct the source or vocabulary as needed,
   then use **Regenerate Metadata** for a fresh AI pass.
7. Select **Approve and Add to Search** after review. The submitted edits are
   validated and approved in one request, without a separate save action.
   A revision check rejects metadata that changed since the publisher loaded it.
   Validation errors leave the saved proposal and discovery index unchanged and
   retain edits in the panel. Unsaved edits prompt before leaving or regenerating.
   Approval transactionally updates the MariaDB
   discovery index and audit record, deletes retained full post text, and then
   requests the title-and-summary vector.
8. The panel displays **Added to Search** and the vector status. If vector
   generation fails, the post remains approved and searchable by
   nonsemantic methods. Use **Retry Vector** after correcting the API or
   network problem.

The panel still requires a saved, published post, publisher permissions and
database-authoritative mode for approval. Merely opening it never starts a paid
AI request. Later revisions are explicit actions, not automatic regeneration
after subsequent content edits.

### Revising Approved Metadata

Both the post editor and Post Metadata record offer **Edit Metadata** and **Regenerate
Metadata** for the latest approved metadata linked to an editable, published
WordPress post. Imported records without a native link remain read-only.

- **Edit Metadata** copies the approved proposal into a separate pending revision,
  without an AI call. Edit Description or Summary and remove/restore selected
  topics and keywords, or add existing ones using the same autocomplete controls.
  Unchanged approved descriptions and summaries may retain older opening styles,
  including imported wording. Each edited field must meet the current style rules;
  required fields, length limits, vocabulary checks, and approval safeguards still
  apply. This exception uses approved history, not browser-supplied values, and
  does not apply to newly generated proposals.
- **Regenerate Metadata** asks for confirmation of the API charge, reads the current
  saved post, and generates a new proposal. Post Metadata opens the progress screen first;
  the editor shows progress inline. Neither schedules background generation.
- **Approve Changes** validates the pending revision. The existing live metadata
  and vector remain active until the replacement can be committed atomically.
  A changed title or summary requires a replacement vector; unchanged input reuses
  a valid current vector without a paid call. An Ignore assignment removes the
  vector. Vector or storage failure leaves the existing live version unchanged.
- **Cancel Changes** discards only the pending revision, retaining approved history
  and live search data. Recorded API usage is retained even if changes are cancelled.
  Both the Post Metadata form and post-editor action require the displayed revision token.
  If another tab saves or regenerates the proposal, an older tab cannot discard it;
  reload the current metadata before cancelling. The database deletion checks the
  same revision fields atomically, and a rejected cancellation leaves queued work intact.

Approved records are immutable history, linked through `revision_parent_id`.
`revision_base_hash` detects intervening live metadata changes. Only one pending
revision may be opened for the current approved record. Old history links lead
to the latest record instead of offering actions on obsolete versions. Approval
also rechecks the saved post and pending proposal after any vector request.
No full post text is retained on an approved history record. Schema 1.15.0 adds
the revision fields in place; it does not reimport or replace discovery data.

The Posts-list metadata column shows **Not generated**, **Generating**,
**Needs approval**, **Complete**, or **Needs attention**. **Complete** requires
approved metadata with a completed vector, or an Ignore assignment for which no
vector is applicable. Pending or failed vectors show **Needs attention**. The
existing **Needs reanalysis** warning still applies to changed, unapproved source
posts. These labels are display-only; opening the list does not start generation
or change approval state.

Publishing first remains the chosen workflow. Unpublished posts show only the
publish-first prerequisite; the save-changes reminder appears only for published
posts with unsaved edits. Draft analysis and prepublication approval are not enabled.

**Blog Search > Post Metadata** defaults to **All** records. The **Needs attention**
filter shows published posts whose metadata has not been generated, proposals
requiring approval, and failures (including pending vector retries). Filters also
expose Generating and Complete records, with title search and inclusive
publication-date bounds.
**Clear filters** restores All records, clears the title/date filters, and returns
to the first page. It never deletes posts, metadata, vectors, or history.
For WordPress-linked posts, all filters including **All** use only the latest
metadata record. **Version history** lists the versions for that post, newest
first, with the approved version still in use identified during revision.
Older records are read-only. Direct history links and cost reporting are unchanged. Unlinked
legacy records remain independent; matching source IDs alone do not establish
that they belong to the same local post.
Results are ordered by publication date, newest first, with deterministic
tie-breakers. Counts and 25-row pages are queried in the database; list queries
do not load post bodies, proposals, or vector payloads. Pagination preserves
filters and retains access to records older than the former 100-row limit.

The normal post editor remains the primary workflow. Authors, Editors and
Administrators may also select **Create Metadata** for an unprocessed published
post they can edit on the worklist.
This nonce-protected POST checks publishing and post-edit permissions, reads
the saved post server-side, and opens a progress screen immediately with the post
title, a spinner, and **Creating metadata...**. After the screen is displayed, its
client makes the protected REST analysis request and waits for completion.
Generation still runs in that foreground server request, not a scheduled job.
The client then opens the saved record for review and approval. It never accepts
manually supplied post text or metadata.
The redirect opens that post's metadata record regardless of the list's active
filters. If generation fails after creating a record, or the same Create Metadata
action is submitted again, the page opens that existing record for review or
recovery rather than returning to a list that may no longer show the post.
The client checks for an existing record before generation and checks again
after a request failure; it never automatically retries generation. If the saved
record is still being analyzed, the progress screen stays open and checks its
status every three seconds until it can open review or error recovery. These
read-only checks do not start AI requests. A server-reported stalled record opens
the recovery controls; a ten-minute client wait limit prevents indefinite polling.
If no record can be retrieved or status checks keep failing, the page displays an
error and a link back to the post's status.
Without JavaScript, an explicit Continue button uses the existing synchronous
form handler.
Opening, filtering, or paging through the list does not start an AI request.
The page retains review and approval, pending-analysis retries, vector retries,
and draft discard actions, plus read-only inspection of imported metadata. Its URL is
`admin.php?page=ehrman-post-ingestion`. The former Tools URL redirects here,
preserving draft IDs, filters, and submissions from previously opened forms.
The retired manual-entry `admin_post_ehrman_ingestion_analyze` action is no longer
registered; the post-editor REST analysis endpoint is unchanged.

Completed metadata is detected from discovery-index records, not merely the
presence of an ingestion history row. Explicit native ownership takes priority.
For imported records without native ownership, source IDs are matched only when
their URL belongs to the current site's home URL (HTTP/HTTPS variants accepted).
A source ID from another site cannot claim an unrelated demo post. On a staging
site with a different hostname, imported source IDs are deliberately not assumed
to be native IDs. This display-only recognition never changes imported ownership.

Both review interfaces use the same workflow checks: a linked WordPress post must
still be published and match the analyzed source, and submitted edits must match
the reviewed proposal revision. A rejected approval does not save the submitted
edits. Retrying analysis from Post Metadata refreshes the draft from the current
saved WordPress post. Legacy external drafts without a native-post link continue
to use their retained source text; source IDs are never assumed to be local IDs.

New proposals and manual revisions record a fingerprint for each selected
existing topic and keyword. These include topic descriptions and aliases,
but not keyword usage counts. Saving edits keeps the original fingerprints
for retained terms and records current definitions for new selections.
Approval checks the final selections against the current vocabulary. A changed
definition on a retained term requires regeneration. Unrelated changes do not
block approval. Proposed new keywords still undergo duplicate checks.

Older pending drafts without per-term fingerprints still require a match
against their original whole-vocabulary fingerprint. The oldest fingerprints
also include keyword usage counts. If the check fails, regenerate the metadata.
No upgrade rewrites pending drafts or approved history.

## Native Post Lifecycle

Metadata created from the WordPress editor explicitly records its native
`wordpress_post_id`. Imported records retain a separate `source_wp_id`; these
IDs are not assumed to refer to local WordPress posts in a demo installation.
Existing unlinked records are not automatically reassigned during upgrade.
For the `wp ehrman-discovery link-posts` preview and apply commands, see
Step 4 of `START-HERE.md` in the extracted handoff package. The linker verifies
preserved IDs, titles and permalink paths, then records imported baselines
without AI work or a new publisher approval. Linked imported posts use the same revision, regeneration,
visibility and deletion behavior as editor-created metadata. Our external demo
skips linking. Unresolved/imported unlinked records remain external and read-only.

- Unpublishing, making private, or trashing an editor-indexed post hides it from
  all three searches' post results and result counts. Its approved metadata and vector
  remain stored for restoration. Pending jobs are canceled and late analysis
  responses cannot overwrite the canceled attempt.
- Autocomplete suggestions and their counts use stored index metadata without
  publication-status checks. Retained terms from unpublished posts can still
  appear there, including when a category, topic, or selected term narrows the
  suggestions. Selecting a suggestion does not bypass result visibility checks.
- Republishing restores visibility without a new AI call. Content edits still
  require a separate metadata review; restoration does not regenerate metadata.
- If a publisher chooses **Delete Permanently** in WordPress, the plugin removes
  only that native post's linked discovery record, assignments, vector and
  ingestion history. Shared topic/keyword definitions and reader analytics remain.
  Failed cleanup is retried through WordPress cron and reported to administrators;
  the removed post stays hidden from actual post results even while cleanup is
  pending. Autocomplete metadata remains until cleanup succeeds.
- Approval and vector writes recheck their source so deletion during a slow AI
  call cannot recreate an orphan record.

There is no test-post cleanup command or automatic deletion of Render test posts.
Render test posts can remain there. The handoff is built from approved local JSON
and its validated vector package, never from the Render database.

## Analysis States And Recovery

| State | Meaning | Administrator action |
| --- | --- | --- |
| `queued` | Persisted draft awaiting its atomic claim, or a legacy queued job | Regenerate if a legacy job is stranded; status reads do not start work |
| `analyzing` | A worker atomically claimed the draft | Wait; a second worker cannot claim the same attempt |
| `ready` | Proposal passed validation and is ready for review | Review, revise, reanalyze, or approve |
| `held` | Proposal failed approval requirements | Correct the source or vocabulary, then regenerate |
| `error` | Analysis failed before producing a usable proposal | Correct the reported issue and retry |
| `approved` | Proposal was committed to the live discovery index | Edit or regenerate a separate revision; retry a pending vector on the latest record |

An `analyzing` draft is considered stalled after ten minutes. The editor and
fallback page then offer a fresh attempt. Each worker receives an incrementing
attempt number; a late response from an older attempt cannot overwrite newer
work. Duplicate submissions for the same WordPress post or canonical URL are
rejected before another AI request is started.

Manual generation requests do not depend on WordPress cron. Automatic publication
and legacy queued jobs use the one-time cron callback, with atomic claims to
prevent duplicate processing. Verify WordPress cron before the first Automatic
publication, or select Manual until the runner is ready.

Allow sufficient HTTP/proxy time for foreground generation: the upstream request
has a 180-second timeout and may retry once if structured output is truncated.
A timeout is reported as a failure, not approval-ready metadata. Reload status
before retrying after a browser/proxy disconnect, because PHP may have completed
the request. A fatal interruption remains recoverable through the ten-minute
stalled-attempt check. Manual generation never automatically approves or indexes
a proposal.

Prompt version 9 supplies the exact description/summary opening-verb list from
`Post_Ingestion_Proposal_Validator` to the model. The generation instructions and
validator therefore use one source of truth for this house-style rule. Invalid
output still requires regeneration; this change does not add automatic paid
retries or bypass validation. Automatic mode uses the same validator.

## Security And Data Retention

- Every editor REST action requires an authenticated publisher who can
  edit the specific post.
- WordPress REST nonces protect browser requests; the fallback forms use
  action-specific nonces.
- REST responses use `Cache-Control: no-store` and never include retained full
  post text.
- Full post text exists only in a pending ingestion draft and is deleted after
  approval. It is not included in the portable vector package.
- API errors shown to publishers are sanitized and do not expose the key.

## Verification

Run static checks from the plugin directory:

```powershell
cd wordpress-plugin\ehrman-blog-discovery
composer check
```

Build or refresh the production-equivalent WordPress/MariaDB stack:

```powershell
.\wordpress-production\setup-production-test.ps1
```

Run the server-side regression suite with an available Python runtime:

```powershell
.\wordpress-production\verify-production-test.ps1 `
  -PythonExecutable 'C:\path\to\python.exe'
```

The regression suite covers the Automatic default, saved Manual preferences,
per-post overrides saved during REST publication, scheduled publication,
restored drafts and previously published posts, automatic approval and vectors, duplicate-job
protection, permission/configuration changes, and failure recovery. It also covers
editor authorization, completed foreground responses,
timeout recovery, read-only status requests, duplicate prevention, atomic worker claims, stale-job
recovery, attempt fencing, full-text redaction, source-change detection,
inline approval validation, revision checks, audit relationships, vector
failure recovery, native-post ownership, publication visibility, restoration,
and deletion during an in-flight embedding request. It uses a shared placeholder
key and does not make a paid AI request.

The API recovery tests simulate invalid credentials (401), insufficient
credit and rate limiting (both 429), and a connection lost after sending
the request. Each case runs during metadata generation, post vector creation,
Ask AI question embedding, and result review. They check that retrying a
failed step does not repeat an already successful step. A failed review
returns broader matches; failed metadata generation requires publisher
review after regeneration. Failed vector creation retains the approved
metadata for a vector-only retry.

These tests count requests, check recorded attempts and verify that provider
details do not appear in reader notices or publisher drafts. They cannot
determine whether a provider billed an interrupted request. If no usage
was returned, check the provider's records before treating that call as free.

The audience tests simulate WordPress tag assignment and removal errors.
Preview tests use WordPress's shortcode parser with simulated access decisions
for both supported rule formats. Text appended after the closing shortcode
is outside the protected section until the publisher updates the cutoff.
Verify the actual access rules and public preview as a visitor and as members
of each tier on a staging site configured like production.

The repository's `wordpress-production/verify-all.ps1` runs
`tests/post-publishing-flow.php` only on its disposable site. It follows
immediate and scheduled posts from draft and proofreading to automatic
approval, vector creation, Browse Topics, Keyword Search, and Ask AI.
It waits just over a minute for the future publication, then invokes
`wp-cron.php` without a signed-in user for each due test event. This checks
WordPress scheduling and processing, not whether a host starts cron regularly.
The external AI responses are simulated; retrieval uses the real test index.

The same isolated suite also runs
`tests/post-ingestion-editor-ui.cjs` and `tests/post-ingestion-revision-ui.cjs`
on its isolated WordPress site. The revision checks use a synthetic vector and
intercept regeneration, so they do not make paid API calls. These
browser checks use real editor components with mocked ingestion responses to
verify progress, inline text edits, overall approval, regeneration, failure recovery,
combined keywords, and desktop/mobile layouts without paid API calls.

`wordpress-production/verify-render-rebuild.ps1` is also entirely local. It
verifies one-time initial seeding, preservation of database-only editorial data
through container recreation and repeated initialization, and rejection of
test-post vectors from the approved local handoff package. It does not deploy
to Render or change the normal local demo.

Before production acceptance, also perform one controlled end-to-end analysis
with the configured OpenAI project, review and approve its proposal, confirm its
vector is current, and verify that the post appears through Browse Topics,
Keyword Search, and Ask AI.

## Historical Verification Records

Retain these as evidence of the versions tested at the time. Final acceptance
must rerun the required checks against the exact release, data, and extracted
developer-test archive being delivered. These records do not describe current
local or Render deployment state.

### Local Verification: November 7, 2026

Plugin 0.10.11 and schema 1.11.0 passed all 30 stages of the full local regression
suite, including PHPCS, PHPStan, the extracted developer-test package, clean
installation, editor/browser tests, database integrity, and backup/restore.
All 22 approved baseline searches retained their results and order; all 4,016
title-and-summary vectors remained current. Private evidence is in
`.tmp/full-regression/fb3c06fb0f3f4b0bb34fd81cae402b17/`.

The separate local rebuild rehearsal passed initial seeding, rejection of an
extra test-post vector without replacing the approved package, and preservation
of database-only editorial data across container recreation and repeated
initialization. All 18 discovery tables matched before and after. Private
evidence is in `.tmp/render-rebuild/6efcf96456d645f1b12da9864da90b42/`.

The normal local demo and Render were not changed. No Render test posts were
deleted, and no paid AI calls, commits, pushes, or deployments were performed.
Live API and Render acceptance testing remains deferred until authorized.

### Default Approval Verification: November 7, 2026

Plugin 0.10.12 defaults to database-managed approval without a source-mode
override. All 17 configuration cases and all 30 full regression stages passed
on MariaDB. Coverage includes actual inline approval with the setting unset,
the explicit JSON lock, initial installation under the default, verified no-op
reruns, and rejection of attempts to replace later editorial data. Evidence:
`.tmp/full-regression/c0cda2eea910469ebb8cce38aafd754d/`.

The local rebuild rehearsal also passed with the source-mode variable omitted:
4,446 posts and 4,016 vectors were seeded, test-post vectors were rejected from
the approved package, and all 18 discovery tables were preserved across restart
and repeated initialization. Evidence:
`.tmp/render-rebuild/32890fab0cbe43cead26ec14e6682924/`.
The normal local demo retains its explicit JSON override. No deployment,
commit, push, real AI request, or change to Render test posts was performed.
