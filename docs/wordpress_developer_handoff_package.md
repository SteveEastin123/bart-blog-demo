# Ehrman Blog Developer Guide

**Ehrman Blog Discovery 1.0.0** | Database schema **1.16.0**

## 1. Introduction

Ehrman Blog Discovery adds three search pages, a customized Add Post form and the Blog Search menu. WordPress still manages articles and publishing. The site's membership rules still control access. Test on a private copy of the site (a sandbox) before installing on the live blog.

### Contents

1. [Introduction](#1-introduction) | Choose the right path
2. [Package contents](#2-package-contents) | What to upload and what to keep private
3. [Prerequisites](#3-prerequisites) | Hosting, tools and permissions
4. [Installation](#4-installation) | Follow the four steps in order
    - [Step 1. Check the destination](#step-1-confirm-the-destination-and-back-up) | Verify the package, identify the database and back up
    - [Step 2. Activate the plugin](#step-2-install-and-activate-the-plugin) | Create the tables and search pages
    - [Step 3. Import search data](#step-3-import-and-verify-the-search-data) | Validate, install and verify the supplied records
    - [Step 4. Link articles](#step-4-link-metadata-to-wordpress-articles) | Match records to existing WordPress posts
5. [Website integration](#5-website-integration) | Navigation, styling, AI, publishing and membership
6. [Testing and acceptance](#6-testing-and-acceptance) | Compare results and test the editor
7. [Production deployment](#7-production-deployment) | Final data, release checks and rollback
8. [Maintenance](#8-maintenance) | Changes after launch and troubleshooting
9. [Technical reference](#9-technical-reference) | Code, search data, vectors and reporting

### Where to start

- **Sandbox with the full archive:** Follow sections 2-6. Link the records in Step 4 and test editing them.
- **Sandbox missing original posts:** Follow sections 2-6, but skip Step 4. Install all search data. Imported metadata stays read-only. Record linking and editing imported metadata as untested.
- **Production:** Start with section 7. All four installation steps are required. Never run the developer test ZIP on the live site.

**Copy commands from `START-HERE.md`.** The PDF contains the same instructions. Run one command at a time in a Linux shell. A trailing backslash continues a command on the next line. Stop on any error or unexpected warning.

<!-- page -->

## 2. Package contents

On the target server, extract the outer ZIP to a private directory outside the web root. **Install only `ehrman-blog-discovery.zip` as a WordPress plugin.** Keep the other files private.

| Item in the extracted folder | Purpose |
| --- | --- |
| `START-HERE.md` and `Ehrman-Blog-Developer-Guide.pdf` | This guide in two formats. |
| `ehrman-blog-discovery.zip` | Installable plugin with built assets and publisher help. |
| `plugin-source.zip` | Plugin source and PHP development configuration. |
| `ehrman-data/` | Four JSON files with search metadata and a compressed index of vectors (numeric representations of titles and summaries for Ask AI). No full articles. |
| `release.json` and `SHA256SUMS.txt` | Version, dates, counts, approval status of the reference search results and file checksums. |
| `ehrman-discovery-developer-tests.zip` | Sandbox comparison and regression tests. |
| `docs/user-guide/` | Ehrman Blog Publisher Guide in HTML and PDF. |

Keep the package intact through testing. The installer checks `release.json`. The comparison test needs the original JSON files. Normal searches use the WordPress database.

## 3. Prerequisites

- **Host:** WordPress 6.5+ and PHP 8.1+ are the declared minimums. Verify your versions on the sandbox. PHP needs zlib for vectors and DOM for public previews. Run WP-CLI as the site's maintenance user.
- **Database:** Use the WordPress connection. MariaDB is the tested target. Allow table and index creation, upgrades, transactions and named locks. Use InnoDB for plugin tables, WordPress options and, for linking, WordPress posts.
- **Services:** Check REST access, WordPress scheduled tasks (cron) and outbound HTTPS to `api.openai.com`.
- **WordPress permissions:** Test with the staff's existing roles. Authors can use Add Post and manage metadata for their own posts. Editors can also work on other authors' posts. Only Administrators can use Manage Topics, AI Analytics, Settings and Guide & System Info. See section 5.4 for custom roles.
- **Page addresses:** Before activation, check for existing pages at `/browse-topics/`, `/keyword-search/` and `/ask-ai/`. An unrelated page can prevent setup. Resolve conflicts with the site owner first; do not overwrite content.
- **Configuration:** Leave `EHRMAN_DISCOVERY_POST_SOURCE` unset. Setting it to `json` disables linking and approval.
- **Sandbox tests only:** Provide Python 3.10+, PHP CLI with `proc_open`, package read access and a private, writable temporary folder. Do not configure the AI key until section 6.4.

<!-- page -->

## 4. Installation

### Step 1. Confirm the destination and back up

Open a shell in the extracted package directory on the target server. Verify the files before changing WordPress.

```sh
sha256sum -c SHA256SUMS.txt
```

**Check the release.** Every file must report `OK`. Otherwise, obtain a new package. In `release.json`, confirm the version (`plugin`) and dates (`oldest`, `newest`). Check `searchReference` for approval of the supplied search results. A candidate is for sandbox use only.

**Identify the site.** Replace the example path with the folder containing `wp-admin`. Keep the quotes. If you reconnect, return to the package directory and repeat this block.

```sh
WP_ROOT='/path/to/this/wordpress'
PACKAGE="$PWD"
export DATA_DIR="$PACKAGE/ehrman-data"
wp --path="$WP_ROOT" option get home
wp --path="$WP_ROOT" eval '
global $wpdb;
echo "DB host: ", DB_HOST, PHP_EOL;
echo "Database: ", $wpdb->get_var("SELECT DATABASE()"), PHP_EOL;
echo "Prefix: ", $wpdb->prefix, PHP_EOL;'
```

**Check the destination.** Save the home URL, database host, database name and table prefix. Stop if any value differs from the hosting configuration or the sandbox and live site share a database.

**Before activation:** Pause publishing, scheduled jobs and imports. Record the current editor controls and the plugins or custom code that save posts or enforce membership. Back up the files, settings and database. Confirm how to restore them.

### Step 2. Install and activate the plugin

Activation creates tables. The next WordPress request sets up the search pages. If the plugin is already installed, check its version and plan an upgrade. Do not force a reinstall.

**WP-CLI (recommended for new installations):**

```sh
wp --path="$WP_ROOT" plugin install "$PACKAGE/ehrman-blog-discovery.zip" \
  --activate
```

**Dashboard alternative:** Allow at least 4 MB per upload for this release and a larger request limit, or use WP-CLI. Choose **Plugins > Add Plugin** (or **Add New Plugin**) **> Upload Plugin**. Select the inner `ehrman-blog-discovery.zip` on your computer, then **Install Now** and **Activate Plugin**.

**Pass:** In **Blog Search > Guide & System Info**, **Plugin version** matches `plugin` in `release.json`. The schema version is separate. On a new site, expect **Not imported** and **0** imported posts. Activation does not import data or link articles.

<!-- page -->

### Step 3. Import and verify the search data

Import the supplied metadata and vectors into the plugin's tables. This step does not create WordPress articles, generate vectors or call OpenAI.

**Validate first.** Check all four JSON files and the vector index without installing records.

```sh
wp --path="$WP_ROOT" ehrman-discovery install-data \
  --data-dir="$DATA_DIR" --validate-only
```

**Pass:** `Success: Validated (no writes):` followed by the post and vector counts. Note both numbers. With this archive, validation and installation each report two expected messages:

```text
Info: The internal Ignore topic intentionally has no category.
Info: WordPress post 3242 has no summary. Its metadata is included, but
it is excluded from Ask AI.
```

No action is needed for these two messages. On a `Warning:` or `Error:`, stop and resolve the cause before continuing.

**Install the validated data.**

```sh
wp --path="$WP_ROOT" ehrman-discovery install-data --data-dir="$DATA_DIR"
```

**Pass:** `Success: Installed:` with the same counts, or `Already installed; data unchanged` on an identical, verified rerun. Stop if the counts differ.

**Verify the installation.** Use the package root here, not the data subdirectory.

```sh
wp --path="$WP_ROOT" ehrman-discovery status --verify-package="$PACKAGE"
```

**Pass:** every row says `PASS` and the last line reads:

```text
Success: Installation verified. Production or full sandbox: Step 4. Sandbox missing posts: section 5.
```

This check compares the release and files with database counts, vector coverage and the installation receipt (the plugin's record of the original import). It counts search records, not WordPress articles. Posts marked Ignore or missing a summary do not require vectors.

**If a check fails:** Stop. If `release.json` cannot be read, check that `$PACKAGE` points to the folder containing that file and that the maintenance user can read it. Confirm the site and release, then rerun validation. Do not force a replacement.

<!-- page -->

### Step 4. Link metadata to WordPress articles

**Required in production and on a full sandbox.** Linking saves WordPress post IDs so publishers can edit metadata. It leaves original blog URLs, articles and vectors unchanged and makes no AI calls.

#### 4.1 Preview without writing links

Repeat **Identify the site** in Step 1 from the package folder. Stop if the URL, host, database or prefix differs. Keep publishing, edits and imports paused. Back up the database again before linking.

```sh
wp --path="$WP_ROOT" ehrman-discovery link-posts \
  --source-site=https://ehrmanblog.org --verify-package="$PACKAGE"
```

`--path` selects the installation. Keep `--source-site` unchanged: it identifies the original blog URLs. The plugin checks the published post's ID, normalized title, permalink path and query. The sandbox domain can differ.

#### 4.2 Review the preview

Only unresolved posts are listed by default. The fingerprint lets Step 4.3 check that the matches have not changed.

- **All imported posts matched. Ready to apply links.** Confirm zero unresolved. Copy the full fingerprint.
- **All imported posts are already linked. No action needed.** Skip to Step 4.4.
- **Unresolved posts or an error:** Stop. Investigate the IDs and preview again. Use `--show-all` for details.

#### 4.3 Apply the reviewed matches

Replace `PREVIEW_FINGERPRINT` with this site's code. If matches change, repeat Steps 4.1 and 4.2.

```sh
wp --path="$WP_ROOT" ehrman-discovery link-posts \
  --source-site=https://ehrmanblog.org --verify-package="$PACKAGE" \
  --apply --expect=PREVIEW_FINGERPRINT
```

**Pass:** `Success: All imported posts are linked. Verify the links in Step 4.4.`

#### 4.4 Verify all links

```sh
wp --path="$WP_ROOT" ehrman-discovery status \
  --verify-package="$PACKAGE" --require-linked
```

**Pass:** All rows, including **Linked posts**, say `PASS`. The last line reads `Success: All imported posts are linked to their published WordPress articles.` On failure, keep publishing paused and see section 7.5.

In **Blog Search > Post Metadata**, find a known imported article and select **View**. Confirm **Approved**, the original URL, the correct WordPress ID and an enabled **Edit Metadata** button. Unlinked records are read-only.

**Analysis is not configured** is expected on a sandbox without an API key. Do not regenerate metadata during installation. See section 5.2.

<!-- page -->

## 5. Website integration

### 5.1 Search pages and navigation

In **Pages > All Pages**, find the three managed pages. Use **View** to confirm each displays the search interface. If a page is missing or unrelated, stop and check for address conflicts. Do not create duplicates.

| Page | Shortcode | Default address |
| --- | --- | --- |
| Browse Topics | `[ehrman_browse_topics]` | `/browse-topics/` |
| Keyword Search | `[ehrman_keyword_search]` | `/keyword-search/` |
| Ask AI | `[ehrman_ask_ai]` | `/ask-ai/` |

- **Menu only:** Add all three pages under **Search** in the navigation menu. Their addresses stay the same.
- **Nested addresses:** Create a **Search** page with the slug `blog-search`. Set it as the parent of each existing page. Browse Topics becomes `/blog-search/browse-topics/`. Avoid `/search/` unless the team has ruled out conflicts with WordPress's own search results.
- **Both layouts:** Keep the existing page IDs. Use one shortcode per page in a Shortcode block or compatible builder field. Link the pages, not hardcoded addresses, in desktop and mobile menus. See section 5.6 for styling. The same tests apply to both layouts.

### 5.2 Configure OpenAI

The OpenAI API key is the only required AI setting. The default models and embedding settings need no changes. See section 9.4 for defaults and optional overrides.

**Sandbox:** Wait until sections 6.1-6.3 pass. **Production:** Set the key before resuming publishing. Installation and linking need no key.

1. In the host's secrets or environment settings, set `OPENAI_API_KEY` to the blog's project key. Ask AI, metadata generation and vectors share it. Keep it out of delivery files, browser code, logs and test reports.
2. Apply it to PHP and any separate scheduled worker. Reload services as needed. A PHP constant with the same name overrides the environment variable, even if blank.
3. If WP-CLI uses the same environment, check for the key without displaying it:

```sh
wp --path="$WP_ROOT" eval '
echo EhrmanBlogDiscovery\Post_Ingestion_Settings::is_configured()
    ? "Key present" : "Key missing", PHP_EOL;'
```

`Key present` confirms only that WP-CLI can read a value. It does not verify API access. If missing, check which service received the secret. With approval for charges, confirm web and scheduled requests on the sandbox (section 6.4).

### 5.3 Publishing defaults

In **Blog Search > Settings**, confirm **Metadata Generation** (default **Automatic**). Publishers can override it before first publication. Choose **Manual** if AI or scheduling is not ready. Manual generation still needs a key.

<!-- page -->

### 5.4 Add Post transition

The new form uses WordPress's classic editor. The separate Classic Editor plugin is not required. Our plugin does not deactivate other extensions.

1. **Identify the existing controls.** Use the inventory from Step 1. Check the theme, custom code and plugins for editor replacements, save actions, tags, shortcodes and access rules.
2. **Check for overlap on the sandbox.** Start with the existing setup. After the automated tests, use the publishers' accounts to open **Posts > Add Post**. Check for duplicate fields, conflicting editors and actions that run twice on save.
3. **Decide what to disable.** If an old extension only replaces Add Post, deactivate it on the sandbox and retest. If it also supplies other features, disable only overlapping controls and save actions. If they cannot be separated, resolve that dependency before launch. Do not uninstall it or remove stored data.
4. **Verify on the sandbox.** Keep membership rules, shortcodes, SEO and theme features in place. Complete section 6.4. Record what changed and how to reverse it. On production, apply only the approved changes.

New posts use the form for users with the permissions in section 3. Posts saved with it reopen in the same form. Older posts that never used it and posts with block content keep their existing editor. Use **Blog Search > Post Metadata** if an article has no metadata panel.

**Custom roles.** The form and manual or automatic metadata require `publish_posts` and `edit_post` for the article. WordPress checks the current author, not who generated the metadata. Working on other authors' posts requires `edit_others_posts`. Audience requires permission to assign post tags. Proofreading Status needs only permission to edit the post.

The other Blog Search screens and unlinked imports require `manage_options`. Do not grant this permission just to let staff publish. WordPress publishing roles are separate from Gold and Platinum reader access.

### 5.5 Membership and public previews

The plugin assigns tags and inserts shortcodes. The site's membership rules determine access. **Audience** and **Public Preview Cutoff** are independent. Neither replaces testing the actual reader experience.

**Audience.** Confirm both Gold and Platinum WordPress tags exist and match the membership rules. All Users is the default for new posts. Changing to All Users removes both membership tags, not unrelated tags or preview shortcodes.

**If a tag update fails, the post may already be live.** WordPress saves the article before the plugin applies the audience tag. Check access immediately. If necessary, take the post offline until access is correct.

**Public preview.** Verify that `standardcta` and `mepr-show` are registered. In **Blog Search > Settings > Public Preview Cutoff**, confirm the published MemberPress partial rule ID, not a membership ID. The initial value is 674. Check it on this site before use. Match the shortcode format to the installed integration:

```text
Current: [standardcta][mepr-show rules="674"]
Legacy:  [standardcta][mepr-show if="rule: 674"]
Closing: [/mepr-show]
```

Insert Cutoff uses these settings. Update Cutoff preserves the original format and rule; remove and reinsert to change them. Text after the closing shortcode is outside the protected section. An unverified MemberPress setup warns but does not block publishing. Damaged plugin-managed cutoff codes can block it.

<!-- page -->

### 5.6 Customizing search page appearance

On the sandbox, compare the default styles for Browse Topics, Keyword Search and Ask AI with the redesigned blog. You can match the design without changing search behavior.

#### Match the site layout

Use the theme or page builder for the header, navigation, footer, content width and outer spacing. Keep one shortcode per page, even when the builder offers separate desktop and mobile layouts.

#### Style the search controls and results

Use the site's custom CSS or a child theme stylesheet. Load it after the plugin stylesheet (handle: `ehrman-blog-discovery`). Plugin updates can overwrite edits to the plugin's own CSS.

Scope styles to `.ebd-discovery`. This example changes the width, fonts, links and heading accents. Substitute the site's colors and fonts loaded by the theme.

```css
.ebd-discovery {
    max-width: 72rem;
    --ebd-body-font: Arial, sans-serif;
    --ebd-heading-font: Georgia, serif;
    --ebd-blue: #165d69;
    --ebd-blue-dark: #103f48;
    --ebd-maroon: #165d69;
    --ebd-maroon-soft: #eaf4f5;
}
```

Ask AI sets its own button colors. These rules restyle **Submit** only when enabled and increase spacing between results on wider screens.

```css
.ebd-discovery .ebd-question-interpret:enabled {
    background: var(--ebd-blue);
    border-color: var(--ebd-blue);
}
.ebd-discovery .ebd-question-interpret:enabled:hover,
.ebd-discovery .ebd-question-interpret:enabled:focus-visible {
    background: var(--ebd-blue-dark);
}
@media (min-width: 768px) {
    .ebd-discovery .ebd-post-item { padding-block: 1.25rem; }
}
```

#### Verify the finished pages

Preserve form IDs, field names, CSS classes, `data-ebd-*` attributes and results containers. The search scripts use them.

On desktop, tablet and phone, check all three pages for readable contrast, visible keyboard focus and long titles that wrap. Make sure suggestions are not clipped. Test the finished pages in section 6.4.

<!-- page -->

## 6. Testing and acceptance

### 6.1 Prepare the sandbox

**Never run the test ZIP on production.** Use a disposable, backed-up sandbox with the matching import, no editorial changes and scheduled jobs paused. Do not run individual files in `regressions/`. Some can drop tables.

Use the Step 1 shell. The tests use temporary keys and simulate API responses. Leave `OPENAI_API_KEY` unset. Do not define a PHP constant, even a blank one.

```sh
wp --path="$WP_ROOT" eval 'echo wp_get_environment_type(), PHP_EOL;'
python3 --version
wp --path="$WP_ROOT" eval '
echo function_exists("proc_open") ? "proc_open OK" : "proc_open missing";'
wp --path="$WP_ROOT" eval '
if ( defined( "OPENAI_API_KEY" ) || EhrmanBlogDiscovery\Post_Ingestion_Settings::is_configured() ) {
    WP_CLI::error( "Remove the sandbox CLI key and constant before testing." );
}
WP_CLI::success( "No CLI key configured." );'
```

**Pass:** `staging`, `development` or `local`; Python 3.10+; `proc_open OK`; and `No CLI key configured.` Otherwise stop. Never relabel production to bypass the guard.

Extract outside the web root. Use a new folder each time. After reconnecting, restore the Step 1 variables and restart at 6.1.

```sh
RUN=$(mktemp -d /tmp/ehrman-tests.XXXXXXXX)
python3 -m zipfile -e "$PACKAGE/ehrman-discovery-developer-tests.zip" "$RUN"
TESTS="$RUN/ehrman-discovery-developer-tests"
```

### 6.2 Capture and compare search results

Searches use the WordPress database. The test checks the JSON files against checksums in `baseline.json` to confirm both runs use the same source data. It then compares counts, results and order.

If PHP defines `EHRMAN_DISCOVERY_IMPORT_DIR`, confirm it points to the same data and omit `--exec`.

```sh
wp --path="$WP_ROOT" \
  --exec='define("EHRMAN_DISCOVERY_IMPORT_DIR", getenv("DATA_DIR"));' \
  eval-file "$TESTS/capture.php" "$TESTS/cases/search.json" "$RUN/actual.json"
```

**Pass:** `Success: Captured 22 cases with no AI calls.` Compare the capture to the reference:

```sh
python3 "$TESTS/compare.py" "$TESTS/baseline.json" "$RUN/actual.json"
```

**Pass:** Exit code 0 and the following line. Otherwise stop and see section 6.3.

```text
PASS: 22 cases; identical data fingerprints, counts, results and ordering.
```

<!-- page -->

### 6.3 Run the regression tests

**Resolve comparison errors first.** Never overwrite `baseline.json` with your capture.

- **FAIL (exit 1):** Review differences. Check the release, search settings and any editorial changes.
- **INVALID capture (exit 2):** Check paths and output. Restart at 6.1. Captures cannot overwrite files.

**After a pass**, test search rendering, analytics, metadata, publishing and linking. This suite uses temporary records and simulated AI responses. Database ID counters may advance even after rollback.

```sh
wp --path="$WP_ROOT" eval-file "$TESTS/run-regressions.php"
```

**Pass:** The command exits successfully and ends with `Plugin regression checks: OK`. Allow several minutes between messages. On failure, record the first error, version and environment without private content.

### 6.4 Check the site with publishers

With approval for charges, configure the sandbox key (section 5.2). Resume sandbox jobs and test edits. Use the site's theme, membership rules and publisher accounts. Record pass, fail or not tested for each check.

| Sandbox check | Expected result |
| --- | --- |
| Browse Topics | Desktop and mobile menus open the managed pages. Topic links stay on the chosen path. Matching imported results open the original blog, even after linking. |
| Keyword Search | Keyboard suggestions work. Combining terms returns matching articles. Pagination keeps the search path and filters. |
| Ask AI | The form submits to the correct page. A publisher confirms an approved question returns relevant articles. |
| Staff permissions | Test posts by two writers. An Author can review only their own metadata. An Editor can review both. Neither sees administrator screens. |
| Add Post | No duplicate controls or save actions. Reopen a draft. Media, featured image and settings persist. The Posts list shows proofreading status. Check private video playback. |
| Manual metadata | Generated metadata waits for review. Approval makes it searchable and the vector completes. |
| Automatic metadata | Both immediate and scheduled posts publish on time and complete metadata and vector processing without manual approval. |
| Imported article | On a full sandbox, open **Edit Metadata** for an imported post. **Cancel Changes** leaves its approved metadata intact. |
| Audience | Gold and Platinum apply their respective tags. All Users clears only those tags. Platinum members can read Gold posts. Gold members cannot read Platinum-only posts. |
| Public preview | Check visitors and each tier, including scheduled posts. Only authorized readers see protected text. Public posts without a cutoff remain fully visible. |

Keep results, site and release details private. Resolve failures and obtain site-owner sign-off on results and exceptions.

<!-- page -->

## 7. Production deployment

### 7.1 Before installation

1. Agree on a cutoff. Identify posts due during the freeze. Pause editing, publishing, imports and scheduled jobs before preparing the final archive.
2. Get one complete package covering all posts published through the cutoff. Never mix releases or copy the sandbox database to production.
3. If code or data changed, install the final package on a clean sandbox. Repeat automated tests and affected publisher checks. Obtain approval for any checks not performed, including linking.

**Stop unless** `searchReference` in `release.json` is `approved` and the site owner authorizes launch. Passing installation checks do not grant approval. For a candidate, request an approved package from the release owner.

### 7.2 Install and integrate

On the live server, extract the final package (section 2) and verify production prerequisites (section 3). In a new shell, complete **all four steps in section 4**. Use production paths and backups. Linking requires the same source URL but a new production fingerprint.

Follow section 5 with approved production settings. Never run the test ZIP, publish test posts, edit live metadata as a test or copy sandbox settings.

### 7.3 Before resuming publishing

- **Data:** Check versions in **Guide & System Info**, Step 4.4 results and one article's metadata.
- **Site:** Open all three pages from the menus. Check links, reader access and editor controls. Get approval before a paid AI check.
- **Scheduling:** Check the server key, metadata mode and cron configuration. Agree with the publisher when overdue posts should go live before restarting jobs.

### 7.4 Resume and monitor

When checks pass, resume jobs and publishing. Record the time and approver. Confirm scheduled tasks run and check the first new article in **Blog Search > Post Metadata**.

Check posts scheduled before installation as they go live. The plugin may have no authorized publisher on file for them. If metadata is missing, create it manually. Do not republish.

### 7.5 Stop and recover

On failure, pause editing and scheduled updates. Reconcile newer changes before restoring a backup. A failed import rolls back data writes, not schema changes.

- **Incorrect links:** Restore the pre-link backup from Step 4.1. There is no bulk unlink command.
- **Full rollback:** Restore the matching database, site files, configuration and editor settings. Uninstalling the plugin alone preserves search data.

<!-- page -->

## 8. Maintenance

### 8.1 Check the running site

Check versions, database connection and counts in **Blog Search > Guide & System Info**. For a terminal check, set `WP_ROOT` as in Step 1.

```sh
wp --path="$WP_ROOT" ehrman-discovery status
```

Expect `Import state: complete`, `Database connected: yes` and current vectors for all eligible posts (a source ID, a summary and no Ignore topic). Investigate nonzero counts below:

- **Missing:** An eligible post has no vector.
- **Stale:** A vector fails validation or no longer matches its title, summary, model or dimensions.
- **Obsolete:** A stored vector no longer belongs to an eligible post.

Use `--verify-package` only at installation. Editorial changes can alter the original counts.

### 8.2 Maintain the index

Use WordPress after import. Do not overwrite editorial changes with another archive.

- **New posts:** Changing the publishing default does not process existing posts.
- **Revisions:** Article edits do not regenerate metadata. Use **Edit Metadata** or **Regenerate Metadata**. The existing version remains active until the revision is approved.
- **Removal:** Trash retains linked metadata. Permanent deletion triggers cleanup. Back up plugin tables and WordPress options with the site.

### 8.3 Troubleshooting

| Symptom | First action |
| --- | --- |
| Imported metadata is read-only | Check linking, permissions and `EHRMAN_DISCOVERY_POST_SOURCE` (section 3). Open the record in Post Metadata. |
| Metadata stays queued | Check cron, publisher permissions and the job status. Recover from Post Metadata rather than republishing. |
| Manual generation fails | Check saved text, API access and PHP or proxy timeouts. Read the displayed error before retrying. |
| Approved but the vector failed | Use **Retry Vector** in the editor or **Retry semantic vector** in Post Metadata. |
| Wrong search page | Check the page slug, shortcode and template before creating a duplicate. |
| Membership warning | Check the tag, active rule and opening and closing codes. Verify the signed-out view immediately. |

<!-- page -->

## 9. Technical reference

### 9.1 Code and data layout

Extract `plugin-source.zip` and open `ehrman-blog-discovery/ehrman-blog-discovery.php`. Installation requires no Composer or Node build.

| Location | Responsibility |
| --- | --- |
| `src/Core/` and `src/Http/` | Registration, schema, pages, menus and REST endpoints |
| `src/Import/` | Validation, installation, verification and post linking |
| `src/Browse/` and `src/KeywordSearch/` | Hierarchy, keyword matching, suggestions and result rendering |
| `src/AskAI/` and `src/Analytics/` | Retrieval, vector operations, usage and cost reports |
| `src/Ingestion/` | Post form, editorial approval, background jobs and cleanup |
| `src/Shared/` | Shared utilities and OpenAI credentials |
| `templates/` and `assets/` | Public and admin markup, scripts, styles and bundled export assets |

**PHP checks (development only).** From the directory containing `composer.json`, run:

```sh
composer install
composer check
```

`composer check` runs `composer lint` (WordPress Coding Standards) and `composer analyse` (WordPress-aware PHPStan at maximum level). Both must pass. Optional: `composer lint:fix` reformats files. Review changes and rerun `composer check`.

**Plugin assets.** For site styling, see section 5.6. To change the plugin itself, edit `assets/src/`, not the generated `assets/js/discovery.js` or `assets/css/discovery.css`. Request the repository build tools for `sourceCommit` in `release.json` before rebuilding. Preserve form IDs, script hooks and REST fields.

### 9.2 Publishing and review

Automatic mode queues metadata, approval and vector creation on first publication. A failure leaves the article published. Retry the failed step in **Blog Search > Post Metadata**. Manual generation runs while the editor waits. Regenerate if the source, vocabulary or revision changes before approval.

Generation uses article text and any private transcript. It does not transcribe recordings. Automatic mode requires written content on the new form. Manual mode allows media-only posts with **Needs text**.

Editors can add existing topics and keywords, remove suggestions and approve new keywords the model proposes. A title or summary change may require a new vector.

Proofreading status signals when recording can start. Staff who can edit the post see it in the Posts list. It does not block publishing and readers cannot see it.

<!-- page -->

### 9.3 Topics and relationships

**Manage Topics** maintains the hierarchy in the database. Subject areas and categories can share links, as can categories and topics. A subject area can start empty. A category needs a topic but need not have a subject area. Editable topics require a category. A topic can have no articles.

Unlinked categories are not part of a subject-area browse path. Names are read-only after creation. Topic description changes affect future generation and can invalidate pending proposals. They do not retag existing articles.

**Allow Deletion** defaults to disabled. When enabled, deleting a subject area removes its links, not its categories. Deleting a category cannot orphan a topic. An assigned or internal topic cannot be deleted. PDF and CSV exports describe the hierarchy; they are not import files or database backups.

### 9.4 AI Models, Search Data and Vectors

`ehrman-data/` holds `ehrman_post_search_index.json`, `ehrman_post_topics.json`, `ehrman_post_categories.json`, `ehrman_post_subject_areas.json` and `ehrman_post_embeddings.jsonl.gz`. The vector package contains a header and one record per eligible post. Each record identifies its source post and title-and-summary input. Import checks compatibility, content hashes, duplicates, vector values and coverage before writing.

The plugin defaults below require no overrides for this package. Keep embedding settings aligned with the installed vectors. A different model or dimension count needs a compatible index.

| Purpose | Optional setting | Default |
| --- | --- | --- |
| Ask AI review | `EHRMAN_DISCOVERY_AI_MODEL` | `gpt-5.4-mini` |
| Post metadata | `EHRMAN_INGESTION_OPENAI_MODEL` | `gpt-6.2-sol` |
| Embeddings | `EHRMAN_DISCOVERY_EMBEDDING_MODEL` | `text-embedding-3-small` |
| Dimensions | `EHRMAN_DISCOVERY_EMBEDDING_DIMENSIONS` | `512` |

### 9.5 Cost reporting

**AI Analytics** separates Ask AI query embeddings and candidate review from Post Metadata generation and post vectors. **Overview** combines the two. Vector retries stay with the same generation run. Regenerating starts another run. Importing supplied vectors does not incur AI charges.

Date ranges use New York time. Totals reflect retained events, not the provider invoice. Unknown costs are not zero. Deleting a post does not delete its recorded AI costs. Keep question exports and usage reports private.
