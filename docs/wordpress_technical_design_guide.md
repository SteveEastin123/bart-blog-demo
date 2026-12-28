# Ehrman Blog Technical Design Guide

**Ehrman Blog Discovery 1.0.0** | Database schema **1.16.0** | Revised December 28, 2026

## 1. Architecture

Use this guide to trace a request, diagnose an unexpected result or plan a code change. For installation commands and site configuration, use the **Developer Guide**. For a specific change, turn to **section 6**. The searchable file inventory starts in **section 7**.

### 1.1 How the plugin fits into WordPress

WordPress owns the article. Ehrman Blog Discovery maintains a separate search record for it in the same database. Readers search that index through Browse Topics, Keyword Search or Ask AI. Selecting a result opens the article at its stored URL.

<!-- architecture -->

The three paths share the index. The initial installation loads supplied metadata and vectors without calling OpenAI. After launch, a publisher can approve new metadata manually or let a scheduled job do it. Ask AI compares a numeric representation of the question, called a vector, with vectors built from article titles and summaries.

### 1.2 Who controls what

| Component | Responsibility |
| --- | --- |
| WordPress and the active theme | Save and schedule articles, manage authors, revisions and media, and display pages. |
| Ehrman Blog Discovery | Customize the editor, assign audience tags, add preview shortcodes on request and maintain the search index. |
| Membership rules and shortcode handlers | Decide how much of the article each visitor can read. A search result does not establish access. |
| OpenAI | Generate proposed metadata, create vectors and review Ask AI candidates. The plugin makes requests from the server. |

<!-- page -->

## 2. Code organization

Paths in this guide start inside `ehrman-blog-discovery/` in `plugin-source.zip`. The installable ZIP includes the runtime files and compiled public assets. It does not need Composer or Node.js on the web server.

### 2.1 Startup and request handling

1. **Load the plugin.** `ehrman-blog-discovery.php` defines the plugin constants and loads `src/Core/Autoloader.php`. Classes share the `EhrmanBlogDiscovery` namespace. Look for each class in its feature folder.
2. **Set up storage.** `Activator` calls the schema setup in `Database` on activation. The plugin version and database schema version are independent. Activation does not import articles or search data.
3. **Register entry points.** `Plugin` connects WordPress actions, the page and REST controllers, admin tools, publishing and scheduled work. On `init`, the managed page check runs when the stored page version differs from the plugin version.
4. **Handle a request.** A controller or admin action reads the input and calls the feature service. For example, keyword suggestions go through `Search_REST_Controller`, `Search_Service` and `Search_Suggestion_Service`. Change ranking in the service, not in the text box.

### 2.2 Where to look

| Location | Responsibility |
| --- | --- |
| `src/Core/` and `src/Http/` | Startup, schema, assets, WordPress pages and menus, REST registration and request handling. |
| `src/Import/` | Read the supplied files, verify the installed data and match records to local articles. |
| `src/Ingestion/` | Add Post, preview cutoffs, analysis, approval, vectors and cleanup. |
| `src/Browse/` and `src/KeywordSearch/` | Manage and browse the hierarchy, suggest terms and rank matches. |
| `src/AskAI/` and `src/Analytics/` | Retrieve and review candidates, manage embeddings, record usage and report costs. |
| `src/Shared/` | Shared markup, templates, publication checks and credential lookup. |
| `templates/` and `assets/` | Admin and public views, JavaScript and CSS. See section 6.2 before changing the public bundles. |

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
| `post_embeddings` | One vector per indexed source ID, with model, dimensions, input hash and norm. A title or summary change can make the stored vector stale. |
| `ai_requests`, `ai_refinements` | Ask AI submissions and the associated candidate reviews. |
| `ai_usage` | Usage events and estimated charges. Metadata attempts are accounted for separately from the editable proposal. |

A single question can require a query vector and a candidate review. One article can require several attempts. Use the reports in `src/Analytics/` to investigate costs; counting approved articles or questions alone will not reproduce them.

