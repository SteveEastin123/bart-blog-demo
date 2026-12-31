# Ehrman Search Installation and Integration Guide

**Ehrman Blog Search 1.0.0** | Database schema **1.16.0** | Revised December 29, 2026

## 1. Introduction

Ehrman Blog Search gives readers three ways to find articles. The same WordPress plugin helps staff publish posts and keep the search index current.

**First sandbox installation:** Follow [sections 2](#2-package-contents) through [5](#5-website-integration), then use the **Testing Guide**. **First production deployment:** Start with [section 6](#6-production-deployment). **Plugin already installed:** Use [section 7.4](#74-plan-an-upgrade) instead of repeating the import.

### Contents

1. [Introduction](#1-introduction) | Choose the right path
    - [1.1 What's included](#11-whats-included) | Reader, publisher and administrator tools
    - [1.2 Integration responsibilities](#12-integration-responsibilities) | What the development team needs to do
2. [Package contents](#2-package-contents) | What to upload and what to keep private
3. [Prerequisites](#3-prerequisites) | Review the site before installation
    - [3.1 Review existing Add Post customizations](#31-review-existing-add-post-customizations) | Decide what to keep or disable
    - [3.2 Technical prerequisites](#32-technical-prerequisites) | Hosting, tools and permissions
    - [3.3 Check search page addresses](#33-check-search-page-addresses) | Prevent conflicts before activation
    - [3.4 Choose the sandbox path](#34-choose-the-sandbox-path) | Decide whether to link articles
4. [Installation](#4-installation) | Verify, activate and import; link when required
    - [4.1 Check the destination](#41-confirm-the-destination-and-back-up) | Verify the package, identify the database and back up
    - [4.2 Activate the plugin](#42-install-and-activate-the-plugin) | Create the tables and search pages
    - [4.3 Import search data](#43-import-and-verify-the-search-data) | Validate, install and verify the supplied records
    - [4.4 Link articles](#44-link-metadata-to-wordpress-articles) | Match records to existing WordPress posts
5. [Website integration](#5-website-integration) | Navigation, styling, AI, publishing and membership
6. [Production deployment](#6-production-deployment) | Final data, release checks and rollback
7. [Maintenance and Troubleshooting](#7-maintenance-and-troubleshooting) | Status checks, search data and upgrades
8. [Technical reference](#8-technical-reference) | Source files, permissions and OpenAI settings

### 1.1 What's included

| Component | What it provides |
| --- | --- |
| Browse Topics | Readers explore articles by subject area, category and topic. |
| Keyword Search | Readers find articles using keywords and filters. |
| Ask AI | Readers find relevant articles by asking a question. |
| Add Post extension | Publishers set the audience, proofreading status, public preview cutoff and metadata mode in the WordPress editor. |
| Post Metadata | Staff can generate metadata automatically or manually, review and edit it, and check search vector status. |
| Manage Topics | Editors and Administrators can view and export subject areas, categories and topics as PDF or CSV. Only Administrators can make changes. |
| AI Analytics | Editors and Administrators can review questions, AI reviews and costs by post. |
| Settings and Guide & System Info | Site defaults, installation status and the Publisher Guide. |
| Historical search data | Archive metadata and search vectors for eligible posts. |

### 1.2 Integration responsibilities

Before deployment, the development team should use a private copy of the blog (a sandbox) to:

- Review existing Add Post customizations and disable only overlapping features ([section 3.1](#31-review-existing-add-post-customizations)).
- Install the plugin and import the data ([section 4](#4-installation)). Link posts only on a full sandbox ([section 3.4](#34-choose-the-sandbox-path)).
- Add the three search pages to the site's navigation ([section 5.1](#51-add-the-three-search-tools-to-the-site-menu)).
- Configure OpenAI for the web server and scheduled jobs ([section 5.2](#52-configure-openai-before-testing)).
- Preserve membership rules and verify who can read past the public preview cutoff ([section 5.3](#53-membership-and-public-previews)).
- Match the search pages to the redesigned site's layout, colors and fonts ([section 5.4](#54-customizing-search-page-appearance)).

<!-- page -->

## 2. Package contents

Extract the ZIP outside the web root on the target server. **Install only `ehrman-blog-search.zip` as a plugin.** Keep the package private and intact through verification.

The outer folder name varies by release.

```text
Ehrman-Blog-Search-<release>/
|-- START-HERE.md
|-- ehrman-blog-search.zip
|-- plugin-source.zip
|-- release.json
|-- SHA256SUMS.txt
|-- docs/
|   |-- Ehrman-Search-Installation-and-Integration-Guide.pdf
|   |-- Ehrman-Search-Developer-Reference.pdf
|   |-- Ehrman-Search-Testing-Guide.pdf
|   |-- Ehrman-Search-Publisher-Guide.pdf
|   +-- Ehrman-Search-Publisher-Guide.html
+-- ehrman-data/
    |-- ehrman_post_categories.json
    |-- ehrman_post_embeddings.jsonl.gz
    |-- ehrman_post_search_index.json
    |-- ehrman_post_subject_areas.json
    +-- ehrman_post_topics.json
```

| Item in the extracted folder | Purpose |
| --- | --- |
| `START-HERE.md` | This guide in Markdown, with commands you can copy. |
| `ehrman-blog-search.zip` | Installs the plugin, search pages and Publisher Guide. |
| `plugin-source.zip` | Plugin source and PHP development configuration. |
| `ehrman-data/` | Post metadata and the Ask AI vector index. No full articles. |
| `release.json` and `SHA256SUMS.txt` | Version, archive dates, counts, review status for expected search results and file checksums. |

**Guides in `docs/`**

| Guide file | When to use it |
| --- | --- |
| `Ehrman-Search-Installation-and-Integration-Guide.pdf` | Install, integrate and maintain the plugin. |
| `Ehrman-Search-Developer-Reference.pdf` | Trace workflows, database tables and code. |
| `Ehrman-Search-Testing-Guide.pdf` | Test publishing and member access in the sandbox. |
| `Ehrman-Search-Publisher-Guide.pdf` | Train staff on posts, metadata, topics and AI Analytics. Also available as HTML. |

<!-- page -->

## 3. Prerequisites

### 3.1 Review existing Add Post customizations

**Before activation**, review anything that changes Add Post. This plugin does not require Classic Editor or automatically disable other extensions.

1. **Inventory existing features.** List plugins, theme code and save actions that affect Add Post. Ask publishers which controls they still need.
2. **Resolve overlaps.** If the existing extension only customizes Add Post, deactivate it on the sandbox after the backup in [step 4.1.3](#413-pause-publishing-and-back-up). If it also handles membership, shortcodes or SEO, disable only overlapping controls and save actions.
3. **Record how to reverse each change.** After setup, use the **Testing Guide** to check the editor with the publishing team. Apply only approved changes to production.

**Do not uninstall the existing extension or delete its data during this review.**

### 3.2 Technical prerequisites

- **Host:** WordPress 6.5+, PHP 8.1+, zlib for vectors and DOM for preview cutoffs.
- **Command line:** Both methods require a Linux shell, `sha256sum` and WP-CLI (`wp`). The dashboard installs the plugin only. Run WP-CLI as the site's maintenance user to import, verify and link data.
- **Database:** Use the WordPress connection. MariaDB is the tested target. Allow table and index creation, upgrades, transactions and named locks. Use InnoDB for plugin tables, WordPress options and, for linking, WordPress posts.
- **Services:** Check REST access, scheduled tasks (cron) and outbound HTTPS to `api.openai.com`.
- **Staff:** Authors manage their own posts and metadata. Editors can also work on others' posts, view and export the topic structure, and read all AI reports. Only Administrators can change the structure or settings, export AI reports or reset analytics. See [section 8.2](#82-wordpress-permissions).

#### Prevent premature access to search pages

After activation, the plugin automatically creates and publishes any missing Browse Topics, Keyword Search and Ask AI pages. Readers can open them by URL even before you add menu links.

- **Sandbox:** Keep the test site private. If you copied the live blog, disable email and feed delivery to subscribers before activating the plugin.
- **Production:** Before activation, restrict access to the three search tools. **The rest of the blog can stay online.** Sitewide maintenance mode is optional.

Give the release team access to test the pages. Keep the restrictions until the checks in [section 6.2](#62-production-installation) pass. These temporary measures do not replace the blog's membership rules.

<!-- page -->

### 3.3 Check search page addresses

In **Pages > All Pages**, look for the addresses below. Check the slug and page content, not just the title. Check the top-level addresses even if you plan to nest the pages later.

| Address | What happens if the page already exists |
| --- | --- |
| `/ask-ai/` or `/browse-topics/` | An unrelated page without a recognized search shortcode can stop setup of **all three** pages. Activation can still succeed. |
| `/keyword-search/` | The plugin can reuse the existing page without inserting a shortcode. Readers may see the old content instead of Keyword Search. |

**If a page belongs to the new search feature**, confirm the intended shortcode in [step 5.1.1](#511-verify-the-search-pages). **If it belongs to something else**, stop. Agree with the owner on how to preserve its content and incoming links. Resolve the conflict after backup and before activation. Do not overwrite an unrelated page or create a duplicate.

Also check `browse-topics-1`, `browse-topics-2`, `ask-a-question`, `ask-ai-1`, `ask-ai-2` and `ask-ai-3`. The plugin redirects legacy addresses and can update older search pages. If `/ask-ai/` is absent, an unrelated page at `/ask-ai-2/` can also block setup.

**Pass:** Each address is available or reserved for the right tool. After import, follow [step 5.1.1](#511-verify-the-search-pages).

### 3.4 Choose the sandbox path

A **full sandbox** contains every imported article as a published WordPress post with its original ID, title, permalink path and query string. The domain can differ.

| Sandbox contents | Installation and testing |
| --- | --- |
| **All original articles** | Complete [sections 4.1](#41-confirm-the-destination-and-back-up) through [4.4](#44-link-metadata-to-wordpress-articles), including the linked article check in [step 4.4.3](#443-verify-all-links). Then complete [section 5](#5-website-integration). |
| **Some or all articles missing** | Complete [sections 4.1](#41-confirm-the-destination-and-back-up) through [4.3](#43-import-and-verify-the-search-data). Skip [section 4.4](#44-link-metadata-to-wordpress-articles) entirely and continue with [section 5](#5-website-integration). Test search and new sandbox posts within the approved scope. Linking and editing imported metadata remain untested. |

Imported results open the original blog URLs in either sandbox. Do not edit the live blog during testing. Unlinked imports are read-only.

**Production:** Always complete [section 4.4](#44-link-metadata-to-wordpress-articles). If a match fails on production or a full sandbox, investigate the mismatch. Never change a live permalink to force a match.

<!-- page -->

## 4. Installation

**Copy commands from `START-HERE.md`.** Run one block at a time in the same shell. A trailing backslash continues a command on the next line. Stop on errors or unexpected warnings.

### 4.1 Confirm the destination and back up

**New installations only.** Already installed? Stop and plan an upgrade ([section 7.4](#74-plan-an-upgrade)).

#### 4.1.1 Verify the package files

Open a shell in the extracted folder containing `START-HERE.md`. Verify the files before changing WordPress.

```sh
sha256sum -c SHA256SUMS.txt
```

**Pass:** Every listed file reports `OK`. Otherwise, stop and obtain a new package.

In `release.json`, check `plugin`, `oldest` and `newest`. The `searchReference` field records whether the release owner approved the expected search results. **Candidates are for sandbox use only.**

#### 4.1.2 Identify the WordPress installation

Replace `/path/to/this/wordpress` with the folder containing `wp-admin`. Keep the quotes. If you reconnect, return to the extracted package folder and repeat this block.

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

**Pass:** The home URL, database host, database name and table prefix match the target site. Record all four. Stop if any differ or the sandbox and live site share a database.

#### 4.1.3 Pause publishing and back up

Pause edits, publishing, scheduled jobs and imports. Back up the site files, settings and database.

**Pass:** Updates are paused and the backup is ready to restore. Resolve approved editor and page conflicts before activation. Resume jobs only as directed in [section 5.2](#52-configure-openai-before-testing) for the sandbox or [section 6.3](#63-after-deployment) for production.

<!-- page -->

### 4.2 Install and activate the plugin

**Before activation:** Review Add Post customizations ([section 3.1](#31-review-existing-add-post-customizations)), restrict access to the new search tools ([section 3.2](#32-technical-prerequisites)) and check page addresses ([section 3.3](#33-check-search-page-addresses)). Activation creates the tables. The next WordPress request can publish the search pages.

**Choose one method:** Follow [step 4.2.1](#421-method-1-wp-cli-recommended) or [4.2.2](#422-method-2-wordpress-dashboard), then verify in [step 4.2.3](#423-verify-the-installation).

#### 4.2.1 Method 1: WP-CLI (recommended)

Install and activate the plugin from the extracted package.

```sh
wp --path="$WP_ROOT" plugin install "$PACKAGE/ehrman-blog-search.zip" \
  --activate
```

**Pass:** WP-CLI confirms activation. Skip to [step 4.2.3](#423-verify-the-installation). On error, stop and resolve it first.

#### 4.2.2 Method 2: WordPress dashboard

Check the upload limit (at least 4 MB), a larger request limit and write access to uploads and plugins. Return to the shell for [section 4.3](#43-import-and-verify-the-search-data).

1. In the dashboard, select **Plugins > Add Plugin** (or **Add New Plugin**) **> Upload Plugin**.
2. Select `ehrman-blog-search.zip` from the extracted package on your computer.
3. Select **Install Now**, then **Activate Plugin**.

**Pass:** WordPress lists **Ehrman Blog Search** as active under **Plugins > Installed Plugins**.

#### 4.2.3 Verify the installation

In the WordPress dashboard, open **Blog Search > Guide & System Info**.

| Item | Expected value |
| --- | --- |
| Plugin version | 1.0.0 |
| Schema version | 1.16.0 |
| Database connection | Connected |
| Import state | Not imported |
| Imported posts | 0 |

**Pass:** All five values match. No data has been imported yet. Continue to [section 4.3](#43-import-and-verify-the-search-data).

**If a value differs:** Stop. Check the site and plugin version before importing data.

<!-- page -->

### 4.3 Import and verify the search data

Import the supplied metadata and vectors. A vector represents an article's title and summary for Ask AI. Import and linking ([section 4.4](#44-link-metadata-to-wordpress-articles)) do not change articles or URLs, create vectors or call OpenAI.

#### 4.3.1 Validate the search data

Check the four JSON files and the vector index without writing to the database.

```sh
wp --path="$WP_ROOT" ehrman-discovery install-data \
  --data-dir="$DATA_DIR" --validate-only
```

**Pass:** `Success: Validated (no writes):` followed by post and vector counts. Record both.

Validation and installation can show these notices for the supplied archive:

```text
Info: The internal Ignore topic intentionally has no category.
Info: WordPress post 3242 has no summary. Its metadata is included, but
it is excluded from Ask AI.
```

These notices need no action. For `Warning:` or `Error:`, stop and resolve the cause.

#### 4.3.2 Install the search data

Write the validated data to the plugin's tables.

```sh
wp --path="$WP_ROOT" ehrman-discovery install-data --data-dir="$DATA_DIR"
```

**Pass:** `Success: Installed:` or, on an identical rerun, `Already installed; data unchanged`. Both counts must match [step 4.3.1](#431-validate-the-search-data).

#### 4.3.3 Verify the imported data

Check the saved import record, search record counts and vectors against the package. Each eligible article needs a current vector. Articles marked Ignore or missing a summary do not.

```sh
wp --path="$WP_ROOT" ehrman-discovery status --verify-package="$PACKAGE"
```

**Pass:** Every row says `PASS` and the final message reads:

```text
Success: Installation verified. Production or full sandbox: section 4.4.
Sandbox missing posts: section 5.
```

**If a check fails:** Stop. Confirm the site, release and access to `$PACKAGE/release.json`. Then repeat [step 4.3.1](#431-validate-the-search-data). Do not force a replacement.

<!-- page -->

### 4.4 Link metadata to WordPress articles

Link each search record to its WordPress post so publishers can edit the metadata.

**Sandbox missing articles:** Note the gaps in [section 3.4](#34-choose-the-sandbox-path). Skip to [section 5](#5-website-integration). **Always link in production.**

#### 4.4.1 Preview and verify matches

If you reconnected, repeat [step 4.1.2](#412-identify-the-wordpress-installation). Preview without saving links. `--path` selects the destination. Keep `--source-site` set to the original blog, even on the sandbox.

```sh
wp --path="$WP_ROOT" ehrman-discovery link-posts \
  --source-site=https://ehrmanblog.org --verify-package="$PACKAGE"
```

**Pass:** `Unresolved: 0` and one of these messages:

- `Success: All imported posts matched. Ready to apply links.` Copy the 64 characters after **Preview fingerprint:** on the preceding line for [step 4.4.2](#442-apply-the-reviewed-matches).
- `Success: All imported posts are already linked. No action needed.` Skip to [step 4.4.3](#443-verify-all-links).

**Unresolved:** Stop. Fix each reported mismatch and repeat the preview. Use `--show-all` to list every post.

#### 4.4.2 Apply the reviewed matches

**Back up the database again.** Replace `PREVIEW_FINGERPRINT` with the value from [step 4.4.1](#441-preview-and-verify-matches).

```sh
wp --path="$WP_ROOT" ehrman-discovery link-posts \
  --source-site=https://ehrmanblog.org --verify-package="$PACKAGE" \
  --apply --expect=PREVIEW_FINGERPRINT
```

**Pass:** `Success: All imported posts are linked. Verify the links in step 4.4.3.` If matches change, repeat [4.4.1](#441-preview-and-verify-matches).

#### 4.4.3 Verify all links

Check that every imported record links to a published article.

```sh
wp --path="$WP_ROOT" ehrman-discovery status \
  --verify-package="$PACKAGE" --require-linked
```

**Pass:** Every row, including **Linked posts**, says `PASS`. The last line reads `Success: All imported posts are linked to their published WordPress articles.`

In **Blog Search > Post Metadata**, select **View** for a known import. Check for **Status: Complete**, the original URL, the right WordPress ID and an enabled **Edit Metadata** button.

**Analysis is not configured** is normal before OpenAI setup in [section 5.2](#52-configure-openai-before-testing). If a link check fails, keep publishing paused and see [section 6.4](#64-recovery). Otherwise, continue to [section 5](#5-website-integration).

<!-- page -->

## 5. Website integration

### 5.1 Add the three search tools to the site menu

While the blog is online during setup, restrict the new pages and their search API routes to the release team. See **Developer Reference**, section 5.2, for the routes.

#### 5.1.1 Verify the search pages

In **Pages > All Pages**, hover over each title and select **View**. Confirm each tool appears. Ask AI can show a configuration notice until you complete [section 5.2](#52-configure-openai-before-testing).

| Page | Shortcode | Default address |
| --- | --- | --- |
| Browse Topics | `[ehrman_browse_topics]` | `/browse-topics/` |
| Keyword Search | `[ehrman_keyword_search]` | `/keyword-search/` |
| Ask AI | `[ehrman_ask_ai]` | `/ask-ai/` |

New pages include their shortcodes. If a page is missing or unrelated, stop and check [section 3.3](#33-check-search-page-addresses). If the intended Keyword Search page lacks its shortcode, add it once and recheck. When redesigning, keep the existing page ID and just one shortcode in a Shortcode block or compatible page builder field.

#### 5.1.2 Choose the page addresses

Both options give readers the same menu, such as **Search > Browse Topics**, but different URLs.

**Option 1: Keep the existing addresses.** Leave the pages at the top level. Browse Topics stays at `/browse-topics/`. You can group the links in the menu without creating a Search page.

**Option 2: Use nested addresses.** Choose this if all three URLs should start with `/blog-search/`. Create a **Search** page with the slug `blog-search` and links to the three tools. Set it as the parent of each existing search page and save. Browse Topics now uses `/blog-search/browse-topics/`. Update links to the old addresses.

With **Plain** permalinks, both options use addresses such as `?page_id=5`. Keep the restrictions in place if you change the page addresses.

#### 5.1.3 Add the menu links

Open the site's menu editor. For example, with a block theme, go to **Appearance > Editor > Navigation**. Check whether the theme already lists the three pages. Move existing links instead of adding duplicates.

Group the three links under **Search**. Use a submenu heading for option 1 or link **Search** to the parent page for option 2. Update any separate mobile menu. On a live site, preview changes now and publish at launch.

**Pass:** Each menu link opens the right tool on desktop and mobile. Open a result from Browse Topics or Keyword Search and confirm it leads to the correct article.

<!-- page -->

### 5.2 Configure OpenAI before testing

Ask AI, post metadata generation and new search vectors share one OpenAI project key. The package contains the imported vectors, not the key.

**Sandbox:** Importing and linking articles do not require OpenAI. Before the publishing team starts testing, configure and verify OpenAI as described below. Once integration is complete, review pending jobs and restart the sandbox scheduler. Use approved test content only.

**Production:** Configure and verify the live server separately before making the search tools public or restarting jobs. Do not run sandbox tests on the live blog.

#### 5.2.1 Set the API key on the server

Metadata generation sends OpenAI the article, including protected text, and any transcript. Descriptions and keywords may reflect that content.

1. Obtain the blog's OpenAI project key from the site owner through a secure channel. Keep it out of delivery files, browser code, logs and test reports.
2. In the hosting provider's environment settings, create `OPENAI_API_KEY` and set it to the project key. All other OpenAI settings are optional ([section 8.3](#83-openai-settings)).
3. Make the variable available to WordPress PHP and any separate scheduled worker. Restart the affected services as needed.

#### 5.2.2 Check the configuration without making an API call

Open **Blog Search > Post Metadata** in WordPress. If **Analysis is not configured** still appears after setup, check that the web server's PHP process received the key. Do not regenerate metadata during installation.

If WP-CLI shares the site's environment, run this check without displaying the key:

```sh
wp --path="$WP_ROOT" eval '
echo EhrmanBlogDiscovery\Post_Ingestion_Settings::is_configured()
    ? "Key present" : "Key missing", PHP_EOL;'
```

**Pass:** WordPress shows no configuration warning and, if checked, WP-CLI reports `Key present`. If it reports `Key missing`, check the shell's environment.

#### 5.2.3 Verify Ask AI in the sandbox (paid)

The previous checks confirm only that the key is present. With charges approved, ask one question about a familiar blog topic in **Ask AI**. Confirm it returns results without an API error.

<!-- page -->

### 5.3 Membership and public previews

Ehrman Blog Search assigns WordPress tags and inserts shortcodes. **MemberPress rules control access.**

1. Under **Posts > Tags**, confirm that **Gold** and **Platinum** exist and match the tags used by the site's membership rules.
2. In **MemberPress > Rules**, find the published partial rule for post previews. Record its **rule ID**, not a membership ID. Use the default (674) only if it matches that rule.
3. Check that WordPress recognizes both shortcodes. Each line should say `registered`.

```sh
wp --path="$WP_ROOT" eval '
foreach (["standardcta", "mepr-show"] as $code) {
    echo $code, ": ", shortcode_exists($code) ? "registered" : "missing", PHP_EOL;
}'
```

**Stop if either tag, either shortcode handler or the published rule is missing.** Ask the site administrator to resolve the issue before you continue.

In **Blog Search > Settings > Public Preview Cutoff**, choose the supported **Shortcode format** and enter the verified rule ID. The examples below use 674.

```text
Current: [standardcta][mepr-show rules="674"]
Legacy:  [standardcta][mepr-show if="rule: 674"]
Closing: [/mepr-show]
```

**Pass:** Both tags and shortcode handlers are available. Reopen **Public Preview Cutoff** and confirm the saved format and rule ID match the site's active rule.

**Configuration does not prove access is restricted.** Use the **Testing Guide** to check audience and preview restrictions in the sandbox. On production, check existing articles only.

<!-- page -->

### 5.4 Customizing search page appearance

Match all three tools to the blog theme on the sandbox. Apply the approved styles on production.

#### Match the site layout

Use the theme or page builder for layout. Keep one shortcode per page across desktop and mobile.

#### Style the search controls and results

Use the site's custom CSS or a child theme stylesheet. Load it after the plugin's search stylesheet. Plugin updates can overwrite edits to the plugin's own CSS.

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

These rules style the enabled **Submit** button in Ask AI and space results on wider screens.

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

**Pass:** On desktop, tablet and phone, all three pages have readable contrast, visible keyboard focus, wrapping titles and unclipped suggestions.

**Next for the sandbox:** Have the publishing team run the six checks in the **Testing Guide**. Resolve any issues before production.

<!-- page -->

## 6. Production deployment

### 6.1 Before production deployment

**Do not install the sandbox package on the live blog.** Its metadata covers only articles published through the original handoff date. The release owner will provide a **new, complete production package** with updated metadata through the final cutoff and search vectors for eligible articles.

1. **Freeze publishing.** Agree on the cutoff with the publisher. Pause edits, publishing, imports and scheduled jobs before the release owner collects the remaining published articles.
2. **List scheduled posts.** In **Posts > All Posts > Scheduled**, record each post's title, WordPress ID and publication time. Leave these posts scheduled. Unpublished posts are not in the package.
3. **Confirm coverage.** Check that the final package includes every article published since handoff. Match each WordPress ID to `wpId` in `ehrman-data/ehrman_post_search_index.json`. If any are missing or another article goes live, stop and request a refreshed package.

### 6.2 Production installation

Back up the production database. Then repeat [sections 2](#2-package-contents) through [5](#5-website-integration) on the live WordPress site using the updated production package. Do not replace the live database with the sandbox database. You could overwrite posts, comments and membership information.

**Linking is mandatory on production**, even if the sandbox lacked original articles. Run [section 4.4](#44-link-metadata-to-wordpress-articles) with a fresh production preview fingerprint.

**Before launch:** Confirm the import and linking checks pass. Open a linked article and verify that **Edit Metadata** is available. Check all three search pages and verify access to existing posts as a visitor, Gold member and Platinum member. Do not run the sandbox test suite on the live blog.

### 6.3 After deployment

Remove the temporary restrictions on search or turn off maintenance mode. Publish the menu changes, check all three links as a visitor and resume scheduled jobs and publishing.

**Check each previously scheduled post after it goes live.** Automatic generation may not start because the plugin did not record who scheduled it. In **Blog Search > Post Metadata**, check the metadata and vector status. For missing metadata or failed vectors, see **Publisher Guide**, section 3.3. Do not republish the article.

### 6.4 Recovery

If verification fails, keep publishing paused and the new search tools private. Reconcile any newer changes before restoring a backup.

- **Incorrect links:** Restore the database backup from [step 4.4.2](#442-apply-the-reviewed-matches). There is no bulk unlink command.
- **Full rollback:** Restore the matching database, site files and settings. A failed import does not reverse schema changes. Uninstalling the plugin does not remove search data.

<!-- page -->

## 7. Maintenance and Troubleshooting

### 7.1 Check system status after launch

When troubleshooting search or preparing for an upgrade, set `WP_ROOT` as in [step 4.1.2](#412-identify-the-wordpress-installation) and run:

```sh
wp --path="$WP_ROOT" ehrman-discovery status
```

**Expected results:**

- `Import state: complete`
- `Database connected: yes`
- The `Content embeddings` line shows `0 missing, 0 stale, 0 obsolete`.

Investigate any discrepancies before upgrading. For help interpreting the vector counts, see **section 3.2 of the Developer Reference**.

Use `--verify-package` only during installation. After launch, new posts and edits can change the counts from those in the original package.

### 7.2 Managing search data after installation

Manage search metadata in WordPress. For new posts, publishers can use automatic or manual metadata generation. The development team does not need to rebuild the search index on a schedule.

**Do not reimport the original JSON files.** Doing so could overwrite changes made since installation.

Include the plugin's database tables and settings in regular WordPress backups.

Moving a post to Trash removes it from search results but preserves its linked metadata. Permanently deleting the post also removes that metadata.

<!-- page -->

### 7.3 Troubleshooting

Start with the action below. For a code-level diagnosis, use the section shown in the **Developer Reference**.

| Symptom | First action and section in the Developer Reference |
| --- | --- |
| Imported metadata is read-only | Check the ID ([step 4.4.3](#443-verify-all-links)) and access ([section 8.2](#82-wordpress-permissions)). For details, see **6.1**. |
| Metadata stays queued | Check the scheduler and the job status. Follow the example in **6.3** before retrying. Do not republish. |
| Manual generation fails | Read the error. Check saved text, API access and timeouts. Use **6.4** to locate the failing request. |
| Approved but the vector failed | Select **Retry Vector** in the editor or **Retry semantic vector** in Post Metadata. See **3.5** for job states. |
| Wrong search page or results | Check the address and shortcode ([step 5.1.1](#511-verify-the-search-pages)). For unexpected results, see **6.2** and **4.5** (caching). |
| Membership warning | Check signed-out access immediately, then verify the tag, rule and cutoff codes. See **5.3**. |

### 7.4 Plan an upgrade

Use this procedure when Ehrman Blog Search is already installed. Do not repeat the initial import or linking steps. The live database may contain editorial changes that are not in the original package.

1. **Identify the starting point.** Record the plugin and schema versions from **Blog Search > Guide & System Info**. Save the status output from [section 7.1](#71-check-system-status-after-launch) and note any existing vector issues.
2. **Confirm the upgrade path.** Obtain the release owner's instructions for the installed and target versions. Check for required schema, configuration or vector changes. If no upgrade path is confirmed, stop.
3. **Rehearse on a private copy.** Back up the site files and database. Apply the update as directed. Check versions, search results, a linked article and recent editorial changes. Repeat the relevant checks in the Testing Guide.
4. **Deploy after approval.** Pause edits and jobs, take a fresh backup and repeat the rehearsed update on production. Verify the site before resuming publishing. If verification fails, keep updates paused and follow [section 6.4](#64-recovery).

**Pass:** The plugin and schema versions match the target release. Existing links, editorial changes and settings are intact. Any changes to vector counts are explained by the upgrade instructions.

<!-- page -->

## 8. Technical reference

### 8.1 Source files and support

For styling, see [section 5.4](#54-customizing-search-page-appearance). For code changes, use `plugin-source.zip` and the **Developer Reference**: screens (2.3), data (3), diagnosis and repairs (6). Frontend builds require the development repository.

### 8.2 WordPress permissions

The plugin checks WordPress capabilities, not role names. See [section 3.2](#32-technical-prerequisites) for standard roles.

| Function | Required capabilities |
| --- | --- |
| Customized Add Post and post metadata | `publish_posts` and `edit_post` for the post |
| Work on another author's post | Also requires `edit_others_posts` |
| Set Audience | Add Post access and permission to assign WordPress tags |
| View or change Proofreading Status | `edit_post` for the post |
| View unlinked imports (read-only) | `manage_options` and `publish_posts` |
| Guide & System Info | `publish_posts` |
| View and export topics; read AI reports | `edit_others_posts` or `manage_options` |
| Topic edits, settings, AI exports and resets | `manage_options` |

Access follows the current post author. Do not grant `manage_options` just to let staff publish.

### 8.3 OpenAI settings

**Alternative API key setup:** If the host cannot set the variable in [section 5.2](#52-configure-openai-before-testing), define `OPENAI_API_KEY` in `wp-config.php` from a server-side secret. Use one method: the PHP constant overrides the environment variable even when blank.

**Built-in defaults:** Installation leaves these variables unset. Changing the embedding model or dimensions requires a compatible vector index.

| Purpose | Optional setting | Default |
| --- | --- | --- |
| Ask AI review | `EHRMAN_DISCOVERY_AI_MODEL` | `gpt-5.4-mini` |
| Post metadata | `EHRMAN_INGESTION_OPENAI_MODEL` | `gpt-6.2-sol` |
| Embeddings | `EHRMAN_DISCOVERY_EMBEDDING_MODEL` | `text-embedding-3-small` |
| Dimensions | `EHRMAN_DISCOVERY_EMBEDDING_DIMENSIONS` | `512` |
