# Ehrman Search Developer Reference

**Ehrman Blog Search 1.0.0** | Database schema **1.16.0** | Revised December 29, 2026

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

Both `ehrman-blog-search.zip` and `plugin-source.zip` use the folder `ehrman-blog-search/`. All plugin paths below start there. The installable ZIP includes the built search assets. The server does not need Composer or Node.js.

### 2.1 Startup and request handling

1. **Load the plugin.** `ehrman-blog-search.php` defines the plugin constants and loads `src/Core/Autoloader.php`. Classes share the `EhrmanBlogDiscovery` namespace. Look for each class in its feature folder.
2. **Register entry points.** On `plugins_loaded`, `Plugin::register()` connects the editor, menus, scheduled work and REST API. `Page_Controller::register()` registers the search shortcodes.
3. **Set up storage and pages.** On activation, `Activator` asks `Database` to create or update the tables. Activation does not import articles or search data. On `init`, the plugin checks the managed search pages when their stored version differs from the plugin version.
4. **Handle a request.** A controller or admin action reads the input and calls the feature service. For example, keyword suggestions go through `Search_REST_Controller`, `Search_Service` and `Search_Suggestion_Service`. Change ranking in the service, not in the text box.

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

Select a colored path to find the file in [section 7](#7-source-file-inventory). All paths start at the plugin root.

`src/Core/Admin_Menu.php` registers the menu in `add_pages()`. Check `view_capability()` for page access. Authors can open Guide & System Info. Editors can also view and export the topic structure and read full AI reports. Topic changes, settings, AI exports and resets require `manage_options`.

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

`Post_Visibility::ids_sql()` keeps unlinked imports eligible for search. A linked record must point to a local `post` with status `publish`. This check does not test the visitor's membership tier.

- **Read-only import:** Check `wordpress_post_id` before changing permissions. The same numeric source ID on an unrelated site is not evidence of ownership.
- **Missing linked result:** Verify the local post still exists and is published. A trashed post can have intact search data without appearing in results.
- **Stale article details:** Editing an article does not regenerate its approved search record. Review the saved post and its metadata separately.

#### Ask AI vector coverage

An eligible article has a source ID, a summary and no Ignore topic. Sample output from **Installation and Integration Guide section 7.1**:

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
| Audio/Video Transcript | `_ehrman_metadata_transcript` holds the private text used for analysis. It is not appended to the public article. |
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

**First identify the record.** A WordPress article can have multiple metadata drafts. Use `wordpress_post_id` to find its rows in `ingestion_drafts`, then follow one draft by `id`. A draft ID is not a WordPress post ID. For imported records, see [section 3.1](#31-three-identifiers-for-one-article).

#### Three fields describe one job

| Field | Meaning |
| --- | --- |
| `status` | Progress of the proposal: `queued`, `analyzing`, `ready` or `held` for review, `approved` or `error`. |
| `automatic_status` | The background job: `queued`, `running`, `complete` or `attention`. An empty value does not indicate an active automatic job. |
| `embedding_status` | The article vector: `not_requested`, `pending`, `complete` or `not_applicable`. Check `embedding_error` before deciding to retry. |

#### Why the screens can disagree

**Blog Search > Post Metadata** summarizes the workflow. **Posts > All Posts** flags articles that need the publisher's attention. The detail screen can show the saved proposal state instead.

| Stored condition | What the publisher sees and what to check |
| --- | --- |
| Recent automatic job: `queued` or `running` | **Generating** takes priority while the worker owns the job. It can still be finishing the vector. See [section 6.3](#63-trace-a-stalled-automatic-job). |
| Automatic job idle for over ten minutes | **Failed** in Post Metadata and **Needs attention** in All Posts. This is a time check, not proof the worker stopped. |
| `ready` or `held`, no active job | **Needs approval**. If the saved article changed, All Posts can show **Needs reanalysis** instead. |
| `approved` with a `pending` vector after a failed attempt | The proposal is approved, but the worklist shows **Failed**. All Posts shows **Needs attention**. Retry the vector, not the proposal. |
| `approved` with `complete` or `not_applicable` | **Complete** after processing ends. A post assigned to Ignore needs no vector. |

For label mapping, compare `src/Ingestion/Post_Ingestion_Worklist.php` with `src/Ingestion/Post_Ingestion_Admin_Status.php`. A published post with no draft or index entry can show **Not generated** or **Needs text** without any job having failed.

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

`Post_Publisher` customizes the classic post editor. WordPress still handles the article, featured image, media library, draft saves, revisions and scheduling. The plugin adds controls through editor hooks rather than replacing the WordPress save operation.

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

1. **Read the source.** `Post_Ingestion_Post_Source` prepares the saved article and any transcript. The vocabulary reader supplies the current topics and keywords. A metadata draft is separate from the public post.
2. **Generate a proposal.** `Post_Ingestion_Analyzer` sends the text and vocabulary to OpenAI. `Post_Ingestion_Proposal_Validator` checks the returned description, summary, topics and keywords. A ready proposal has not yet changed the index.
3. **Request approval.** A publisher submits a reviewed proposal, or the automatic worker submits a validated one. `Post_Ingestion_Review_Workflow` checks that the proposal is current. The next step depends on whether an approved record already exists.

#### When the vector is prepared

| Operation | Order of events and recovery |
| --- | --- |
| **First approval** | The plugin saves approved metadata first, then requests the vector. If that request fails, the metadata stays approved. Retry the vector without generating the metadata again. |
| **Revision of approved metadata** | The plugin prepares the replacement vector or reuses a valid one before saving the revision. If preparation fails, the previous metadata and vector stay live. Correct the problem and retry the revision. |

The plugin can reuse a vector when the title and summary fingerprint, model and dimensions still match. An article assigned to `Ignore` does not require a vector.

`Post_Ingestion_Approval_Writer` saves the search record, relationships and search terms in a transaction. The workflow clears search caches after a successful write. If another change supersedes an open revision, start again from the current approved record.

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

The editor and `assets/js/post-ingestion-progress.js` use REST for metadata generation. Without JavaScript, the progress page offers a form that submits to `admin-post.php`.

#### Administrative actions

| Hook or route | Where the request goes |
| --- | --- |
| `admin_post_ehrman_ingestion_*` | `admin-post.php` dispatches Post Metadata actions to `Post_Ingestion_Admin_Actions`. |
| `load-{screen}` | `Admin_Menu` connects Manage Topics to `Topic_Organization_Page::save()` and Post Metadata to `Post_Ingestion_Page::prepare_progress()`. |
| `admin_post_ehrman_organization_export` | `Organization_Export_Page` checks Manage Topics access for both PDF and CSV. |
| `wp_ajax_ehrman_public_preview` | `Post_Public_Preview::editor_action()` handles cutoff changes in the editor. |
| `wp_ajax_ehrman_post_video` | `Post_Video::preview()` handles video preview requests. |
| `GET` or `POST` on `/wp/v2/settings` | `assets/js/admin-settings.js` uses the WordPress settings endpoint, outside the plugin namespace. |

#### REST namespace: ehrman-discovery/v1

Use the URLs supplied by WordPress. The first three rows are public; the remaining two require permission to manage the selected post.

| Hook or route | Purpose |
| --- | --- |
| `GET /status` | Public status response. |
| `GET /suggestions`, `GET /search` | Suggest terms and return matching articles. |
| `POST /semantic-search` | Submit an Ask AI question and return ranked results. |
| `GET /ingestion/post/{id}` | Protected: read metadata status for a local post. |
| `POST /ingestion/post/{id}/{action}` | Protected: `analyze`, `reanalyze`, `approve`, `edit-metadata`, `retry-embedding` or `cancel-revision`. |

`Post_Ingestion_REST_Controller` checks access to the local WordPress post identified by `{id}`. Cookie-authenticated editor requests also need a WordPress REST nonce.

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

## 6. Maintenance reference

### 6.1 Publishing and metadata problems

Reproduce the symptom in a private sandbox with the affected role. Record the local post ID, time and screen. Use [section 2.3](#23-find-a-screen-in-the-source) for the screen files and [section 3.5](#35-read-a-metadata-jobs-status) for job states. See [section 6.6](#66-package-and-verify-the-repair) for regression checks.

#### Editor and access

| Reported problem | Confirm the cause, correct it and retest |
| --- | --- |
| **Imported record is read-only** | Check `wordpress_post_id` and publication status before changing permissions. For an unlinked record, inspect `build()` in `src/Import/Post_Link_Plan.php`. Resolve the mismatch and preview again. For a linked article, check `can_manage()` in `src/Ingestion/Post_Ingestion_Access.php`. Verify the owner can edit and another Author cannot. |
| **Audience error or incorrect cutoff** | If access is uncertain, return the post to Draft and notify the administrator. <br> **Audience:** `save()` in `src/Ingestion/Post_Publisher_Audience.php` runs on `wp_after_insert_post`, after WordPress saves the post. A tag error does not undo publication. Check for a missing new tag or an old tag that remains. <br> **Cutoff:** Check the codes and rule ID. Trace placement to `apply()` in `src/Ingestion/Post_Public_Preview_Content.php`. <br> Verify membership rules in signed-out, Gold and Platinum sessions. |
| **Media post stays in draft** | Check `guard_publication()` in `src/Ingestion/Post_Metadata_Text.php`. A video URL alone is not analysis text. Add a summary or transcript and save. Verify Automatic can publish and the transcript stays private. |

#### Generation and approval

| Reported problem | Confirm the cause, correct it and retest |
| --- | --- |
| **Automatic mode did not run** | Check the mode and publisher at first publication. Use [section 6.3](#63-trace-a-stalled-automatic-job) to distinguish no job from a delayed or failed job. Test the fix on a new post, not an update. |
| **Generated proposal is rejected** | Read the rejection message. Compare `analyze()` in `src/Ingestion/Post_Ingestion_Analyzer.php` with `validate()` in `src/Ingestion/Post_Ingestion_Proposal_Validator.php`. Align the prompt and rule; bump `PROMPT_VERSION` in `src/Ingestion/Post_Ingestion_Settings.php` if instructions change. Verify a valid proposal reaches review. |
| **Vector fails during approval** | Read `embedding_error` and follow `approve()` in `src/Ingestion/Post_Ingestion_Review_Workflow.php`. Correct the provider or configuration error. For first approval, retry just the vector. For a revision, confirm the old result remains available, then retry the revision. See [section 4.3](#43-generate-approve-and-revise-metadata). |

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

#### Capture only what you need

1. **Browser:** Record the endpoint, method, HTTP status and error code in the Network panel. No request? Check the console and the script in [section 2.3](#23-find-a-screen-in-the-source).
2. **Server:** Match timestamps with PHP, WordPress and scheduled worker logs.
3. **Database:** Use draft IDs ([section 6.3](#63-trace-a-stalled-automatic-job)) or request IDs ([section 4.5](#45-distinguish-cached-and-fresh-results)). Never share full rows, request headers, keys, private questions or article text.

#### Editor and metadata errors

`src/Http/Post_Ingestion_REST_Controller.php` translates service errors into HTTP responses.

| Code or message | Interpretation and next action |
| --- | --- |
| `ehrman_ingestion_forbidden` | **403.** Verify `publish_posts` and `edit_post` for this post and account. Do not bypass capability checks. |
| `ehrman_ingestion_review_changed` | **409.** The proposal changed. Reload it before editing; do not resubmit an old form. |
| `ehrman_ingestion_source_changed` | **409.** The article changed. Regenerate from the current saved post before approval. |
| `ehrman_ingestion_invalid_output` | The analyzer could not accept the structured response. Check the validation message and prompt before retrying. |
| `ehrman_ingestion_output_limit` | The expanded response limit was reached. Check the output budget and requested fields before retrying. |

#### Ask AI errors and fallback

| Code or message | Interpretation and next action |
| --- | --- |
| `ehrman_ai_semantic_rate_limit` | **429.** The plugin temporarily limited questions. Wait before testing again. |
| `ehrman_embedding_not_configured` | **503.** Check server-side credentials for the process making the request. Never print the key. |
| `ehrman_semantic_index_empty` | **503.** No usable results. Check vector coverage (Installation and Integration Guide, section 7.1). |
| `ehrman_ai_refine_invalid` | Invalid review. Even **200** can mean a fallback to broader matches. Check the review error and notice. |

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
2. **Edit that checkout.** Open the plugin folder under `wordpress-plugin/`. Change files under `assets/src/js/` or `assets/src/css/`. If you started in `plugin-source.zip`, transfer your edits from `ehrman-blog-search/` to the checkout first.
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

For a plugin fix, retain the original release and a clean copy of the changed source. Update the release version consistently. For site-only CSS, test the theme change without replacing the plugin.

1. **Stage the runtime files.** Create a clean `ehrman-blog-search/` folder. Copy `ehrman-blog-search.php`, `readme.txt`, `uninstall.php` and the complete `src/`, `templates/`, `assets/` and `docs/` directories from the checked plugin. Keep the bundled export library under `assets/vendor/`.
2. **Inspect the ZIP.** Compress that folder as `ehrman-blog-search.zip`. Its first level must be the single plugin folder, with the main PHP file immediately inside. Exclude the root Composer `vendor/` directory, development tools, secrets, test data and the separate search data package.
3. **Rehearse an upgrade.** Back up a private sandbox. Record versions, links and vector coverage. Follow section 7.4 of the Installation and Integration Guide. Do not repeat the initial import. Reproduce the issue with the same role and data.

#### Choose regression tests

Repeat the failing scenario first. Use the **Testing Guide** for publishing and membership checks. Check public pages on desktop and mobile. Obtain approval for any AI charges.

| Changed area | What to verify after a fix |
| --- | --- |
| Search pages and ranking | Repeat the affected query and an unrelated one. Verify all three tools using sections 5.1 and 5.2 of the Installation and Integration Guide. |
| Permissions and import links | Compare access as the author, an Editor and another Author. Check linked articles using step 4.4.3 of the Installation and Integration Guide. |
| Editor and proofreading | Check that drafts, images and proofreading status persist across the handoff. |
| Metadata workflows | Verify who can manage metadata and confirm a scheduled post generates metadata when it goes live. |
| Video and transcript | Verify playback, transcript privacy and the transcript requirement for a video without text. |
| Audience and preview | Verify tags and cutoffs in separate reader sessions. |

**For administration fixes**, compare an Editor and an Administrator. Both can export the topic structure as PDF or CSV and see the same questions, AI reviews and per-post costs. Only the Administrator can change the structure or settings, export AI reports or reset analytics.

**Pass:** The issue is fixed, other workflows still work and editorial changes are intact. Record the release, evidence and skipped tests. If verification fails, follow section 6.4 of the Installation and Integration Guide.

<!-- page -->

## 7. Source file inventory

<!-- source inventory -->