> Treat database exports as private. Draft inputs can contain protected article text and transcripts, and analytics can include readers' questions.

<!-- page -->

## 4. Workflows

### 4.1 Import and link existing articles

Installation has two separate outcomes. **Import** makes supplied records searchable. **Linking** establishes which local WordPress article a publisher may manage. The commands and expected results are in sections 4.3 and 4.4 of the Developer Guide.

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
2. The installer writes the search data, vectors and receipt together. `Installation_Verifier` checks the installed data against the package. Run this comparison before editorial work changes the index.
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

> Posts scheduled before installation may have no saved publisher. Check Post Metadata after they go live and recover manually as described in section 7.4 of the Developer Guide.

<!-- page -->

### 4.3 Generate, approve and revise metadata

#### From saved post to searchable record

1. **Read the source.** `Post_Ingestion_Post_Source` prepares the saved article and any transcript. The vocabulary reader supplies the current topics and keywords. A metadata draft is separate from the public post.
2. **Generate a proposal.** `Post_Ingestion_Analyzer` sends the text and vocabulary to OpenAI. `Post_Ingestion_Proposal_Validator` checks the returned description, summary, topics and keywords. A ready proposal has not yet changed the index.
3. **Approve.** A publisher reviews the proposal, or the automatic worker submits a validated proposal for approval. `Post_Ingestion_Review_Workflow` checks the current state and calls `Post_Ingestion_Approval_Writer` to write the live search record, relationships and search terms in a transaction.
4. **Update the vector.** The workflow invalidates search caches and handles the vector according to the type of approval. The `Ignore` topic excludes the record from vector generation.

#### Why a vector error has two different outcomes

| Operation | What happens if the vector cannot be created |
| --- | --- |
| First approval | The metadata is already approved. The generator records a separate vector failure. Retry the vector without generating the metadata again. |
| Revision of approved metadata | The plugin prepares the replacement before committing the revision. A failed replacement leaves the live metadata intact. Resolve the problem and retry the revision. |

A revision can reuse a valid vector when the title and summary hash, embedding model and dimensions still match. If someone changed the approved record while a revision was open, the workflow rejects the outdated revision. Start again from the current record.

#### Unpublishing and permanent deletion

`Post_Ingestion_Lifecycle` cancels pending work when the post leaves publication. Trash hides a linked result but keeps the approved record. Permanent deletion removes the explicitly linked record, assignments, terms, vector and metadata drafts. It does not delete vocabulary or unrelated imports. Failed cleanup has a separate retry hook.

<!-- page -->

### 4.4 Return search results

#### Browse Topics

`Browse_Service` reads the subject areas, category links, topics and counts. `Browse_Page_Renderer` presents the hierarchy. A topic assignment can make the same post reachable through more than one category. Check the relationships in Manage Topics before changing how results are ranked.

#### Keyword Search

`Search_Service` interprets the selected terms and filters. `Search_Post_Repository` loads matching records, and `Search_Post_Ranker` scores and orders them. `Search_Suggestion_Service` ranks suggestions separately. A missing suggestion and an unexpected result order are different problems.

These two search paths read the local index. They do not need a live OpenAI request.

#### Ask AI

1. `Semantic_Ask_AI_REST_Controller` receives the question. `Semantic_Search_Service` looks for its cached vector or asks `Embedding_Service` to create one.
2. `Semantic_Post_Repository` supplies eligible vectors and term assignments. `Semantic_Post_Ranker` compares the question with post vectors, then uses assigned terms to adjust the ranking. These are the broader matches.
3. `AI_Candidate_Reviewer` evaluates candidate titles and summaries against the question. The controller assembles the result groups and checks visibility again before returning articles.
4. `AI_Requests`, `AI_Refinements` and `AI_Usage` record the request, review and usage. Question vectors and candidate reviews have separate cache keys, so one stage can be cached while the other incurs a charge.

