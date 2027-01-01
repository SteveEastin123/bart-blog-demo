# Ehrman Search Developer Reference

**Ehrman Blog Search 1.0.0** | Database schema **1.16.0** | Revised December 31, 2026

## 1. Architecture

Start with [section 2.3](#23-find-a-screen-in-the-source) for screen code, [section 6](#6-maintenance-reference) for troubleshooting or [section 7](#7-source-file-inventory) for the file inventory. For installation, site configuration and theme styling, use the **Installation and Integration Guide**.

### 1.1 How the plugin fits into WordPress

WordPress owns the article. Ehrman Blog Search maintains a separate search record for it in the same database. Readers search that index through Browse Topics, Keyword Search or Ask AI. Selecting a result opens the article at its stored URL.

<!-- architecture -->

The three paths share the index. The initial installation loads supplied metadata and vectors without calling OpenAI. After launch, a publisher can approve new metadata manually or let a scheduled job do it. Ask AI compares a numeric representation of the question, called a vector, with vectors built from article titles and summaries.

### 1.2 Who controls what

| Component | Responsibility |
| --- | --- |
| WordPress and the active theme | Save and schedule articles, manage authors, revisions and media, and display pages. |
| Ehrman Blog Search | Customize the editor, assign audience tags, add preview shortcodes on request and maintain the search index. |
| Membership rules and shortcode handlers | Decide how much of the article each visitor can read. A search result does not establish access. |
| OpenAI | Generate proposed metadata, create vectors and review Ask AI candidates. The plugin makes requests from the server. |

<!-- page -->

## 2. Code organization

Both `ehrman-blog-search.zip` and `plugin-source.zip` use `ehrman-blog-search/` as the plugin root. The installable ZIP includes the built assets. The server needs neither Composer nor Node.js.

### 2.1 Startup and request handling

1. **Activation.** `ehrman-blog-search.php` loads `src/Core/Autoloader.php` for the `EhrmanBlogDiscovery` namespace. `Activator::activate()` installs tables and resets the page version without importing data.
2. **Startup.** On `plugins_loaded`, `Plugin::register()` checks the schema, records `ehrman_discovery_plugin_version` and registers menus, editor tools, jobs, shortcodes and REST routes.
3. **Pages.** On `init`, the plugin checks managed pages if `ehrman_discovery_pages_version` differs from the plugin version.
4. **Requests.** Controllers call feature services. For example, keyword suggestions pass through `Search_REST_Controller`, `Search_Service` and `Search_Suggestion_Service`.

**Schema upgrades.** Back up first. `Database::maybe_upgrade()` runs `install()` if `ehrman_discovery_schema_version` is below `EHRMAN_DISCOVERY_SCHEMA_VERSION`. It updates tables with `dbDelta()`, migrates legacy browse data and draft usage totals, then records the schema version. A plugin update does not necessarily change the schema version.

**Removal.** `uninstall.php` preserves the tables and data. Reinstalling does not reset the index.

### 2.2 Source folders

| Location | Responsibility |
| --- | --- |
| `src/Core/` and `src/Http/` | Startup, schema, assets, WordPress pages and menus, REST registration and request handling. |
| `src/Import/` | Read the supplied files, verify the installed data and match records to local articles. |
| `src/Ingestion/` | Add Post, preview cutoffs, analysis, approval, vectors and cleanup. |
| `src/Browse/` and `src/KeywordSearch/` | Manage and browse the hierarchy, suggest terms and rank matches. |
| `src/AskAI/` and `src/Analytics/` | Retrieve and review candidates, manage embeddings, record usage and report costs. |
| `src/Shared/` | Shared markup, templates, publication checks and credential lookup. |
| `templates/` and `assets/` | Admin and public views, JavaScript and CSS. See [section 6.5](#65-build-and-check-a-fix) before changing the public bundles. |

<!-- page -->

### 2.3 Find a screen in the source

Select a colored path for its entry in [section 7](#7-source-file-inventory). For post ownership and proofreading, see [section 4.2](#42-publish-now-or-on-schedule). To change who can view a screen, save changes or download a report, see [section 5.4](#54-changing-access-permissions). The **Installation and Integration Guide, section 8.2** lists the standard roles for each task.

| Blog Search menu | Entry point and related files |
| --- | --- |
| **Post Metadata** | `src/Ingestion/Post_Ingestion_Page.php` <br> `templates/admin/post-ingestion/page.php` <br> `assets/js/post-ingestion-review.js` |
| **Manage Topics** | `src/Browse/Topic_Organization_Page.php` <br> `templates/admin/search-organization.php` <br> `assets/js/search-organization.js` |
| **AI Analytics** | `src/Analytics/AI_Analytics_Page.php` <br> Ask AI: `templates/admin/analytics/dashboard.php` <br> Overview and Post Metadata: `templates/admin/analytics/costs.php` |
| **Settings** | `src/Core/Plugin.php`: `render_admin_page()` <br> `templates/admin/plugin-settings.php` <br> `assets/js/admin-settings.js` |
| **Guide & System Info** | `src/Core/Plugin.php`: `render_information_page()` <br> `templates/admin/plugin-information.php` |

| Posts menu | Entry point and related files |
| --- | --- |
| **Add Post / Edit Post** | `src/Ingestion/Post_Publisher.php`: `register()` <br> `assets/js/post-publisher.js` <br> `assets/css/post-publisher.css` |
| **All Posts** | Proofreading: `src/Ingestion/Post_Proofreading_Status.php` <br> Metadata: `src/Ingestion/Post_Ingestion_Admin_Status.php` |

`src/Core/Page_Controller.php` connects each search shortcode to its renderer.

| Public search pages | Entry point and related files |
| --- | --- |
| **Browse Topics** | `src/Browse/Browse_Page_Renderer.php` <br> `assets/src/js/browse-topics.js` |
| **Keyword Search** | `src/KeywordSearch/Search_Page_Renderer.php` <br> `templates/public/search/page.php` <br> `assets/src/js/keyword-search.js` |
| **Ask AI** | `src/AskAI/Semantic_Ask_AI_Page_Renderer.php` <br> `templates/public/ask-ai-semantic-question.php` <br> `assets/src/js/ask-ai.js` |

<!-- page -->

## 3. Data model

### 3.1 Three identifiers for one article

`src/Core/Database.php` defines the plugin tables. Each name below starts with the site's WordPress table prefix followed by `ehrman_`. For example, a site with prefix `wp_` uses `wp_ehrman_external_posts`. Read the prefix from the active installation.

The `external_posts` table holds the live search records for imported articles and posts indexed through the editor. Its name does not mean every article is remote.

| Column in `external_posts` | Use it for |
| --- | --- |
| `id` | The internal search record. Join to `post_id` in `post_topics`, `post_keywords` and `post_search_terms`. |
| `source_wp_id` | The original article identity. Match imported data and join to `post_embeddings.source_wp_id`. |
| `wordpress_post_id` | The explicit link to the local WordPress post. Join to the site's posts table by `ID`. A null link means the record is not managed through a local post. |

**Example:** An imported record might have internal ID 27 and source ID 812. Before linking, its topics refer to 27 and its vector refers to 812. The local post ID is still null. After a successful match, the plugin sets that link to 812. It does not change the internal ID, copy the article or rewrite the original URL.

### 3.2 Visibility and ownership

`Post_Visibility::ids_sql()` includes unlinked imports. Linked posts must have status `publish`. Search does not check membership. See the [public response fields](#what-a-signed-out-visitor-receives) in section 5.2.

- **Read-only import:** Without `wordpress_post_id`, only users with `manage_options` and `publish_posts` can view the record in Post Metadata. A matching source ID does not grant ownership.
- **Missing linked result:** Verify the local post still exists and is published. A trashed post can have intact search data without appearing in results.
- **Stale article details:** Editing an article does not regenerate its approved search record. Review the saved post and its metadata separately.

#### Ask AI vector coverage

Vector coverage counts records with a source ID, a summary and no Ignore topic, regardless of visibility. Example for the status check in **Installation and Integration Guide, section 7.1**:

```text
Content embeddings: 120 current of 120 eligible (0 missing, 0 stale, 0 obsolete).
```

**Missing** means an eligible article has no vector. **Stale** means a vector fails validation or no longer matches the title, summary, model or dimensions. **Obsolete** means the article is no longer eligible.

<!-- page -->

### 3.3 Relationships, work in progress and costs

#### Browse Topics and Keyword Search

| Tables | What they record |
| --- | --- |
| `browse_paths`, `subject_areas` | Each subject area belongs to a browse path. |
| `categories`, `subject_area_categories` | A link row pairs a subject area with a category. A category can be shared across subject areas. |
| `topics`, `topic_categories`, `topic_aliases` | A topic can belong to several categories. Aliases store alternate labels against a topic ID. |
| `keywords`, `post_keywords`, `post_topics` | Keywords and topics attach directly to search records. They are independent of WordPress membership tags. |
| `post_search_terms` | Normalized labels, kinds and weights used for matching. These rows are derived from searchable metadata. |

Reorganizing a topic changes how readers reach it. It does not rewrite article assignments or recreate vectors. The Manage Topics services validate relationship changes and guard deletion. Do not treat removing a relationship as a request to delete the item.

#### Metadata, vectors and usage

| Tables | What they record |
| --- | --- |
| `ingestion_drafts` | The analysis input, proposal, approval state, revision parent and vector status. This table also holds approved history. It is distinct from WordPress post drafts. |
| `post_embeddings` | One vector per eligible source ID, with its model, dimensions, text fingerprint and magnitude. A title or summary change can make the vector stale. |
| `ai_requests`, `ai_refinements` | Ask AI submissions and the associated candidate reviews. |
| `ai_usage` | Usage events and estimated charges. Metadata attempts are accounted for separately from the editable proposal. |

**Cost reports:** A question can require both a vector and a review. An article can require multiple attempts. `AI_Pricing` estimates charges at the time of each request. Reports use those recorded amounts, so a price change does not alter past totals.

> Treat database exports as private. Draft inputs can contain protected article text and transcripts, and analytics can include readers' questions.

<!-- page -->

### 3.4 Where WordPress stores editor settings

The editor uses WordPress tags, post content, post metadata and site options. These are separate from the search records in [section 3.3](#33-relationships-work-in-progress-and-costs). For a single article, start with its local WordPress ID.

#### Values for one article

| Editor feature | WordPress storage |
| --- | --- |
| Audience | The `post_tag` taxonomy holds the Gold or Platinum tag. All Users means neither audience tag is assigned. Other tags are independent. |
| Public Preview Cutoff | The opening and closing shortcodes are part of `post_content`. The plugin stores cutoff state in `_ehrman_public_preview`. |
| Proofreading Status | `_ehrman_proofreading_status`. Only `complete` displays Complete. Missing or unknown values display In Progress. |
| Audio/Video Transcript | `_ehrman_metadata_transcript` stores private analysis text. `_ehrman_metadata_needs_text` flags missing text for the worklist. |
| Metadata Generation | `_ehrman_metadata_mode` selects `manual` or `automatic`. A missing override or `inherit` uses the site default. |
| Scheduled publication | `_ehrman_metadata_publisher` identifies the publisher whose permissions the plugin can check when the post goes live. |

Read post metadata with `get_post_meta()`. The article's content and tags are not post metadata.

#### Site defaults in Blog Search > Settings

| Setting | WordPress option |
| --- | --- |
| Metadata Generation | `ehrman_ingestion_default_mode` (Automatic on a new site) |
| Public Preview Cutoff | `ehrman_public_preview` for the cutoff defaults and `ehrman_public_preview_shortcodes` for the codes |
| Additional Settings and Audio/Video Transcript panels | `ehrman_publisher_additional_panel` and `ehrman_publisher_transcript_panel` |
| Allow Deletion | `ehrman_organization_deletion` |

**Example:** If a post uses Manual while the site uses Automatic, check the post override first. Changing the site default does not override an explicit selection or regenerate published posts.

<!-- page -->

### 3.5 Read a metadata job's status

**Find the right version.** For a linked article, look up `ingestion_drafts` by `wordpress_post_id`. The highest draft `id` is **Latest**. Post Metadata normally shows only this version. For imported records, see [section 3.1](#31-three-identifiers-for-one-article).

**Version history** shows earlier versions as read-only. If the latest version is approved, it supplies the search metadata. While a revision is pending, `revision_parent_id` identifies the **Approved version in use**. A failed revision does not replace it.

#### Three fields describe one job

| Field | Meaning |
| --- | --- |
| `status` | Progress of the proposal: `queued`, `analyzing`, `ready` or `held` for review, `approved` or `error`. |
| `automatic_status` | The background job: `queued`, `running`, `complete` or `attention`. An empty value does not indicate an active automatic job. |
| `embedding_status` | Vector state: `not_requested`, `pending`, `complete` or `not_applicable`. A failed first attempt stays `pending` with an `embedding_error`. |

#### How the screens report status

The Post Metadata list, detail view and editor use the same status labels for a given draft. **Posts > All Posts** also flags problems with the saved article.

| Stored condition | What the publisher sees and what to check |
| --- | --- |
| Automatic job `queued` or `running` | **Generating** takes priority even while finishing the vector. See [section 6.3](#63-trace-a-stalled-automatic-job). |
| No automatic job update for 10 minutes or more | **Failed** in Post Metadata and **Needs attention** in All Posts. The worker might still be running. |
| `ready` or `held`, no active job | **Needs approval**. All Posts shows **Needs reanalysis** if the saved article changed. |
| `approved` with `pending` or `error` after processing | **Failed** in Post Metadata, **Needs attention** in All Posts. For a pending vector, retry only the vector. |
| `approved` with `complete` or `not_applicable` | **Complete** after processing. A post assigned to Ignore needs no vector. |

Compare `src/Ingestion/Post_Ingestion_Worklist.php` with `src/Ingestion/Post_Ingestion_Admin_Status.php`. **Not generated** or **Needs text** can mean no job has started.

<!-- page -->

## 4. Workflows

### 4.1 Import and link existing articles

**Import** loads search records. **Linking** connects them to WordPress posts without granting edit access. `Post_Ingestion_Access` checks permissions separately. See sections 4.3 and 4.4 of the Installation and Integration Guide.

#### Files in ehrman-data/

| File | Role during import |
| --- | --- |
| `ehrman_post_search_index.json` | Article identities, URLs, display metadata and assignments. |
| `ehrman_post_topics.json` | Topic vocabulary and category relationships. |
| `ehrman_post_categories.json` | Category definitions and topic order. |
| `ehrman_post_subject_areas.json` | Subject areas and their category relationships. |
| `ehrman_post_embeddings.jsonl.gz` | Compressed JSON Lines: a header and one title-and-summary vector per eligible post. |

#### How the plugin verifies the data

1. `Data_Installer` validates the documents and their relationships. `Embedding_Index_Transfer` checks the vector format, model, dimensions, content hashes and coverage. Posts without an eligible summary need no vector. Do not compare vector count to total article count.
2. The installer saves the data, vectors and a record of the installation together. `Installation_Verifier` compares the installed data with the package. Run this check before editorial work changes the index.
3. `Post_Link_Plan` looks for a published article at the original WordPress ID. It compares normalized titles and the path and query relative to each site's root. The source hostname can differ from the sandbox hostname.
4. `Post_Linker` checks the reviewed fingerprint before applying matches. If the plan has changed, review a fresh preview. Linking an import gives publishers an approved starting record without charging for generation.

**When a match fails:** Compare the source ID, publication status, title and relative URL on the selected site. Do not change a live permalink or edit the imported URL to force a match. If the sandbox lacks the original posts, leave the imports unlinked.

<!-- page -->

### 4.2 Publish now or on schedule

`Post_Publisher` customizes the classic editor. WordPress still saves the article, featured image, media, revisions and schedule.

#### Check access for this article

- **Add Post and metadata:** `src/Ingestion/Post_Ingestion_Access.php` checks `publish_posts` and `edit_post`. Authors normally manage their own posts. Editors and Administrators can also work on others' posts with `edit_others_posts`. Setting Audience requires permission to assign tags.
- **Proofreading:** Viewing or changing the status requires `edit_post` for that article. A narrator who needs to see other authors' drafts normally needs Editor access.
- **Unlinked imports:** See [section 3.2](#32-visibility-and-ownership) for the read-only exception and **Installation and Integration Guide, section 8.2** for the full permissions table.

#### What the editor saves

- **Audience:** `Post_Publisher_Audience` reads the Gold and Platinum WordPress tags. A change adds the selected tag before removing the previous one. Switching to All Users removes the audience tags, not unrelated tags. An unchanged selection preserves existing tags.
- **Proofreading:** `Post_Proofreading_Status` saves an internal status. It tells the audio team when a draft is ready. It does not authorize publication or start metadata generation.
- **Public Preview Cutoff:** `Post_Public_Preview_Content` finds the requested word or paragraph boundary. An explicit editor action inserts, moves or removes the shortcodes. Saving alone does not request a new cutoff.
- **Text for analysis:** `Post_Metadata_Text` keeps a private transcript separate from the displayed article. Automatic first publication or scheduling needs usable text. If a media-only article lacks it, the editor can retain a draft instead. The plugin does not transcribe the media.

#### What starts generation

**Manual:** Publishing makes the saved article available for a publisher to analyze and review. The editor and the Post Metadata screen use the same ingestion services.

**Automatic:** On first publication, `Post_Ingestion_Automation::after_save()` checks the selected mode and publisher permissions. It queues one job for the saved post. WordPress can finish the request before the job runs. Ordinary updates, autosaves and restores do not trigger another automatic run.

**Scheduled:** The plugin records an authorized publisher when the article is saved. If WordPress later publishes the scheduled post without a logged-in user, the job can use that saved identity. The worker rechecks permission and source content before analysis.

> For posts scheduled before installation, check Post Metadata when they go live. See section 6.3 of the Installation and Integration Guide for how to handle missing metadata.

<!-- page -->

### 4.3 Generate, approve and revise metadata

#### From saved post to searchable record

1. **Read the source.** `Post_Ingestion_Post_Source` prepares the saved article and any transcript. The vocabulary reader supplies topics and keywords.
2. **Generate a proposal.** `Post_Ingestion_Analyzer` sends the input to OpenAI. `Post_Ingestion_Proposal_Validator` checks the response. The live index has not changed.
3. **Request approval.** A publisher or the automatic worker submits a ready proposal. A held proposal needs review. `Post_Ingestion_Review_Workflow` checks the following before writing.

#### What changed since generation?

- **Article:** Compare the saved ID, title, URL, author, publication date and normalized text, including any transcript. If the source changed, regenerate from the saved post.
- **Proposal:** If someone edited the proposal, reload it before approving. If the live record changed underneath a revision, cancel the revision and start from the current approved version.
- **Vocabulary:** `_termVersions` in `proposal_json` records selected topic and keyword definitions. A changed definition still in use requires regeneration. Unrelated terms and keyword counts do not. Older drafts without these fingerprints use the full `taxonomy_version` check. See [section 6.4](#64-locate-the-failing-request).

#### When the vector is prepared

| Operation | Order of events and recovery |
| --- | --- |
| **First approval** | Save the metadata, then request the vector. If it fails, the metadata stays approved. Retry only the vector. |
| **Revision** | Prepare or reuse the vector before saving. If preparation fails, the previous metadata and vector stay live. Retry approval. |

The plugin can reuse a vector when the title and summary fingerprint, model and dimensions still match. An article assigned to `Ignore` does not require a vector.

`Post_Ingestion_Approval_Writer` rechecks selected topics under lock and saves the record, relationships and search terms in a transaction. Success invalidates the search caches.

#### Unpublishing and permanent deletion

`Post_Ingestion_Lifecycle` cancels pending work when the post leaves publication. Trash hides a linked result but keeps the approved record. Permanent deletion removes the explicitly linked record, assignments, terms, vector and metadata drafts. It does not delete vocabulary or unrelated imports. Failed cleanup has a separate retry hook.

<!-- page -->

### 4.4 Return search results

#### Browse Topics

`Browse_Service` reads the hierarchy and post counts. `Browse_Page_Renderer` displays them. A topic can appear under several categories. Check its links in Manage Topics before changing the renderer.

#### Keyword Search

`Search_Service` interprets terms and filters. `Search_Post_Repository` loads matches. `Search_Post_Ranker::sort()` orders results, while `Search_Suggestion_Service` ranks suggestions separately.

These two search paths read the local index. They do not need a live OpenAI request.

#### Ask AI

1. **Prepare the question.** `Semantic_Ask_AI_REST_Controller` passes it to `Semantic_Search_Service`. The service reuses a cached question vector or requests one from `Embedding_Service`.
2. **Find candidates.** `Semantic_Post_Repository` supplies article vectors and term assignments. `Semantic_Post_Ranker::semantic_matches()` compares eligible article vectors with the question vector.
3. **Combine the rankings.** `hybrid_rank()` combines three ordered lists. The service takes up to 100 candidates from the combined list. These are the broader matches.
4. **Review the candidates.** `AI_Candidate_Reviewer` uses titles and summaries to select a narrower set. The controller checks visibility again and returns broader matches if review fails or selects none.

#### Why an article can move up or down

| Signal | How it affects the broader matches |
| --- | --- |
| Meaning (weight 1.0) | Similarity between the question vector and each article's title-and-summary vector. |
| Wording (weight 0.8) | Matching question words in titles and summaries. For the same word, the title contribution is three times the summary contribution. Common words count less. |
| Assigned terms (weight 0.6) | Matches against assigned topics, aliases and keywords. |

These weights apply to **rank positions**, not percentages of the final score. The title advantage applies only to wording. It does not triple an article's overall relevance.

**Diagnostic shortcut:** If an article is in broader matches but missing from the narrower set, inspect the review before changing ranking. If it is absent from both, start with eligibility and retrieval. See [section 6.2](#62-search-topics-and-reporting).

<!-- page -->

### 4.5 Distinguish cached and fresh results

Ask AI can reuse two different pieces of work. The plugin still ranks the current candidates for each question. A cached question vector is not a cached list of results.

| WordPress transient | When the plugin can reuse it |
| --- | --- |
| Question vector | The question, embedding model, dimensions and cache version match. The stored vector must have the expected number of dimensions. |
| Candidate review | The question, prepared candidate list, review model, review prompt version and cache version match. Changing the list or its order can require a new review. |

Both entries have a **one-day lifetime** and can disappear earlier. A repeated question can reuse one stage and incur charges for the other. A zero-cost request does not by itself indicate a reporting defect.

#### What makes earlier entries obsolete

`src/AskAI/AI_Search_Cache.php` builds both keys. `AI_Usage::invalidate_search_caches()` advances the shared version. Future requests use different keys; old entries may still exist until they expire.

- Successful approval, changes to organization links and removal of a linked article can advance this version.
- Editing article text alone does not update its approved summary. Clearing a cache cannot repair an outdated search record.
- The stored article vectors in `post_embeddings` are not these transients. A cache miss does not mean an article vector needs rebuilding.

#### Trace one question

1. With approval for AI charges, repeat the same sandbox question without changing the index. Record the response's `request_id` and `refinement_id` for each attempt.
2. Match `ai_requests.request_id` to `ai_refinements.request_id`. Compare the two cache-hit fields, the review outcome and the corresponding usage events. A failure before review can leave no review row.
3. If the question vector is reused but the review is not, compare the candidates and the review prompt version. For changed review instructions, check `AI_Candidate_Reviewer::prompt_version()`. A browser refresh does not invalidate a server-side transient.

> Do not reset analytics, flush the entire site cache or rebuild the vector index to test a single question. Use [section 6.4](#64-locate-the-failing-request) to distinguish a failed request from a successful fallback.

<!-- page -->

## 5. Integration points

### 5.1 WordPress hooks and scheduled work

If a control is missing or a job does not start, check the hook before changing a template. Lower priority numbers run first on the same hook.

#### Startup and menus

| Hook or route | What the plugin does |
| --- | --- |
| `plugins_loaded` | `Plugin::register()` calls `Page_Controller::register()` to register search shortcodes. |
| `init` (20) | `Plugin::maybe_ensure_pages()` checks the stored version and sets up managed pages if needed. |
| `admin_menu` | `Admin_Menu::add_pages()` registers Blog Search and its submenu callbacks. See [section 2.3](#23-find-a-screen-in-the-source). |
| `rest_api_init` | `Rest_Controller::register_routes()` registers search and editor endpoints. See [section 5.2](#52-form-submissions-and-rest-requests). |

#### Editing and publication

| Hook or route | What the plugin does |
| --- | --- |
| `edit_form_after_editor` | Display the transcript field (4), then the cutoff panel (5). |
| `post_submitbox_misc_actions` | Display Audience (15), Proofreading Status (20) and Metadata Generation (30) in the Publish pane. |
| `wp_after_insert_post` | Save preferences (5), record cutoff state (6), save proofreading (7), refresh text readiness (10) and check for first publication (20). |
| `ehrman_ingestion_process_draft` | Run a one-time WP-Cron job for a metadata draft ID, not a WordPress post ID. |
| `transition_post_status`, `deleted_post` | `Post_Ingestion_Lifecycle` handles publication changes and permanent deletion. |

#### Command line

`Plugin` registers `src/Import/Cli_Command.php` under `wp ehrman-discovery`. Installation uses `install-data`, `status` and `link-posts`. The separate `embeddings` build can incur charges and is not part of installation.

<!-- page -->

### 5.2 Form submissions and REST requests

The editor and `assets/js/post-ingestion-progress.js` use REST. Without JavaScript, the progress form uses `admin-post.php`.

#### Administrative actions

| Hook or route | Where the request goes |
| --- | --- |
| `admin_post_ehrman_ingestion_*` | `Post_Ingestion_Admin_Actions` handles Post Metadata forms. |
| `load-{screen}` | `Topic_Organization_Page::save()` or `Post_Ingestion_Page::prepare_progress()`. |
| `admin_post_ehrman_organization_export` | `Organization_Export_Page` checks Manage Topics access for both PDF and CSV. |
| `wp_ajax_ehrman_public_preview` | `Post_Public_Preview::editor_action()` handles cutoff changes in the editor. |
| `wp_ajax_ehrman_post_video` | `Post_Video::preview()` handles video preview requests. |
| `GET` or `POST` on `/wp/v2/settings` | `assets/js/admin-settings.js` uses the WordPress settings endpoint, outside the plugin namespace. |

#### REST namespace: ehrman-discovery/v1

Use the URLs supplied by WordPress. The first three rows are public. The last two require post access.

| Hook or route | Purpose |
| --- | --- |
| `GET /status` | Plugin and schema versions, database connectivity, import state and table counts. |
| `GET /suggestions`, `GET /search` | Suggest terms and return matching articles. |
| `POST /semantic-search` | Submit an Ask AI question and return ranked results. |
| `GET /ingestion/post/{id}` | Protected: read metadata status for a local post. |
| `POST /ingestion/post/{id}/{action}` | Protected: `analyze`, `reanalyze`, `approve`, `edit-metadata`, `retry-embedding` or `cancel-revision`. |

`Post_Ingestion_REST_Controller` checks access to the local post. Cookie-authenticated editor requests also require a WordPress REST nonce.

Next: [Public response fields](#what-a-signed-out-visitor-receives), [Ask AI request limit](#ask-ai-request-limit) and [AI Analytics actions](#ai-analytics-actions).

<!-- page -->

### 5.2 Form submissions and REST requests (continued)

#### What a signed-out visitor receives

The plugin checks publication status, not membership. Check the public response as well as the screen.

| Hook or route | Public response |
| --- | --- |
| `GET /suggestions` | Labels, normalized terms, post counts, modes, topic flags and descriptions. |
| `GET /search` | Matching `posts`, terms, sort order, counts and pagination. |
| `POST /semantic-search` | `posts`, `broader.posts`, scores, counts, review outcome, notice and request IDs. |

**Article fields.** Both search routes return the matching `external_posts` fields: `id`, `source_wp_id`, `wordpress_post_id`, `title`, `url`, `url_hash`, `author`, `date_text`, `published_at`, `description` and `search_summary`. Ask AI removes the vector, its magnitude and its content fingerprint.

**Treat summaries as public.** `assets/src/js/results.js` displays `description`, but visitors also receive `search_summary` for restricted articles. Post bodies and transcripts are not result fields.

#### Ask AI request limit

Except in `local` environments, `src/Http/Semantic_Ask_AI_REST_Controller.php` counts requests by `REMOTE_ADDR`. Each accepted request restarts a five-minute timer. After 20 requests, further requests return **429** until the timer expires. A 429 does not restart it. Behind a proxy, check whether readers share an address.

#### AI Analytics actions

`src/Analytics/AI_Analytics_Page.php` registers these actions on `admin-post.php`. Both require `manage_options` and an action-specific WordPress nonce.

| Hook or route | Handler and effect |
| --- | --- |
| `admin_post_ehrman_ai_analytics_csv` | `export_csv()` passes the selected dataset and filters to `AI_Analytics_Exporter`. |
| `admin_post_ehrman_ai_analytics_reset` | `reset_test_analytics()` delegates to `AI_Analytics_Reset_Handler`. It deletes active Ask AI questions and linked reviews and usage, then invalidates search caches. |

**Reset is destructive.** It is not limited to the displayed date range or to sample questions. It leaves post metadata costs and retired search methods intact. See [section 5.4](#54-changing-access-permissions) to change export access separately.

<!-- page -->

### 5.3 Membership, theme and OpenAI

#### Membership and public previews

The Gold and Platinum tags are standard WordPress post tags. Preview shortcodes are stored in the article. The site's shortcode handlers control the call to action and protected text. These are separate decisions: choosing All Users does not remove an existing preview cutoff.

Before changing either path, review the existing editor extensions and site rules. See section 5.3 of the Installation and Integration Guide for setup. Use the **Audience and scheduling** and **Public Preview Cutoff** checks in the Testing Guide to verify reader access.

#### Theme and public search pages

Use the theme or page builder for page layout and navigation. A Search menu can group all three pages without changing their URLs. For fonts, colors and spacing, load site CSS after the plugin stylesheet and scope it to `.ebd-discovery`. See Installation and Integration Guide sections 5.1 and 5.4 for examples.

For controls or result markup, follow the renderer and template in [section 2.3](#23-find-a-screen-in-the-source). Preserve the classes and data attributes used by the scripts. [Section 6.5](#65-build-and-check-a-fix) explains when to rebuild public assets.

#### OpenAI and scheduled work

`OpenAI_Credentials` resolves the server-side key. The web process and any separate scheduled worker both need access. See sections 5.2 and 8.3 of the Installation and Integration Guide for setup and model defaults.

| Request | Data used |
| --- | --- |
| Metadata generation | Saved article text, including protected content, any transcript and the vocabulary used to classify the post. |
| Embedding | A reader's question or the title and summary of an eligible article. Both sides need a compatible model and dimensions. |
| Candidate review | The question and candidate article information, including titles and summaries. |

**Queued but not running:** Verify that the event runs, the draft still exists and its publisher still has access. After a failed run, check the saved source and the recorded error. Do not republish to retry.

> Keep API keys, transcripts and private article text out of debugging output.

<!-- page -->

### 5.4 Changing access permissions

A WordPress **role** groups permissions. A **capability** is the permission the code checks. For example, Editors can read AI reports because they have `edit_others_posts`. Downloading those reports requires a different capability, `manage_options`, which Editors normally lack.

**Start with the action, not the menu.** Check the code that displays the control and the code that handles the request. Hiding a button does not prevent a direct request. Showing it does not authorize the action.

#### Where the plugin checks access

| Activity | Current rule and source |
| --- | --- |
| Open Blog Search, Post Metadata or Guide & System Info | `src/Core/Admin_Menu.php` uses `publish_posts` for these entries. See `add_pages()` and `view_capability()`. |
| Edit a post with the custom form or manage its metadata | `src/Ingestion/Post_Ingestion_Access.php`: `can_manage()` requires `publish_posts` and `edit_post` for that post. For unlinked imports, see [section 3.2](#32-visibility-and-ownership). |
| View or change Proofreading Status | `src/Ingestion/Post_Proofreading_Status.php` checks `edit_post` for the individual post, including when displaying the status in All Posts. |
| View Manage Topics or AI Analytics | `src/Core/Admin_Menu.php`: `view_capability()` accepts `edit_others_posts` or `manage_options`. |
| Export the topic structure | `src/Browse/Organization_Export_Page.php` uses the same permission as viewing Manage Topics for PDF and CSV. |
| Change topics, categories or subject areas | `src/Browse/Topic_Organization_Page.php` and the relevant service check `manage_options`. Deletion also requires Allow Deletion and the relationship safeguards. |
| Change publishing defaults | `src/Core/Plugin.php`: `render_admin_page()` requires `manage_options`. WordPress also checks access when saving through `/wp/v2/settings`. |
| Export AI reports or reset analytics | `src/Analytics/AI_Analytics_Page.php` checks `manage_options` for exports. `src/Analytics/AI_Analytics_Reset_Handler.php` checks it separately for reset. |

Do not grant `manage_options` just to enable one download. The [export example](#example-allow-editors-to-export-metadata-costs) shows how to change only that action. Check custom roles too: a capability check applies to everyone who has that capability.

<!-- page -->

### 5.4 Changing access permissions (continued)

#### Example: Allow Editors to export metadata costs

**Example only.** In this release, Editors can read all three AI Analytics tabs but cannot export either CSV. Suppose the site owner wants Editors to download metadata costs without exporting readers' questions or resetting analytics. This requires a code change, not a Blog Search setting.

1. **Define one export rule.** In `src/Analytics/AI_Analytics_Page.php`, add a shared check such as `can_export( $dataset )`. Keep both exports available to users with `manage_options`. For other users, require both `current_user_can( 'edit_others_posts' )` and `'post-metadata' === $dataset`.
2. **Enforce it in the handler.** In `export_csv()`, read `$request->query_value( 'dataset' )` once. Apply the shared check to that value and pass the same value to the exporter. Keep the HTTP 403 response for denied requests and the `ehrman_ai_analytics_csv` nonce check. A valid nonce alone does not grant access.
3. **Match the buttons to the rule.** Use the same check for **Export metadata costs CSV** in `templates/admin/analytics/costs.php` and **Export questions CSV** in `templates/admin/analytics/dashboard.php`. Do not change the reset control or its handler.

**Check the default.** `src/Analytics/AI_Analytics_Exporter.php` exports questions when `dataset` is missing, empty or set to `questions`. Allow these cases for Editors only if the site owner approves both exports. Continue to reject unsupported datasets.

#### Verify the change in a sandbox

Use separate sessions and sample data. Check both the buttons and the download requests. These are the expected results **after the example change**, not the release defaults.

| Standard role | Expected result |
| --- | --- |
| Author | No AI Analytics menu. Neither CSV request returns a file. |
| Editor | All reports remain readable. Only the metadata costs CSV downloads. Question exports and reset remain unavailable. |
| Administrator | Both CSVs download with the selected filters. Reset remains restricted to Administrators. Do not run it to test downloads. |

In the Editor session, repeat the costs request with `dataset=questions`, an empty value and no dataset parameter. Keep the Editor's valid nonce. Each request must return **403** without a file. Separately, confirm that a costs request without a valid nonce fails.

Before release, update the role table, Publisher Guide and role tests. See [section 6.6](#66-package-and-verify-the-repair).

<!-- page -->

## 6. Maintenance reference

### 6.1 Publishing and metadata problems

Reproduce the issue in a private sandbox with the affected role. Record the post ID, time and screen. See [section 2.3](#23-find-a-screen-in-the-source) for files, [section 3.5](#35-read-a-metadata-jobs-status) for states and [section 6.6](#66-package-and-verify-the-repair) for retesting.

#### Editor and access

| Reported problem | Confirm the cause, correct it and retest |
| --- | --- |
| **Imported record is read-only** | Check `wordpress_post_id`. If unlinked, inspect `build()` in `src/Import/Post_Link_Plan.php`, resolve the mismatch and preview again. Otherwise check publication status and `Post_Ingestion_Access::can_manage()`. Verify access as the owner and another Author. |
| **Audience error or incorrect cutoff** | If access is uncertain, return the post to Draft and notify the administrator. <br> **Audience:** `save()` in `src/Ingestion/Post_Publisher_Audience.php` runs after WordPress saves the post. Tag errors do not undo publication. Check for missing or old tags. <br> **Cutoff:** Verify the codes and rule ID. Check `apply()` in `src/Ingestion/Post_Public_Preview_Content.php`. Test signed-out, Gold and Platinum access. |
| **Media post stays in draft** | Check `guard_publication()` in `src/Ingestion/Post_Metadata_Text.php`. A video URL alone is not analysis text. Add a summary or transcript and save. Verify Automatic can publish and the transcript stays private. |

#### Generation and approval

| Reported problem | Confirm the cause, correct it and retest |
| --- | --- |
| **Automatic mode did not run** | Check mode and publisher at first publication. Trace the job in [section 6.3](#63-trace-a-stalled-automatic-job). Retest with a new post, not an update. |
| **Generated proposal is rejected** | Read the rejection message. Compare `analyze()` in `src/Ingestion/Post_Ingestion_Analyzer.php` with `validate()` in `src/Ingestion/Post_Ingestion_Proposal_Validator.php`. Align the prompt and rule; bump `PROMPT_VERSION` in `src/Ingestion/Post_Ingestion_Settings.php` if instructions change. Verify a valid proposal reaches review. |
| **First vector fails** | The metadata stays `approved`. For a `pending` vector, read `embedding_error`. Fix the cause and choose **Retry Vector** in the editor or **Retry semantic vector** in Post Metadata. Verify completion. |
| **Revision vector fails** | Read the approval notice or REST error, not `embedding_error`. Check `approve()` in `src/Ingestion/Post_Ingestion_Review_Workflow.php`. Confirm the old version is live. Fix the cause, retry approval and verify the replacement ([section 4.3](#43-generate-approve-and-revise-metadata)). |

<!-- page -->

### 6.2 Search, topics and reporting

**First narrow the scope.** Check one known article against all three search tools. If it is absent everywhere, verify its search record and publication status in [section 3.2](#32-visibility-and-ownership). If the response is correct but the screen is not, inspect the renderer and scripts in [section 2.3](#23-find-a-screen-in-the-source).

#### Search results

| Reported problem | Confirm the cause, correct it and retest |
| --- | --- |
| **Topic missing from a category** | Compare the saved category links with `topic_categories`. Check `Topic_Organization_Page::save()` and `src/Browse/Topic_Organization_Service.php` for rejected links. Restore the intended link through Manage Topics. If saved correctly, trace `src/Browse/Browse_Service.php`. Check both the directory and public hierarchy. |
| **Suggestion or order is wrong** | Compare the response for the typed prefix with the search response after selection. Check active filters and sort order. Correct matching in `suggestions()` in `src/KeywordSearch/Search_Suggestion_Service.php` or ordering in `sort()` in `src/KeywordSearch/Search_Post_Ranker.php`. Verify both with the same terms. |
| **Article missing only from Ask AI** | Check its summary, Ignore assignment and vector. Compare broader and reviewed matches before changing `hybrid_rank()` in `src/AskAI/Semantic_Post_Ranker.php`. Repair a failed vector individually. Repeat the question and check the affected stage, not a fixed rank. |
| **Only broader matches appear** | Check `refined`, `notice` and the review row. A successful review can select no posts. For a failed review, follow `review()` in `src/AskAI/AI_Candidate_Reviewer.php` and [section 6.4](#64-locate-the-failing-request). Verify the next review succeeds, even if the selection remains empty. |

#### Administrative tools

| Reported problem | Confirm the cause, correct it and retest |
| --- | --- |
| **Delete is unavailable** | Editors have read-only access. For Administrators, check Allow Deletion and the item's blockers. Trace `preview()` in `src/Browse/Organization_Deletion_Service.php`. Confirm an assigned topic remains protected. |
| **Costs do not reconcile** | Match dates, attempts and cache hits before comparing totals. Follow `overview()` in `src/Analytics/AI_Cost_Report.php`. Correct the filter or grouping, not historical charges. Reconcile both detail tabs with Overview for the same dates. |

<!-- page -->

### 6.3 Trace a stalled automatic job

**Example:** An article published at 14:00 UTC is still waiting for metadata at 14:12. Find out whether WordPress scheduled a job, whether a worker claimed it and how far it got.

#### 1. Identify the attempt

In **Blog Search > Post Metadata**, note the WordPress ID. In a read-only sandbox database session, replace `wp_` with the site's table prefix and `812` with the local post ID.

```sql
SELECT id, wordpress_post_id, status, automatic_status,
       embedding_status, analysis_attempt, updated_at
FROM wp_ehrman_ingestion_drafts
WHERE wordpress_post_id = 812
ORDER BY id DESC LIMIT 5;
```

Draft `147` shows both states as `queued` and a last update of 14:00 UTC. After 12 minutes it is stalled. Check the scheduled event for **draft 147**, not **post 812**.

#### 2. Locate the last successful step

| Evidence | Next check |
| --- | --- |
| No draft | Check `after_save()` in `src/Ingestion/Post_Ingestion_Automation.php`. Inspect the mode, `_ehrman_metadata_first_publication` and `_ehrman_metadata_automatic_error`. Check the recorded publisher for a scheduled article. Do not remove the first-publication marker. |
| Both fields still `queued` | In `src/Ingestion/Post_Ingestion_Queue.php`, `schedule()` registers `ehrman_ingestion_process_draft` with the draft ID. Check the sandbox scheduler for that hook and argument. An overdue event suggests a scheduler problem. If absent, recheck the row and logs before assuming it never ran. |
| Automatic job: `running` | The worker claimed the draft. Follow `Post_Ingestion_Automation::process()`. Check publisher permissions, mode, source changes and the worker's API configuration. Inspect `error_message` locally. |
| `approved` with `pending` vector | Check `embedding_error`. If the worker has finished, fix the cause and retry only the vector. See [section 3.5](#35-read-a-metadata-jobs-status). |

#### 3. Recover once and verify

Restore the scheduler if needed. Recheck the row: a late worker may have finished. If idle and unresolved, recover through Post Metadata. Never edit status fields or republish to retry. With charges approved, test immediate and scheduled publication in the sandbox. Confirm each eligible Automatic post has one live record and one current vector.

<!-- page -->

### 6.4 Locate the failing request

Record the endpoint, method, HTTP status, error code and time. Check browser and worker logs. Match draft IDs ([section 6.3](#63-trace-a-stalled-automatic-job)) or request IDs ([section 4.5](#45-distinguish-cached-and-fresh-results)). Keep rows, headers, keys, questions and article text private.

#### Editor and metadata errors

HTTP codes below apply to `src/Http/Post_Ingestion_REST_Controller.php`, not form redirects.

| Code or message | Interpretation and next action |
| --- | --- |
| `ehrman_ingestion_forbidden` | **403.** Check `publish_posts` and `edit_post`. |
| `ehrman_ingestion_analysis_active` | **409.** Reload. Check worker status and permissions. |
| `ehrman_ingestion_review_changed` | **409.** Reload the proposal. If the live version changed, cancel and restart the revision. |
| `ehrman_ingestion_unpublished` | **409.** Check that the linked post is published. |
| `ehrman_ingestion_source_changed` | **409.** Regenerate from the saved article. |
| `ehrman_ingestion_taxonomy_changed` | **400.** Regenerate after a definition change ([section 4.3](#43-generate-approve-and-revise-metadata)). |
| `ehrman_ingestion_invalid_proposal` | **400.** Check the message. Use existing terms and retain at least one topic. |
| `ehrman_ingestion_duplicate` | **400.** Check the source ID and URL for an existing entry before creating another. |
| `ehrman_ingestion_embedding_failed` | **400.** Revision not saved. Retry as in [section 6.1](#61-publishing-and-metadata-problems). |
| `ehrman_ingestion_invalid_output` | Compare the AI response with the validation rules. |
| `ehrman_ingestion_output_limit` | Check the response budget and requested fields. |

#### Ask AI errors and fallback

| Code or message | Interpretation and next action |
| --- | --- |
| `ehrman_ai_semantic_rate_limit` | **429.** Wait five minutes. See the [request limit](#ask-ai-request-limit) in 5.2. |
| `ehrman_embedding_not_configured` | **503.** Check the server-side key without logging it. |
| `ehrman_semantic_index_empty` | **503.** Check vector coverage in [section 3.2](#32-visibility-and-ownership). |
| `ehrman_ai_refine_invalid` | A **200** response can still be a fallback. Check the review error and notice. |

<!-- page -->

### 6.5 Build and check a fix

#### Choose the right place to make the change

| Change | Where to work |
| --- | --- |
| Site layout, colors or fonts | Use the page builder, a child theme or site CSS. No plugin build is required. See Installation and Integration Guide section 5.4. |
| PHP, templates or admin controls | Use `plugin-source.zip` or the matching checkout. Admin scripts and styles are in `assets/js/` and `assets/css/`. |
| Public search scripts or default styles | Build from the checkout. Never directly edit the generated `assets/js/discovery.js` or `assets/css/discovery.css`. |

#### PHP and templates

From the plugin directory containing `composer.json`, install development dependencies and run the checks:

```sh
composer install
composer check
```

`composer check` reports coding-standard and PHPStan findings. It does not change files. To correct fixable style issues, run `composer lint:fix` on a working copy. Review the diff, fix remaining findings manually and repeat `composer check`.

#### Public JavaScript and CSS

1. **Obtain the matching checkout.** Ask the release maintainer for repository access or a complete checkout at `sourceCommit` in `release.json`. The plugin ZIPs do not contain the repository build tools.
2. **Edit the checkout.** Work in `wordpress-plugin/ehrman-blog-discovery/` under `assets/src/js/` or `assets/src/css/`. Transfer any edits from `plugin-source.zip` first. Keep the checkout's entry filename until packaging (see [section 6.6](#66-package-and-verify-the-repair)).
3. **Build and check.** Run these commands at the repository root with Node.js 22 and npm:

```sh
npm ci
npm run build:wordpress-assets
npm run check:wordpress-assets
```

See `assets/README.md` for import order and checks. Keep both generated files with their source. Update the plugin version when releasing changed assets so browsers request the new files.

**Next:** Package the checked files and run the relevant cases in [section 6.6](#66-package-and-verify-the-repair). Never deploy development dependencies.

<!-- page -->

### 6.6 Package and verify the repair

#### Build a replacement plugin ZIP

Keep the original release. Update the plugin version for a code fix. Site-only CSS needs no plugin ZIP.

1. **Choose the entry file.** `plugin-source.zip` already has `ehrman-blog-search.php`. From a checkout, copy `wordpress-plugin/ehrman-blog-discovery/ehrman-blog-discovery.php` as `ehrman-blog-search.php` in the package only. The release builder does this automatically.
2. **Stage the plugin.** Put that one entry file, `readme.txt`, `uninstall.php`, `src/`, `templates/`, `assets/` and `docs/` in a clean `ehrman-blog-search/` folder. Include `assets/vendor/` but exclude root `vendor/`, development tools, secrets and search data.
3. **Inspect the ZIP.** In `ehrman-blog-search.zip`, verify one top-level folder and one entry file: `ehrman-blog-search/ehrman-blog-search.php`.
4. **Rehearse the upgrade.** Follow section 7.4 of the Installation and Integration Guide on a backed-up sandbox. Do not repeat the initial import.

#### Choose regression tests

Use the **Testing Guide** with the same role and data. Obtain approval for AI charges.

| Changed area | What to verify after a fix |
| --- | --- |
| Search pages and ranking | Test all three tools on desktop and mobile with two queries (Installation and Integration Guide, sections 5.1 and 5.2). |
| Permissions and import links | Compare the owner, an Editor and another Author. Verify links per Installation and Integration Guide step 4.4.3. |
| Editor and proofreading | Confirm drafts, images and proofreading status persist. |
| Metadata workflows | Verify who can manage metadata and confirm a scheduled post generates metadata when it goes live. |
| Video and transcript | Verify playback, transcript privacy and the transcript requirement for a video without text. |
| Audience and preview | Verify tags and cutoffs in separate reader sessions. |

**Administration:** Check the approved permissions against the controls and request handlers in [section 5.4](#54-changing-access-permissions). Verify both allowed and denied actions.

**Pass:** Confirm the fix and preserve editorial changes. Record results and skipped tests. For recovery, follow section 6.4 of the Installation and Integration Guide.

<!-- page -->

## 7. Source file inventory

<!-- source inventory -->
