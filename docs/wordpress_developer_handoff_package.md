# Ehrman Blog Developer Guide

**Ehrman Blog Discovery 1.0.0** | Database schema **1.16.0** | Revised December 28, 2026

## 1. Introduction

Use this **Developer Guide** to install, integrate, test and maintain Ehrman Blog Discovery. Test on a private copy of the site (a sandbox) before deploying to the live blog. The site's membership rules still control access.

For sandbox installation, follow **sections 2 through 6**. For production deployment, begin with **section 7**.

Use the **Testing Guide** for sandbox checks and the **Publisher Guide** for adding posts (section 2), metadata (3), topics (4) and AI Analytics (5).

### Contents

1. [Introduction](#1-introduction) | Choose the right path
2. [Package contents](#2-package-contents) | What to upload and what to keep private
3. [Prerequisites](#3-prerequisites) | Review the site before installation
    - [3.1 Review existing Add Post customizations](#31-review-existing-add-post-customizations) | Decide what to keep or disable
    - [3.2 Technical prerequisites](#32-technical-prerequisites) | Hosting, tools and permissions
4. [Installation](#4-installation) | Follow sections 4.1 through 4.4 in order
    - [4.1 Check the destination](#41-confirm-the-destination-and-back-up) | Verify the package, identify the database and back up
    - [4.2 Activate the plugin](#42-install-and-activate-the-plugin) | Create the tables and search pages
    - [4.3 Import search data](#43-import-and-verify-the-search-data) | Validate, install and verify the supplied records
    - [4.4 Link articles](#44-link-metadata-to-wordpress-articles) | Match records to existing WordPress posts
5. [Website integration](#5-website-integration) | Navigation, styling, AI, publishing and membership
6. [Testing and acceptance](#6-testing-and-acceptance) | Sandbox handoff, acceptance and sign-off
7. [Production deployment](#7-production-deployment) | Final data, release checks and rollback
8. [Maintenance](#8-maintenance) | Changes after launch and troubleshooting
9. [Technical reference](#9-technical-reference) | Source files, permissions and OpenAI settings

## 2. Package contents

Extract the ZIP outside the web root on the target server. **Install only `ehrman-blog-discovery.zip` as a plugin.** Keep the package private and intact through verification.

| Item in the extracted folder | Purpose |
| --- | --- |
| `START-HERE.md` | This guide in Markdown. Copy installation commands from here. |
| `ehrman-blog-discovery.zip` | Installable plugin with built assets and publisher help. |
| `plugin-source.zip` | Plugin source and PHP development configuration. |
| `ehrman-data/` | Four metadata files (JSON) and a compressed vector index for Ask AI. No full articles. |
| `release.json` and `SHA256SUMS.txt` | Version, archive dates, counts, review status for expected search results and file checksums. |

**Guides in `docs/`**

| Guide file | When to use it |
| --- | --- |
| `Ehrman-Blog-Developer-Guide.pdf` | Install, integrate and maintain the plugin. |
| `Ehrman-Blog-Technical-Design-Guide.pdf` | Trace a workflow, inspect the database or find the source file to change. |
| `Ehrman-Blog-Testing-Guide.pdf` | Run sandbox checks and record sign-off. |
| `Ehrman-Blog-Publisher-Guide.pdf` | Train publishers. The same guide is also available as `Ehrman-Blog-Publisher-Guide.html`. |

<!-- page -->

## 3. Prerequisites

### 3.1 Review existing Add Post customizations

**Before activation**, review anything that changes Add Post. This plugin does not require Classic Editor or automatically disable other extensions.

1. **Inventory existing features.** List plugins, theme code and save actions that affect Add Post. Ask publishers which controls they still need.
2. **Resolve overlaps.** If the existing extension only customizes Add Post, deactivate it on the sandbox after the backup in step 4.1.3. If it also handles membership, shortcodes or SEO, disable only overlapping controls and save actions.
3. **Record how to reverse each change.** After setup, verify the editor using **section 3 of the Testing Guide**. Apply only approved changes to production.

**Do not uninstall the existing extension or delete its data during this review.**

### 3.2 Technical prerequisites

- **Host:** WordPress 6.5+, PHP 8.1+, zlib for vectors and DOM for preview cutoffs.
- **Command line:** Both methods require a Linux shell, `sha256sum` and WP-CLI (`wp`). The dashboard installs the plugin only. Run WP-CLI as the site's maintenance user to import, verify and link data.
- **Database:** Use the WordPress connection. MariaDB is the tested target. Allow table and index creation, upgrades, transactions and named locks. Use InnoDB for plugin tables, WordPress options and, for linking, WordPress posts.
- **Services:** Check REST access, scheduled tasks (cron) and outbound HTTPS to `api.openai.com`. Block sandbox mail, feeds and subscriber notifications before activation.
- **Staff:** Authors manage their own posts and metadata. Editors can also work on other authors' posts. Administrators manage plugin settings. See section 9.2.

#### Check the sandbox articles

A **full sandbox** has every imported article published with its original WordPress ID, title, permalink path and query string. The domain can differ. If any articles are missing, plan to skip section 4.4 on the sandbox only. Never change live permalinks to make a sandbox match.

#### Check for address conflicts

1. Check `browse-topics`, `keyword-search` and `ask-ai`. An existing page at one of these addresses may be reused without adding the required shortcode.
2. Check the older addresses `browse-topics-1`, `browse-topics-2`, `ask-a-question`, `ask-ai-1`, `ask-ai-2` and `ask-ai-3`. The plugin redirects these and may update pages containing older search shortcodes.

**Pass:** The site owner has resolved any conflicts. Record the approved page addresses and whether the sandbox has all original posts.

<!-- page -->

## 4. Installation

**Copy commands from `START-HERE.md`.** Run one block at a time in the same shell. A trailing backslash continues a command on the next line. Stop on errors or unexpected warnings.

### 4.1 Confirm the destination and back up

**New installations only.** Already installed? Stop and plan an upgrade (section 8.4).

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

**Pass:** Updates are paused and the backup is ready to restore. Resume publishing and jobs only in section 6.1 (sandbox) or 7.4 (production).

<!-- page -->

### 4.2 Install and activate the plugin

**Before activation:** Confirm that you completed the Add Post review in section 3.1.

Activation creates the database tables. On the next WordPress request, the plugin publishes any missing search pages. Import search data in section 4.3 and add menu links in section 5.1.

**Choose one method only:** follow step 4.2.1 or 4.2.2, then verify in step 4.2.3.

#### 4.2.1 Method 1: WP-CLI (recommended)

Install and activate the plugin from the extracted package.

```sh
wp --path="$WP_ROOT" plugin install "$PACKAGE/ehrman-blog-discovery.zip" \
  --activate
```

**Pass:** WP-CLI confirms activation. Skip to step 4.2.3. If an error appears, stop and resolve it first.

#### 4.2.2 Method 2: WordPress dashboard

Check the upload limit (at least 4 MB), a larger request limit and write access to uploads and plugins. Return to the shell for section 4.3.

1. In the dashboard, select **Plugins > Add Plugin** (or **Add New Plugin**) **> Upload Plugin**.
2. Select `ehrman-blog-discovery.zip` from the extracted package on your computer.
3. Select **Install Now**, then **Activate Plugin**.

**Pass:** WordPress confirms activation. On error, stop and resolve it before continuing.

#### 4.2.3 Verify the installation

In the WordPress dashboard, open **Blog Search > Guide & System Info**.

| Item | Expected value |
| --- | --- |
| Plugin version | 1.0.0 |
| Schema version | 1.16.0 |
| Database connection | Connected |
| Import state | Not imported |
| Imported posts | 0 |

**Pass:** All five values match. No data has been imported yet. Continue to section 4.3.

**If a value differs:** Stop. Check the site and plugin version before importing data.

<!-- page -->

### 4.3 Import and verify the search data

Import the supplied metadata and vectors. A vector represents an article's title and summary for Ask AI. Import and linking (section 4.4) do not change articles or URLs, create vectors or call OpenAI.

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

**Pass:** `Success: Installed:` or, on an identical rerun, `Already installed; data unchanged`. Both counts must match step 4.3.1.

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

**If a check fails:** Stop. Check the destination, release and read access to `$PACKAGE/release.json`. Repeat step 4.3.1. Do not force a replacement.

<!-- page -->

### 4.4 Link metadata to WordPress articles

Link each search record to its WordPress post so publishers can edit the metadata.

**Sandbox missing articles:** Skip to section 5. Imports stay read-only. Mark linking and editing imported metadata as untested. **Never skip linking in production.**

#### 4.4.1 Preview and verify matches

If you reconnected, repeat step 4.1.2. Preview matches without saving links. `--path` selects the destination. Keep `--source-site` set to the original blog, even on the sandbox.

```sh
wp --path="$WP_ROOT" ehrman-discovery link-posts \
  --source-site=https://ehrmanblog.org --verify-package="$PACKAGE"
```

**Pass:** `Unresolved: 0` and `Success: All imported posts matched. Ready to apply links.`

For step 4.4.2, copy only the 64-character value next to **Preview fingerprint** on the line above the success message.

- **All posts already linked:** Skip to step 4.4.3.
- **Unresolved:** Stop. Check each reported reason: ID, publication status, title, permalink path, query or conflicting link. Resolve the issue and repeat the preview. Add `--show-all` to list every post.

#### 4.4.2 Apply the reviewed matches

**Back up the database again.** Replace `PREVIEW_FINGERPRINT` with the value from step 4.4.1.

```sh
wp --path="$WP_ROOT" ehrman-discovery link-posts \
  --source-site=https://ehrmanblog.org --verify-package="$PACKAGE" \
  --apply --expect=PREVIEW_FINGERPRINT
```

**Pass:** `Success: All imported posts are linked. Verify the links in step 4.4.3.` If matches change, repeat step 4.4.1.

#### 4.4.3 Verify all links

Check that every imported record links to a published article.

```sh
wp --path="$WP_ROOT" ehrman-discovery status \
  --verify-package="$PACKAGE" --require-linked
```

**Pass:** Every row, including **Linked posts**, says `PASS`. The last line reads `Success: All imported posts are linked to their published WordPress articles.`

In **Blog Search > Post Metadata**, select **View** for a known import. Confirm **Approved**, the original URL, the correct WordPress ID and an enabled **Edit Metadata** button. On failure, keep publishing paused and see section 7.5. Otherwise, continue to section 5.

<!-- page -->

## 5. Website integration

### 5.1 Add the three search tools to the site menu

New search pages are **published before you add menu links**. Anyone with the address may reach them. The steps below let readers find these pages in the blog menu.

#### 5.1.1 Verify the search pages

In **Pages > All Pages**, hover over each title below and select **View**. Check that the search tool appears. Ask AI may show a configuration notice until you complete section 5.2.

| Page | Shortcode | Default address |
| --- | --- | --- |
| Browse Topics | `[ehrman_browse_topics]` | `/browse-topics/` |
| Keyword Search | `[ehrman_keyword_search]` | `/keyword-search/` |
| Ask AI | `[ehrman_ask_ai]` | `/ask-ai/` |

The plugin adds each shortcode automatically when it creates the page. **Do not add it twice.** If a page is missing or unrelated, check for address conflicts instead of creating a duplicate.

If you redesign a page, edit the existing page to preserve its ID. Keep one copy of its shortcode in a Shortcode block or compatible page builder field.

#### 5.1.2 Choose the page addresses

Both options give readers the same menu, for example **Search > Browse Topics**. The difference is the address they see in the browser.

**Option 1: Keep the existing addresses (recommended).** Leave the pages at the top level. Browse Topics stays at `/browse-topics/`. You can group the links in the menu without creating a Search page.

**Option 2: Use nested addresses.** Choose this if all three URLs should start with `/blog-search/`. Create a **Search** page with the slug `blog-search` and links to the three tools. Set it as the parent of each existing search page and save. Browse Topics now uses `/blog-search/browse-topics/`. Update links to the old addresses.

With **Plain** permalinks, both options use addresses such as `?page_id=5` instead of the paths above.

#### 5.1.3 Add the menu links

**Complete this step for either option.** In the site's navigation editor, add or select the **Search** menu item. For option 1, use a submenu heading. For option 2, link it to the Search page. Add the three existing pages beneath it and save the menu. Update the mobile menu too if it is separate.

**Pass:** Each link opens the right tool on desktop and mobile. See section 5.4 for styling and section 6 for testing.

<!-- page -->

### 5.2 Configure OpenAI before testing

**Complete this step before handing the sandbox to testers.** Ask AI, post metadata generation and creation of new search vectors use the same OpenAI API key. The key is not included in the package.

Installation, data import, linking, Browse Topics and Keyword Search do not need a key. The package already contains the vectors for the imported articles.

#### 5.2.1 Set the API key on the server

**Sandbox:** Get the site owner's approval for AI charges before enabling the key. Use approved test content only. Metadata generation sends OpenAI the article, including protected text, and any transcript. Descriptions and keywords may reflect that content.

**Production:** Configure the live server separately before resuming scheduled jobs or publishing. Do not run the sandbox tests on the live blog.

1. Obtain the blog's OpenAI project key from the site owner through a secure channel. Keep it out of delivery files, browser code, logs and test reports.
2. In the hosting provider's environment settings, create `OPENAI_API_KEY` and set it to the project key. All other OpenAI settings are optional (section 9.3).
3. Make the variable available to WordPress PHP and any separate scheduled worker. Restart the affected services as needed.

#### 5.2.2 Check the configuration without making an API call

Open **Blog Search > Post Metadata** in WordPress. If **Analysis is not configured** appears, check that the web server's PHP process received the key. Do not regenerate metadata during installation.

If WP-CLI shares the site's environment, run this check without displaying the key:

```sh
wp --path="$WP_ROOT" eval '
echo EhrmanBlogDiscovery\Post_Ingestion_Settings::is_configured()
    ? "Key present" : "Key missing", PHP_EOL;'
```

**Pass:** WordPress shows no configuration warning and, if checked, WP-CLI reports `Key present`. If it reports `Key missing`, check the shell's environment.

These checks confirm that a value is present, not that OpenAI accepts it. During sandbox testing, verify API access with **S3** (Ask AI), **A6-A7** (metadata and vector generation) and **A9** (scheduled publishing) in the Testing Guide.

<!-- page -->

### 5.3 Membership and public previews

Ehrman Blog Discovery assigns WordPress tags and inserts shortcodes. **MemberPress rules control access.**

1. Confirm the **Gold** and **Platinum** tags exist and match the site's membership rules.
2. Verify that the site registers both `standardcta` and `mepr-show`.
3. In **Blog Search > Settings > Public Preview Cutoff**, select the supported **Shortcode format** and enter the published MemberPress **partial rule ID**, not a membership ID. Verify the default (674) before using it.

```text
Current: [standardcta][mepr-show rules="674"]
Legacy:  [standardcta][mepr-show if="rule: 674"]
Closing: [/mepr-show]
```

**If a tag update fails, the post may already be live.** Check reader access immediately. Take the post offline if protected content is exposed.

**Pass:** Both tags and shortcode handlers are available. Reopen **Public Preview Cutoff** and confirm the saved format and rule ID match the site's active rule.

**Configuration does not prove access is restricted.** After the sandbox is ready (section 6.1), run **section 5 of the Testing Guide** as a visitor and as Gold and Platinum members. On production, check existing articles only.

<!-- page -->

### 5.4 Customizing search page appearance

Match all three tools to the blog theme on the sandbox. Apply the approved styles on production.

#### Match the site layout

Use the theme or page builder for layout. Keep one shortcode per page across desktop and mobile.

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

**Pass:** On desktop, tablet and phone, all three pages have readable contrast, visible keyboard focus, wrapping titles and unclipped suggestions. See section 2 of the Testing Guide.

<!-- page -->

## 6. Testing and acceptance

**Sandbox only.** After installation and integration, give testers the **Ehrman Blog Testing Guide** (`docs/Ehrman-Blog-Testing-Guide.pdf`). It contains all 35 manual checks and a sign-off sheet. Share the PDF, not the full package.

### 6.1 Hand off the sandbox

#### Prepare the site before enabling test edits

1. **Developer:** Save the results of step 4.3.3 and, on a full sandbox, step 4.4.3. Confirm the backup and verify that outbound mail, feeds and subscriber notifications are blocked.
2. **Administrator:** Check test accounts, Gold and Platinum membership rules and the public preview settings. In **Blog Search > Settings**, confirm **Metadata Generation** is **Automatic**.
3. **Developer:** Confirm section 5.2 passed if AI testing is approved. Review pending jobs, including scheduled posts copied from production. Hold any that could trigger unintended publication, notifications or AI charges.
4. **Administrator:** Restart the sandbox scheduler. Enable test edits and publishing only for the approved tests. Keep production unchanged.

**Pass:** The sandbox scheduler is running, testers have the agreed access and notifications cannot reach subscribers.

#### Give the testers their instructions

Provide the sandbox address, release identifier, approved test scope and Testing Guide. Never share the API key. On a sandbox without the original articles, mark linking and editing imported metadata **NT** (not tested).

**If AI testing is not approved or the key is unavailable:** Defer publishing tests. Run only checks that do not call OpenAI, such as Browse Topics and Keyword Search. Mark skipped checks **NT**.

### 6.2 Review the results

If a reader can access content without authorization, stop testing and take the affected post offline immediately. Correct failures and repeat the affected tests.

The site owner must review the results and explicitly approve any untested items. Keep the signed record with the release. **Test acceptance is not authorization to deploy.** Follow section 7 before making live changes.

<!-- page -->

## 7. Production deployment

**Do not install the original handoff package on the live blog.** It contains search metadata only for posts published through the handoff cutoff. Every post published since then also needs metadata.

At cutover, the release owner will provide a **new, complete production installation package**. It includes updated metadata for all posts published through the final cutoff and search vectors for eligible posts. Use this package instead of the original, not as an update to it.

### 7.1 Freeze publishing and verify the final package

1. **Agree on the final cutoff.** Record the date, time and time zone with the publisher. Pause editing, publishing, imports and scheduled jobs before the release owner collects the remaining published posts.
2. **List unpublished scheduled posts.** In **Posts > All Posts**, filter by **Scheduled**. Record each post's title, WordPress ID and publication time. Assign a publisher to check these posts after they go live (section 7.4). Leave them in WordPress. They are not in the final archive.
3. **Confirm coverage.** In the new package, check `posts` and `newest` in `release.json`. For each article published after handoff and through the final cutoff, confirm its WordPress ID appears as `wpId` in `ehrman-data/ehrman_post_search_index.json`. A date alone cannot confirm every article is included.
4. **Verify the release on a clean sandbox.** Repeat the installation checks and affected cases in the Testing Guide. Obtain approval for any checks not performed, including linking. Never mix files from different packages or copy the sandbox database to production.

**If a published post is missing or another goes live during the freeze:** Stop. Request a refreshed package and repeat the coverage and sandbox checks.

**Stop unless** `searchReference` in `release.json` is `approved` and the site owner authorizes launch. Passing installation checks do not grant approval. For a candidate, request an approved package from the release owner.

### 7.2 Install and integrate

On the live server, extract the final package (section 2) and verify production prerequisites (section 3). In a new shell, complete **sections 4.1 through 4.4**. Use production paths and backups. Linking requires the same source URL but a new production fingerprint.

Follow section 5 with approved production settings. Do not publish test posts, edit live metadata as a test or copy sandbox settings.

<!-- page -->

### 7.3 Before resuming publishing

- **Data:** Confirm versions in **Guide & System Info**. Review the link results and sample article from step 4.4.3.
- **Site:** Open all three pages from the menus. Check links, reader access and editor controls. Get approval before a paid AI check.
- **Scheduling:** Check the server key, metadata mode and cron configuration. Agree with the publisher when overdue posts should go live before restarting jobs.

### 7.4 Resume publishing and check scheduled posts

After sign-off, resume jobs and publishing. Record the time and approver. Confirm that scheduled tasks run and check the first newly published article in **Blog Search > Post Metadata**.

**Posts scheduled before cutover need a separate check.** WordPress can publish them on schedule, but Automatic metadata generation may not start because the plugin did not record who scheduled them. Do not recreate or republish these articles.

For each post on the list from section 7.1, the assigned publisher should do the following **after it goes live**:

1. Find the article in **Blog Search > Post Metadata**. If generation is in progress, let it finish.
2. If metadata is missing, select **Create Metadata**, review the proposal and select **Approve and Add to Search**. If a proposal is already waiting, review and approve it without generating it again.
3. Confirm that metadata and, for eligible posts, the search vector are complete. Record the result against the WordPress ID. For missing text or errors, follow section 3 of the Publisher Guide.

**Complete when:** Every post on the list has been checked after publication. Keep future posts on the list until they go live.

### 7.5 Stop and recover

On failure, pause editing and scheduled updates. Reconcile newer changes before restoring a backup. A failed import rolls back data writes, not schema changes.

- **Incorrect links:** Restore the pre-link backup from step 4.4.2. There is no bulk unlink command.
- **Full rollback:** Restore the matching database, site files, configuration and editor settings. Uninstalling the plugin alone preserves search data.

<!-- page -->

## 8. Maintenance

### 8.1 Check the running site

In **Blog Search > Guide & System Info**, check the versions, database connection and imported post count. For vector coverage, set `WP_ROOT` as in step 4.1.2 and run:

```sh
wp --path="$WP_ROOT" ehrman-discovery status
```

**Pass:** The command reports `Import state: complete`, `Database connected: yes` and a current vector for every eligible article. An eligible article has a source ID, a summary and no Ignore topic.

For example, if 120 articles qualify, the last line should read:

```text
Content embeddings: 120 current of 120 eligible (0 missing, 0 stale, 0 obsolete).
```

Your counts will differ. Investigate any nonzero values for:

- **Missing:** An eligible post has no vector.
- **Stale:** A vector fails validation or no longer matches its title, summary, model or dimensions.
- **Obsolete:** A stored vector no longer belongs to an eligible post.

**During installation only:** `--verify-package` checks the original package counts. After launch, publishing and editorial changes can alter those counts. Use plain `status` instead.

### 8.2 Maintain the index

After import, maintain the index in WordPress. Do not reload an archive over editorial changes. Include plugin tables and WordPress options in site backups.

Moving a post to Trash retains its linked metadata. Permanently deleting the post triggers cleanup.

<!-- page -->

### 8.3 Troubleshooting

| Symptom | First action |
| --- | --- |
| Imported metadata is read-only | Open the record in **Blog Search > Post Metadata**. Check the WordPress ID (step 4.4.3) and the user's permissions (section 9.2). |
| Metadata stays queued | Check cron, publisher permissions and the job status. Recover from Post Metadata rather than republishing. |
| Manual generation fails | Check saved text, API access and PHP or proxy timeouts. Read the displayed error before retrying. |
| Approved but the vector failed | Use **Retry Vector** in the editor or **Retry semantic vector** in Post Metadata. |
| Wrong search page | Check the page slug, shortcode and template before creating a duplicate. |
| Membership warning | Check the tag, active rule and opening and closing codes. Verify the signed-out view immediately. |

### 8.4 Plan an upgrade

Use this procedure when Ehrman Blog Discovery is already installed. Do not repeat the initial import or linking steps. The live database may contain editorial changes that are not in the original package.

1. **Identify the starting point.** Record the plugin and schema versions from **Blog Search > Guide & System Info**. Save the status output from section 8.1 and note any existing vector issues.
2. **Confirm the upgrade path.** Obtain the release owner's instructions for the installed and target versions. Check for required schema, configuration or vector changes. If no upgrade path is confirmed, stop.
3. **Rehearse on a private copy.** Back up the site files and database. Apply the update as directed. Check versions, search results, a linked article and recent editorial changes. Run the affected cases in the Testing Guide.
4. **Deploy after approval.** Pause edits and jobs, take a fresh backup and repeat the rehearsed update on production. Verify the site before resuming publishing. If verification fails, keep updates paused and follow section 7.5.

**Pass:** The plugin and schema versions match the target release. Existing links, editorial changes and settings are intact. Any changes to vector counts are explained by the upgrade instructions.

<!-- page -->

## 9. Technical reference

### 9.1 Source files and support

For styling, see **section 5.4, Customizing search page appearance**. For code changes, use `plugin-source.zip` and the **Technical Design Guide**: data model (3), maintenance (6) and file inventory (7).

### 9.2 WordPress permissions

The plugin checks capabilities on each post, not role names. See section 3.2 for standard roles.

| Function | Required capabilities |
| --- | --- |
| Customized Add Post and post metadata | `publish_posts` and `edit_post` for the post |
| Work on another author's post | Also requires `edit_others_posts` |
| Set Audience | Add Post access and permission to assign WordPress tags |
| View or change Proofreading Status | `edit_post` for the post |
| View unlinked imports (read-only) | `manage_options` and `publish_posts` |
| Manage Topics, AI Analytics, Settings and Guide & System Info | `manage_options` |

Access follows the current post author. Do not grant `manage_options` just to let staff publish.

### 9.3 OpenAI settings

**Alternative API key setup:** If your host cannot provide the environment variable described in section 5.2, define `OPENAI_API_KEY` as a PHP constant in `wp-config.php` using a server-side secret. Use only one method. The constant overrides the environment variable, even when the constant is blank.

**Built-in defaults:** Installation does not create the four environment variables below. Leave them unset to use the defaults. Changing the embedding model or dimensions requires a compatible vector index.

| Purpose | Optional setting | Default |
| --- | --- | --- |
| Ask AI review | `EHRMAN_DISCOVERY_AI_MODEL` | `gpt-5.4-mini` |
| Post metadata | `EHRMAN_INGESTION_OPENAI_MODEL` | `gpt-6.2-sol` |
| Embeddings | `EHRMAN_DISCOVERY_EMBEDDING_MODEL` | `text-embedding-3-small` |
| Dimensions | `EHRMAN_DISCOVERY_EMBEDDING_DIMENSIONS` | `512` |