| Symptom | Where to investigate |
| --- | --- |
| No semantic results can be prepared | Check the query embedding request and the eligible index. No ranked candidates may mean the index is empty or stale. |
| Broader matches appear with a notice | Retrieval succeeded. The review was unavailable or did not select a narrower set. Check the review outcome before rebuilding vectors. |
| A published article is absent only from Ask AI | Check its summary, Ignore assignment and vector status. Confirm the vector matches the current model and dimensions. |

<!-- page -->

## 5. Integration points

### 5.1 WordPress hooks and REST routes

When a control is missing or a job never starts, check registration before changing a template. WordPress runs lower hook priorities first.

| Hook or route | Handler or behavior |
| --- | --- |
| `init` (20) | `Plugin::maybe_ensure_pages` checks managed pages. `Page_Controller` registers the search shortcodes. |
| `edit_form_after_editor` | The transcript field runs at priority 4, then the cutoff panel at 5. |
| `post_submitbox_misc_actions` | Audience (15), proofreading (20) and metadata mode (30) appear in the Publish pane. |
| `wp_after_insert_post` | Save preferences (5), record preview state (6), save proofreading (7), refresh text readiness (10), then check for first publication (20). |
| `ehrman_ingestion_process_draft` | One-time WP-Cron event dispatched by `Post_Ingestion_Queue`. The argument is a metadata draft ID, not a WordPress post ID. |
| `transition_post_status`, `deleted_post` | Ingestion lifecycle checks publication changes and permanent deletion. |

#### REST namespace: ehrman-discovery/v1

`Rest_Controller` registers the public routes in the first three rows. The namespace follows the site's WordPress REST root. Use the URLs provided by the plugin instead of assuming the installation is at the domain root.

| Hook or route | Purpose |
| --- | --- |
| `GET /status` | Public status response. |
| `GET /suggestions`, `GET /search` | Suggest terms and return matching articles. |
| `POST /semantic-search` | Submit an Ask AI question and return ranked results. |
| `GET /ingestion/post/{id}` | Protected: read metadata status for a local post. |
| `POST /ingestion/post/{id}/{action}` | Protected: `analyze`, `reanalyze`, `approve`, `edit-metadata`, `retry-embedding` or `cancel-revision`. |

The last two routes use `Post_Ingestion_REST_Controller`. Cookie-authenticated editor requests need the WordPress REST nonce and the caller must be able to publish and edit the selected post.

<!-- page -->

### 5.2 External services and administration

#### Membership and the theme

The Gold and Platinum tags are standard WordPress post tags. Preview shortcodes are stored in the article. The site's shortcode handlers control the call to action and protected text. These are separate decisions: choosing All Users does not remove an existing preview cutoff.

Before changing either path, review the existing editor extensions and site rules. Check section 5.3 of the Developer Guide for setup and section 5 of the Testing Guide for reader checks. A successful save does not prove the restriction works.

The search tools render through the managed pages' shortcodes. A theme can place the menu links under Search without changing the pages' URLs. Use section 5.4 of the Developer Guide for theme styling. Preserve the DOM hooks used by the public scripts.

#### OpenAI and scheduled work

`OpenAI_Credentials` resolves the server-side key. The web process and any separate scheduled worker both need access. See sections 5.2 and 9.3 of the Developer Guide for setup and model defaults.

| Request | Data used |
| --- | --- |
| Metadata generation | Saved article text, including protected content, any transcript and the vocabulary used to classify the post. |
| Embedding | A reader's question or the title and summary of an eligible article. Both sides need a compatible model and dimensions. |
| Candidate review | The question and candidate article information, including titles and summaries. |

**Queued but not running:** Check that the scheduled event runs, that its draft still exists and that the recorded publisher still has access. For an error after the job starts, check the saved source and the recorded error. Do not republish to trigger another run.

#### Command line and reporting

`Plugin` registers `src/Import/Cli_Command.php` under `wp ehrman-discovery`. The installation path uses `install-data`, `status` and `link-posts`. The separate `embeddings` build can make paid calls. It is not a required installation step.

