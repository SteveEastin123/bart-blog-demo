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
6. [Testing and acceptance](#6-testing-and-acceptance) | Search checks and manual Add Post tests
7. [Production deployment](#7-production-deployment) | Final data, release checks and rollback
8. [Maintenance](#8-maintenance) | Changes after launch and troubleshooting
9. [Technical reference](#9-technical-reference) | Code, search data, vectors and reporting

### Where to start

- **Sandbox with the full archive:** Follow sections 2-6. Link the records in Step 4 and test editing them.
- **Sandbox missing original posts:** Follow sections 2-6, but skip Step 4. Install all search data. Imported metadata stays read-only. Record linking and editing imported metadata as untested.
- **Production:** Start with section 7. All four installation steps are required. Run the manual tests in section 6 only on the sandbox.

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
| `docs/user-guide/` | Ehrman Blog Publisher Guide in HTML and PDF. |

Keep the package intact through installation and verification. The installer checks the files against `release.json`. Normal searches use the WordPress database.

## 3. Prerequisites

- **Host:** WordPress 6.5+ and PHP 8.1+ are the declared minimums. Verify your versions on the sandbox. PHP needs zlib for vectors and DOM for public previews. Run WP-CLI as the site's maintenance user.
- **Database:** Use the WordPress connection. MariaDB is the tested target. Allow table and index creation, upgrades, transactions and named locks. Use InnoDB for plugin tables, WordPress options and, for linking, WordPress posts.
- **Services:** Check REST access, WordPress scheduled tasks (cron) and outbound HTTPS to `api.openai.com`.
- **WordPress permissions:** Standard roles are sufficient. Authors can use Add Post and manage metadata for their own posts. Editors can also work on other authors' posts. Administrators have access to all features, including Manage Topics, AI Analytics, Settings and Guide & System Info.
- **Existing Add Post customizations:** Before activation, review section 5.4. Identify plugins, themes and custom code that change the editor or save posts. Decide what to keep or replace. Test changes on the sandbox first. Do not uninstall existing extensions.
- **Page addresses:** Before activation, check for existing pages at `/browse-topics/`, `/keyword-search/` and `/ask-ai/`. An unrelated page can prevent setup. Resolve conflicts with the site owner first; do not overwrite content.

<!-- page -->

## 4. Installation

### Step 1. Confirm the destination and back up

Open a shell in the extracted package directory on the target server. Verify the files before changing WordPress.

```sh
sha256sum -c SHA256SUMS.txt
```

**Check the release.** Every file must report `OK`. Otherwise, obtain a new package. In `release.json`, confirm the version (`plugin`) and dates (`oldest`, `newest`). Check `searchReference` for the release owner's review status. A candidate is for sandbox use only.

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

<!-- page -->

### Step 2. Install and activate the plugin

Activating the plugin automatically creates the required database tables and three search pages: **Browse Topics**, **Keyword Search** and **Ask AI**. Search data is imported separately in Step 3.

Choose one of the two methods below, then verify the installation.

#### WP-CLI (recommended)

```sh
wp --path="$WP_ROOT" plugin install "$PACKAGE/ehrman-blog-discovery.zip" \
  --activate
```

#### WordPress dashboard (alternative)

Allow at least 4 MB per upload for this release and a larger request limit, or use WP-CLI.

1. In the dashboard, select **Plugins > Add Plugin** (or **Add New Plugin**) **> Upload Plugin**.
2. Select `ehrman-blog-discovery.zip` from the extracted package on your computer.
3. Select **Install Now**, then **Activate Plugin**.

#### Verify the installation

In the WordPress dashboard, select **Blog Search > Guide & System Info**. Confirm the following values:

| Item | Expected value |
| --- | --- |
| Plugin version | 1.0.0 |
| Schema version | 1.16.0 |
| Database connection | Connected |
| Import state | Not imported |
| Imported posts | 0 |

The imported post count is zero because search metadata has not yet been installed. Existing WordPress articles are unaffected.

**If all values match, proceed to Step 3.**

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

#### 4.1 Preview and verify matches

Repeat **Identify the site** in Step 1 from the package folder. Stop if the URL, host, database or prefix differs. Keep publishing, edits and imports paused. Back up the database again before linking.

```sh
wp --path="$WP_ROOT" ehrman-discovery link-posts \
  --source-site=https://ehrmanblog.org --verify-package="$PACKAGE"
```

The preview checks each post's ID, normalized title, permalink path and query without saving links. `--path` selects the site. Keep `--source-site` set to the original blog, even on a sandbox.

**Pass:** The summary shows `Unresolved: 0` and the last line reads `Success: All imported posts matched. Ready to apply links.`

Just above that line, find `Preview fingerprint:`. Copy only the 64 characters after the colon for Step 4.2.

- **All imported posts are already linked. No action needed.** Skip to Step 4.3.
- **Unresolved posts or an error:** Stop. Investigate the IDs and repeat Step 4.1. Use `--show-all` for details.

#### 4.2 Apply the reviewed matches

Replace `PREVIEW_FINGERPRINT` with the value you copied in Step 4.1 on this site. The command applies only the matches you reviewed. If they change, repeat Step 4.1 for a new fingerprint.

```sh
wp --path="$WP_ROOT" ehrman-discovery link-posts \
  --source-site=https://ehrmanblog.org --verify-package="$PACKAGE" \
  --apply --expect=PREVIEW_FINGERPRINT
```

**Pass:** `Success: All imported posts are linked. Verify the links in Step 4.3.`

#### 4.3 Verify all links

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

Ask AI, metadata generation and vector creation all use the same OpenAI API key. This is the only AI setting you need to configure. See section 9.4 for built-in defaults and optional overrides.

**Sandbox:** Set the key when preparing for manual testing (section 6.1), after approval for charges. **Production:** Set it before resuming publishing. Installation and linking need no key.

1. In the hosting provider's settings, create an environment variable named `OPENAI_API_KEY`. Set its value to the blog's OpenAI project key. Keep the key out of delivery files, browser code, logs and test reports.
2. Make sure WordPress (PHP) and any separate service that runs scheduled WordPress tasks can read this variable. Restart those services if the host requires it.
3. If WP-CLI uses the same environment, run this command to check for the key without displaying it:

```sh
wp --path="$WP_ROOT" eval '
echo EhrmanBlogDiscovery\Post_Ingestion_Settings::is_configured()
    ? "Key present" : "Key missing", PHP_EOL;'
```

`Key present` confirms only that WP-CLI can read a value. It does not verify API access. If missing, check which service received the secret. Test web and scheduled requests on the sandbox with Ask AI (S3) and scheduled publication (A9).

### 5.3 Publishing defaults

In **Blog Search > Settings**, confirm **Metadata Generation** (default **Automatic**). Publishers can override it before first publication. Choose **Manual** if AI or scheduling is not ready. Manual generation still needs a key.

<!-- page -->

### 5.4 Add Post transition

The new form uses WordPress's classic editor. The separate Classic Editor plugin is not required. Our plugin does not deactivate other extensions.

1. **Identify the existing controls.** Use the inventory from Step 1. Check the theme, custom code and plugins for editor replacements, save actions, tags, shortcodes and access rules.
2. **Check for overlap on the sandbox.** Start with the existing setup. Use the publishers' accounts to open **Posts > Add Post**. Check for duplicate fields, conflicting editors and actions that run twice on save.
3. **Decide what to disable.** If an old extension only replaces Add Post, deactivate it on the sandbox and retest. If it also supplies other features, disable only overlapping controls and save actions. If they cannot be separated, resolve that dependency before launch. Do not uninstall it or remove stored data.
4. **Verify on the sandbox.** Keep membership rules, shortcodes, SEO and theme features in place. Complete the manual checks in section 6. Record what changed and how to reverse it. On production, apply only the approved changes.

New posts use the form for users with the permissions in section 3. Posts saved with it reopen in the same form. Older posts that never used it and posts with block content keep their existing editor. Use **Blog Search > Post Metadata** if an article has no metadata panel.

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

On desktop, tablet and phone, check all three pages for readable contrast, visible keyboard focus and long titles that wrap. Make sure suggestions are not clipped. Test the finished pages in section 6.2.

<!-- page -->

## 6. Testing and acceptance

### 6.1 Prepare the sandbox

**Do not run these tests on the live blog.** Use a private, backed-up copy with the site's theme, editor extensions and membership rules. Disable outgoing mail, feeds and notifications to subscribers.

1. Confirm the installation checks passed in Step 3 and, on a full sandbox, Step 4. Keep the installation results. Editorial changes can legitimately change post and vector counts.
2. Ask an administrator to confirm the site defaults, audience tags and MemberPress rule (sections 5.3-5.5). Prepare accounts for two Authors, an Editor, a Gold member and a Platinum member. Use separate reader sessions and a signed-out window.
3. Get approval for AI charges before enabling the sandbox key (section 5.2). Check pending jobs, then restart the sandbox scheduler and allow test edits. Use only test articles and media.

**Record the results.** Note the sandbox, release, tester and date. Mark each test P (pass), F (fail) or NT (not tested). For failures, record the test ID, post ID if applicable, steps and actual result. Explain skipped tests. Keep reports private and omit credentials.

### 6.2 Search pages and staff access

Use the site navigation on desktop and phone. Test the actual page addresses, whether they are at the site root or under a parent page. On a sandbox without the original articles, mark S5 as NT.

| Test | What to do | Expected result |
| --- | --- | --- |
| S1. Browse Topics | Open **Browse Topics**. Select a subject area, category and topic with posts. Open an imported result. | The choices show related posts. An imported link opens the original blog URL, even after linking. |
| S2. Keyword Search | Type part of a known keyword. Select a suggestion with the keyboard, add another term and search. Try a single popular term for pagination. | Suggestions respond. The results reflect the terms. Moving to the next page preserves the search path and filters. |
| S3. Ask AI | With approval for charges, submit a question about a known article. Have a publisher review the results. | The form submits on the correct page and returns relevant articles without an API error. |
| S4. Staff access | Use a post by each Author. Check **Post Metadata** as each Author and as the Editor. Check the Blog Search menus. | Each Author can review only their own metadata. The Editor can review both. Neither role sees administrator screens. |
| S5. Imported post | On a full sandbox, find a linked post in **Post Metadata**. Open **View**, then **Edit Metadata**. Select **Cancel Changes**. | The record matches the WordPress article. Canceling leaves the approved metadata intact. |

**Results (P / F / NT):** S1 ___ S2 ___ S3 ___ S4 ___ S5 ___

**Next:** Run the Add Post tests in sections 6.3-6.5. If a reader sees restricted content without authorization, take the test post offline immediately. Correct the configuration and repeat affected checks. Resolve failures and obtain site-owner approval for results and exceptions before launch.

<!-- page -->

### 6.3 Add Post: editing and publishing

**Sandbox only.** Use **Posts > Add Post** and the accounts from section 6.1. Prefix titles with a test ID. Use articles about the blog's subject matter so they qualify for search. Use a new post for each publishing test unless instructed to reopen one.

| Test | What to do | Expected result |
| --- | --- | --- |
| A1. New post | Ask an administrator to record the defaults in **Blog Search > Settings**. Sign in as an Author and open Add Post. | One editor and one set of publishing controls. Audience is **All Users** and Proofreading Status is **In Progress**. Metadata matches the site default. |
| A2. Draft | Enter a title, formatted paragraphs and a link. Select **Save Draft**, preview, close and reopen from **Posts > All Posts**. | Title, author, formatting and link persist. The draft is not public. No metadata is generated. |
| A3. Images | Insert an image with **Add Media**. Set a different **Featured Image**. Save, reopen, replace the featured image, then remove it. | The two images are independent. Changes survive saving. A featured image is optional. |
| A4. Settings | Open **Additional Settings**. Change a discussion setting on the draft. Save and reopen. Check any required theme and SEO panels. | The setting persists for this post. Required panels are available. Saving once does not duplicate changes. |
| A5. Proofreading | Close the draft as Author. As Editor, correct it, choose **Complete** and save. Check **All Posts**, then reopen the draft. | The correction and status persist. The original author is unchanged. The draft remains unpublished. Readers never see the status. |
| A6. Manual | On the draft select **Manual** and publish. Select **Create Metadata**. Review the description, summary, topics and keywords. | The post publishes. Generation waits for the request and opens a proposal. Nothing is approved and no vector is created yet. |
| A7. Approval | Remove a suggestion and add an existing topic or keyword. Select **Approve and Add to Search**. Check **Blog Search > Post Metadata** and Keyword Search. | The approved terms persist. Status and Vector reach **Complete**. A retained search term finds the article. |
| A8. Automatic | Publish a new text article with **Automatic**. Check the Posts list and Post Metadata. Open another new post. | No manual approval is needed. Metadata and vector complete once. The per-post choice did not change the site default. |
| A9. Scheduling | Schedule one Automatic and one Manual text post a few minutes ahead. Check before and after the scheduled time with cron running. | Neither is public early. Both publish when due. Only Automatic generates metadata on publication. Manual waits for **Create Metadata**. |
| A10. Revision | Change a published article and save. Regenerate metadata, review the new proposal, then select **Approve Changes**. | The previous metadata remains active until approval. The approved revision replaces it without a duplicate search result. |

**Results (P / F / NT):** A1 ___ A2 ___ A3 ___ A4 ___ A5 ___ A6 ___ A7 ___ A8 ___ A9 ___ A10 ___

<!-- page -->

### 6.4 Add Post: video and transcripts

**Sandbox only.** Use a short test video and a supported video URL. Prepare a written summary and a transcript with a distinctive test phrase. Use **Add Media** in the Post editor. Put private text only in **Audio/Video Transcript**. The plugin does not obtain transcripts automatically.

| Test | What to do | Expected result |
| --- | --- | --- |
| V1. Upload and reuse | Upload the video using **Upload files**. Insert it, save a draft and preview it. Insert the same clip into a second draft from **Media Library**. | Both previews play the correct clip. The second draft reuses the existing upload. Saving and reopening preserves the video. |
| V2. Video URL | Write a paragraph, then use **Insert from URL** with an approved video provider. Save, preview and reopen the draft. | Text and video remain in the intended order. The player works on desktop and phone. Test a restricted provider link with an authorized viewer if used. |
| V3. No transcript, with text | Write a summary of the recording in the post. Leave the transcript empty. Publish with **Automatic**. | Readers see the summary and video. Metadata reflects the written summary. The metadata and vector complete without a transcript. |
| V4. Video only, Automatic | In a fresh post, insert only the video. Leave the transcript blank. Try to publish and then to schedule with **Automatic**. | Neither action succeeds. The editor requests text or a transcript. The video remains available for correction. No generation starts. |
| V5. Transcript only | On the V4 post, add a private transcript. Save the draft, reopen it and publish with **Automatic**. Inspect Post Metadata and the published post. | The transcript persists and informs metadata. The vector completes. The video plays. The transcript is not printed in the article. |
| V6. Video only, Manual | Insert only a video on a new post. Choose **Manual** and publish. Find the title in **Blog Search > Post Metadata**. | The video publishes. The record shows **Needs text**. No metadata or vector is generated from the video alone. |
| V7. Recover missing text | On V6 select **Add text**. Paste a transcript, save and select **Create Metadata**. Review and approve the proposal. | **Needs text** clears. The proposal waits for approval. The vector then completes. The same article remains published. |
| V8. Both sources | Publish a video with a public introduction and a private transcript. Use **Manual** to generate a proposal. Compare the proposal with both sources. | The proposal is consistent with the written material. Readers see the introduction and video, not the private transcript field. |

**Privacy check:** View V5, V7 and V8 as a signed-out visitor and an authorized reader. Check the article body for the distinctive transcript phrase. Check playback with the actual player used by the site.

**Results (P / F / NT):** V1 ___ V2 ___ V3 ___ V4 ___ V5 ___ V6 ___ V7 ___ V8 ___

<!-- page -->

### 6.5 Add Post: audience and public preview

**Sandbox only.** Confirm the membership rules, shortcode format and rule ID in section 5.5. Use separate visitor, Gold and Platinum sessions, not the administrator's preview. Use **Manual** metadata. Check saved tags in **Posts > All Posts**. Use fresh posts unless a test refers to an earlier one.

| Test | What to do | Expected result |
| --- | --- | --- |
| C1. Public post | Leave **All Users** selected. Change the word count but do not select **Insert Cutoff**. Publish and open the post in each session. | No Gold or Platinum tag or cutoff codes are added. All three readers see the full post. |
| C2. Gold | Publish with **Gold** and no cutoff. Check the saved tags and open the article in all three sessions. | Gold is the only membership tag. Gold and Platinum members can read the full post. Visitors cannot. |
| C3. Platinum | Publish with **Platinum** and no cutoff. Check the saved tags and repeat the reader checks. | Platinum is the only membership tag. Only the Platinum member can read the full post. |
| C4. Change audience | Start with a sandbox draft that has an unrelated tag. Save and reopen after each change: Gold, Platinum, All Users. | Each choice replaces the previous membership tag. All Users clears both. The unrelated tag remains throughout. |
| C5. Paragraph cutoff | Use All Users and three paragraphs of 60 words each. Set 100 words, check **Finish the paragraph** and select **Insert Cutoff**. Save and reopen. | The configured opening codes follow word 120. One closing code follows the last paragraph. No text is lost. No membership tag is added. |
| C6. Exact cutoff | On C5 clear **Finish the paragraph**. Select **Update Cutoff**. Save, reopen and inspect the codes. | The opening moves after word 100. The format and rule ID match C5. Only one opening pair and one closing code remain. |
| C7. Remove and reinsert | On C6 select **Remove Cutoff**. Save and reopen. Insert a new cutoff at 80 words with the paragraph option off. | Removal restores the article without codes. Reinsertion places a single cutoff after word 80. Formatting and links remain intact. |
| C8. Reader view | Publish C7. Check the live sandbox article in each session. Compare the boundary and last sentence with the editor. | Visitors see the first 80 words and the membership prompt. Readers authorized by the partial rule see the entire post. No raw codes appear. |
| C9. Combined rules | Schedule a Platinum post with a cutoff and a video below it. Reopen before publication and check all sessions after it goes live. | Both the tag and codes persist. Visitors and Gold members cannot read the protected section or see its player. Platinum members can. |
| C10. Invalid cutoff | On a draft try a count larger than the article. Then try inserting a cutoff into text with existing manually entered protection codes. | The editor reports the problem without truncating the draft or inserting duplicate protection codes. |

**Results (P / F / NT):** C1 ___ C2 ___ C3 ___ C4 ___ C5 ___ C6 ___ C7 ___ C8 ___ C9 ___ C10 ___

**Finish:** Record failures and get sign-off as described in sections 6.1-6.2. Cancel pending test posts and remove test content from the sandbox. Restore any settings changed for testing.

<!-- page -->

## 7. Production deployment

### 7.1 Before installation

1. Agree on a cutoff. Identify posts due during the freeze. Pause editing, publishing, imports and scheduled jobs before preparing the final archive.
2. Get one complete package covering all posts published through the cutoff. Never mix releases or copy the sandbox database to production.
3. If code or data changed, install the final package on a clean sandbox. Repeat the installation checks and affected manual tests in section 6. Obtain approval for any checks not performed, including linking.

**Stop unless** `searchReference` in `release.json` is `approved` and the site owner authorizes launch. Passing installation checks do not grant approval. For a candidate, request an approved package from the release owner.

### 7.2 Install and integrate

On the live server, extract the final package (section 2) and verify production prerequisites (section 3). In a new shell, complete **all four steps in section 4**. Use production paths and backups. Linking requires the same source URL but a new production fingerprint.

Follow section 5 with approved production settings. Do not publish test posts, edit live metadata as a test or copy sandbox settings.

### 7.3 Before resuming publishing

- **Data:** Check versions in **Guide & System Info**, Step 4.3 results and one article's metadata.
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

Use **Blog Search > Guide & System Info** or run this command with `WP_ROOT` from Step 1:

```sh
wp --path="$WP_ROOT" ehrman-discovery status
```

Expect `Import state: complete`, `Database connected: yes` and current vectors for all eligible posts (a source ID, a summary and no Ignore topic). Investigate nonzero counts below:

- **Missing:** An eligible post has no vector.
- **Stale:** A vector fails validation or no longer matches its title, summary, model or dimensions.
- **Obsolete:** A stored vector no longer belongs to an eligible post.

Use `--verify-package` only at installation. Editorial changes can alter the original counts.

**Upgrades:** Check the installed version. Test upgrades in a sandbox. Do not force a reinstall.

### 8.2 Maintain the index

Use WordPress after import. Do not overwrite editorial changes with another archive.

- **New posts:** Changing the publishing default does not process existing posts.
- **Revisions:** Article edits do not regenerate metadata. Use **Edit Metadata** or **Regenerate Metadata**. The existing version remains active until the revision is approved.
- **Removal:** Trash retains linked metadata. Permanent deletion triggers cleanup. Back up plugin tables and WordPress options with the site.

### 8.3 Troubleshooting

| Symptom | First action |
| --- | --- |
| Imported metadata is read-only | Open the record in **Blog Search > Post Metadata**. Check the WordPress ID (Step 4.3) and the user's permissions (section 9.2). |
| Metadata stays queued | Check cron, publisher permissions and the job status. Recover from Post Metadata rather than republishing. |
| Manual generation fails | Check saved text, API access and PHP or proxy timeouts. Read the displayed error before retrying. |
| Approved but the vector failed | Use **Retry Vector** in the editor or **Retry semantic vector** in Post Metadata. |
| Wrong search page | Check the page slug, shortcode and template before creating a duplicate. |
| Membership warning | Check the tag, active rule and opening and closing codes. Verify the signed-out view immediately. |

<!-- page -->

## 9. Technical reference

### 9.1 Code and data layout

In `plugin-source.zip`: `ehrman-blog-discovery/ehrman-blog-discovery.php`. No build needed.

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

`composer check` runs `composer lint` (WordPress Coding Standards) and `composer analyse` (WordPress PHPStan, max level). Both must pass. After `composer lint:fix`, review edits and rerun checks.

**Plugin assets.** For site styling, see section 5.6. To change the plugin itself, edit `assets/src/`, not the generated `assets/js/discovery.js` or `assets/css/discovery.css`. Request the repository build tools for `sourceCommit` in `release.json` before rebuilding. Preserve form IDs, script hooks and REST fields.

### 9.2 Publishing, review and permissions

**Automatic** queues metadata generation, approval and vector creation on first publication. Failure leaves posts published. Retry in **Blog Search > Post Metadata**. **Manual** runs while you wait. Both use post text and any private transcript. Neither transcribes media. Automatic needs text for new posts. Manual allows media-only posts marked **Needs text**.

Editors can add existing topics and keywords, remove suggestions and approve new keywords. Title or summary changes may require a new vector. Regenerate if the source, vocabulary or revision changes before approval.

**If the site uses custom roles:** Add Post and metadata generation require `publish_posts` and `edit_post` for the article. Access follows the current author, not who generated metadata. Editing others' posts also requires `edit_others_posts`. Audience requires permission to assign tags.

**Proofreading Status** in the Posts list requires only `edit_post`. It signals readiness to record without blocking publication. Readers cannot see it. Gold and Platinum access is separate from staff roles.

Other Blog Search screens require `manage_options`. Viewing unlinked imports also requires `publish_posts`. Do not grant `manage_options` just to let staff publish.

<!-- page -->

### 9.3 Topics and relationships

**Manage Topics** maintains the hierarchy in the database. Subject areas and categories can share links, as can categories and topics. A subject area can start empty. A category needs a topic but need not have a subject area. Editable topics require a category. A topic can have no articles.

Unlinked categories are not part of a subject-area browse path. Names are read-only after creation. Topic description changes affect future generation and can invalidate pending proposals. They do not retag existing articles.

**Allow Deletion** defaults to disabled. When enabled, deleting a subject area removes its links, not its categories. Deleting a category cannot orphan a topic. An assigned or internal topic cannot be deleted. PDF and CSV exports describe the hierarchy; they are not import files or database backups.

### 9.4 OpenAI settings, search data and vectors

**Alternative API key setup:** If your host cannot provide the environment variable described in section 5.2, define `OPENAI_API_KEY` as a PHP constant in `wp-config.php` using a server-side secret. Use only one method. The constant overrides the environment variable, even when the constant is blank.

**Built-in defaults:** Installation does not create the four environment variables below. Leave them unset to use the defaults. Changing the embedding model or dimensions requires a compatible vector index.

| Purpose | Optional setting | Default |
| --- | --- | --- |
| Ask AI review | `EHRMAN_DISCOVERY_AI_MODEL` | `gpt-5.4-mini` |
| Post metadata | `EHRMAN_INGESTION_OPENAI_MODEL` | `gpt-6.2-sol` |
| Embeddings | `EHRMAN_DISCOVERY_EMBEDDING_MODEL` | `text-embedding-3-small` |
| Dimensions | `EHRMAN_DISCOVERY_EMBEDDING_DIMENSIONS` | `512` |

**Search data:** `ehrman-data/` holds `ehrman_post_search_index.json`, `ehrman_post_topics.json`, `ehrman_post_categories.json`, `ehrman_post_subject_areas.json` and `ehrman_post_embeddings.jsonl.gz`. The vector package contains a header and one record per eligible post. Each record identifies its source post and title-and-summary input. Import checks compatibility, content hashes, duplicates, vector values and coverage before writing.

### 9.5 Cost reporting

**AI Analytics** separates Ask AI query embeddings and candidate review from Post Metadata generation and post vectors. **Overview** combines the two. Vector retries stay with the same generation run. Regenerating starts another run. Importing supplied vectors does not incur AI charges.

Date ranges use New York time. Totals reflect retained events, not the provider invoice. Unknown costs are not zero. Deleting a post does not delete its recorded AI costs. Keep question exports and usage reports private.