`AI_Pricing` estimates new charges. Reports use recorded amounts, so changing current rates will not recalculate prior requests. Do not put API keys, transcripts or private article text in debugging output.

<!-- page -->

## 6. Maintenance reference

### 6.1 Find the code to change

Find the behavior in the first column. The second column gives the PHP path relative to `src/`. Section 7 lists related templates and scripts.

| Change or investigate | Start in src/ |
| --- | --- |
| **Add Post layout.** Check the publishing hooks before editing templates. | Ingestion/Post_Publisher.php |
| **Audience.** Check tag selection and the site's membership rules separately. | Ingestion/Post_Publisher_Audience.php |
| **Preview placement.** For rule configuration see `Post_Public_Preview_Settings`. | Ingestion/Post_Public_Preview_Content.php |
| **Proofreading.** Field, saved value and Posts column. | Ingestion/Post_Proofreading_Status.php |
| **Transcript.** Media-only publication checks. | Ingestion/Post_Metadata_Text.php |
| **Automatic generation.** For dispatch see `Post_Ingestion_Queue`. | Ingestion/Post_Ingestion_Automation.php |
| **Generation instructions.** Keep the prompt, validator and prompt version in sync. | Ingestion/Post_Ingestion_Analyzer.php |
| **Approval and revisions.** Follow the approval writer for database changes. | Ingestion/Post_Ingestion_Review_Workflow.php |
| **Matching imports.** See `Post_Linker` for the reviewed write. | Import/Post_Link_Plan.php |
| **Manage Topics.** Check the relevant organization service for validation. | Browse/Topic_Organization_Page.php |
| **Autocomplete.** For result scoring see `Search_Post_Ranker`. | KeywordSearch/Search_Suggestion_Service.php |
| **Ask AI retrieval.** See `Semantic_Post_Ranker` for scoring and `AI_Candidate_Reviewer` for the prompt. | AskAI/Semantic_Search_Service.php |
| **Cost reports.** See `AI_Pricing` for rates applied to new requests. | Analytics/AI_Cost_Report.php |

<!-- page -->

### 6.2 Build and verify a change

#### PHP and templates

Work on a source copy, not on the live server. From the extracted `ehrman-blog-discovery/` directory containing `composer.json`, install the development dependencies and run the configured checks.

```sh
composer install
composer check
```

`composer check` runs `composer lint` (WordPress Coding Standards) and `composer analyse` (PHPStan). After using `composer lint:fix`, review the changes and rerun both checks. Do not deploy development dependencies with the plugin.

#### JavaScript and CSS

| Change | Edit here |
| --- | --- |
| Theme-specific appearance | Use the site's theme overrides. Do not patch the plugin's generated CSS. |
| Public search behavior and styles | Edit `assets/src/js/` and `assets/src/css/`. The build produces `assets/js/discovery.js` and `assets/css/discovery.css`. |
| Editor or admin behavior and styles | Edit the individual scripts and styles in `assets/js/` and `assets/css/`, except the two generated bundles. |
| PDF export library | Check the version and license in `assets/vendor/pdfmake/` before replacing the distributed files. |

**Only for public bundle changes:** Obtain the matching repository build tools for `sourceCommit` in `release.json`. They are not part of `plugin-source.zip`. With Node.js 22 and npm, run these commands from the repository root, not the extracted plugin directory.

```sh
npm ci
npm run build:wordpress-assets
npm run check:wordpress-assets
```

Keep source and generated assets together. Review `assets/README.md` for the import order and build checks. Update the runtime version when releasing changed assets so browsers request the new files.

#### Verify the affected workflow

Use a sandbox and the **Testing Guide**. For public changes, check all three search tools on desktop and mobile. For publishing changes, check both modes, scheduled posts, media-only inputs, permissions and member access. Validate the packaged result, not just the source checkout.

<!-- page -->

## 7. Source file inventory

<!-- source inventory -->
