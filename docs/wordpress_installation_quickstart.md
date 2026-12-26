# Ehrman Blog Discovery | Installation walkthrough

Install on a private WordPress sandbox first. Always install the full search
data in Steps 1-3. You can test search without a copy of Bart's original
posts. Step 4 explains when to link the metadata to WordPress articles.
Step 5 adds search to the site. Step 6 checks the finished installation.

After testing and approval, repeat Steps 1-6 on the live site with the approved
release. **Do not copy the sandbox database to production.** Each installation
must have its own database. The `--path` option selects the WordPress installation.
The plugin uses that site's connection, so it needs no separate database credentials.

## 1. Confirm the destination and back up

Use a terminal on the intended server, signed in as the site's usual WP-CLI
user. Extract the outer ZIP outside the public web directory, or transfer the
extracted folder there. Open that folder in the terminal. Run each command
separately and stop on any error or unexpected result.

Verify the files on Linux:

```sh
sha256sum -c SHA256SUMS.txt
```

Every file should report `OK`. Confirm the intended release and coverage dates in
`release.json`. If `searchReference` says **candidate**, use this package for
sandbox testing only. It checks repeatability, not approval of the results.

Set `WP_ROOT` to the WordPress directory containing `wp-admin` on this server.
`DATA_DIR` points to the data inside the extracted folder. These assignments
only set paths in the current shell. Keep it open through Step 4. If you
reconnect, return to the package folder, set both paths and verify the site again.

```sh
WP_ROOT='/path/to/this/wordpress'
DATA_DIR="$PWD/ehrman-data"
```

Check the site URL and database before changing anything:

```sh
wp --path="$WP_ROOT" option get home
wp --path="$WP_ROOT" eval 'global $wpdb; printf("DB host: %s\nDatabase: %s\nTable prefix: %s\n", DB_HOST, $wpdb->get_var("SELECT DATABASE()"), $wpdb->prefix);'
```

Compare both outputs with the hosting configuration. **Stop if the destination
is unclear or the sandbox shares the live database.** A different web address
alone does not prove isolation.

Pause publishing, scheduled ingestion and other imports on this site. Back up
its database, WordPress files and settings. Confirm how to restore them.

## 2. Install the plugin on this site

In the dashboard for the URL verified in Step 1, select **Plugins > Add New
Plugin > Upload Plugin**. Choose **ehrman-blog-discovery.zip**, then **Install
Now > Activate Plugin**. Do not upload the outer ZIP, source or developer tests.

Under **Blog Search > Guide & System Info**, confirm the plugin version matches
`release.json`. The database schema has its own version number. Activation
prepares the plugin tables and search pages. It does not import metadata or link
articles. Review the [Add Post transition](docs/wordpress_developer_handoff_package.md#add-post-transition)
before disabling any existing publishing tools.

## 3. Validate and install the search data

The **ehrman-data** folder from Step 1 contains four JSON files and one
compressed vector file. The WP-CLI account must be able to read them. Validate
all five without importing them:

```sh
wp --path="$WP_ROOT" ehrman-discovery install-data --data-dir="$DATA_DIR" --validate-only
```

**Expected information messages**

Both validation and installation check the supplied files. These two
`Info:` messages are expected for this release, even in an empty sandbox:

- **Info:** The internal Ignore topic intentionally has no category.
- **Info:** WordPress post 3242 has no summary. Its metadata is included, but
  it is excluded from Ask AI.

Neither message requires action. **Stop and investigate any warning or error.**
Once validation succeeds, import the data:

```sh
wp --path="$WP_ROOT" ehrman-discovery install-data --data-dir="$DATA_DIR"
```

**Verify the installation.** Stay in the extracted package folder. `"$PWD"`
refers to that folder, which contains both `release.json` and `ehrman-data`.
The command reads the files and checks the database selected by `--path`.
It does not change anything.

```sh
wp --path="$WP_ROOT" ehrman-discovery status --verify-package="$PWD"
```

**Continue only when you see:**
`Success: Installation verified. Proceed to Step 4.`

The table shows **Expected**, **Actual** and **PASS** or **FAIL**. The plugin
checks the release version, database connection, import state, metadata counts
and vector coverage. It also checks the installation receipt to detect changed
files or database records even when the counts match. No manual comparison is
needed. The post count is for search records, not WordPress articles.

**On FAIL or Error, stop.** Check the reported item, destination and package.
Do not force a replacement. If validation warnings are reported, rerun the
first command in Step 3 to see the details.

Posts marked Ignore or lacking a summary do not require vectors. The import
does not create WordPress articles, generate vectors or call OpenAI. After
publishing resumes, use plain `ehrman-discovery status` without package
verification because the database can legitimately differ from the release.

## 4. Link Metadata to Existing WordPress Posts (When Applicable)

Step 3 imported the search metadata. This step connects each imported record
to its article in the WordPress installation you selected in Step 1.

- **Sandbox without a full copy of Bart's posts:** Skip linking and go to
  Step 5. You can test search and Add Post. Imported results link to the
  original blog, and their metadata remains read-only.
- **Production or a sandbox with all original posts:** Complete Steps 4.1-4.4.
  Every imported record must be linked. Never skip linking on production.

Linking lets publishers edit or regenerate metadata from the WordPress post
editor. If someone permanently deletes a linked post, the plugin also removes
its search metadata.

To avoid linking metadata to the wrong article, the plugin checks that three
details match a published WordPress post:

- The original WordPress post ID.
- The article title.
- The part of the article URL after the site's home address.

For example, these URLs can refer to the same article:

- **Production:** `https://ehrmanblog.org/example-post/`
- **Sandbox:** `https://sandbox.ehrmanblog.org/example-post/`

Both have the same article path: `/example-post/`. The imported URLs came
from Bart's production site, so use `--source-site=https://ehrmanblog.org` in
both environments. This tells the plugin which address to remove from the
imported URLs before comparing paths. The WordPress installation you selected
in Step 1 determines which database receives the links.

The linking process has four steps:

1. Preview the proposed matches.
2. Review the results.
3. Apply the verified matches.
4. Confirm that every expected article has been linked.

Linking does not change article content, regenerate metadata or incur AI charges.

### 4.1 Preview without writing links

Before linking metadata, confirm that you are connected to the correct
WordPress site and database. Run these two commands separately:

```sh
wp --path="$WP_ROOT" option get home
```

```sh
wp --path="$WP_ROOT" eval 'global $wpdb; printf("DB host: %s\nDatabase: %s\nTable prefix: %s\n", DB_HOST, $wpdb->get_var("SELECT DATABASE()"), $wpdb->prefix);'
```

Compare the site URL, database host, database name and table prefix with
the results from Step 1 for this installation. **Stop if any value differs.**

Back up this site's database again to include the Step 3 import. Confirm
the backup completed successfully. Keep the Step 1 backup as well.

Then preview the proposed links **without** `--apply`:

```sh
wp --path="$WP_ROOT" ehrman-discovery link-posts --source-site=https://ehrmanblog.org --verify-package="$PWD"
```

**Expected:** A **Linking preview** summary and a **Preview fingerprint**.
No links have been written. Read the final message before using the fingerprint.

### 4.2 Review the preview

**No new command is needed.** The preview checks the package and confirms that
every imported post is either matched or already linked. Read the last line:

- **Success: All imported posts matched. Ready to apply links.** Copy the
  **Preview fingerprint** from this run and continue to Step 4.3.
- **Success: All imported posts are already linked. No action needed.**
  Skip to Step 4.4.
- **Warning or Error:** Stop. Resolve any listed issues and repeat Step 4.1.
  Do not use a fingerprint from a failed preview.

Only unresolved posts are listed by default, with their IDs and reasons.
Add `--show-all` to see the full table. Keep the report private.

### 4.3 Apply only the reviewed matches

The command links **every verified match** in the reviewed plan.
Replace `PREVIEW_FINGERPRINT` with the code from **this site's latest preview**.
Never reuse a sandbox code on production. If the plan changed or the command
rejects the code, return to 4.1 and review a fresh report.

```sh
wp --path="$WP_ROOT" ehrman-discovery link-posts --source-site=https://ehrmanblog.org --verify-package="$PWD" --apply --expect=PREVIEW_FINGERPRINT
```

Look for **Success: All imported posts are linked. Verify the links in Step 4.4.**
The command checks the package again and refuses to apply a partial plan.
Stop on any warning or error.

### 4.4 Verify the result

Run the final read-only check. It repeats Step 3 verification and checks that
every imported record links to a published WordPress article with the original ID:

```sh
wp --path="$WP_ROOT" ehrman-discovery status --verify-package="$PWD" --require-linked
```

**Continue only when you see:**
`Success: All imported posts are linked to their published WordPress articles.`

**Stop if any check fails.** Do not run `--apply` again without reviewing a fresh preview.

Open a linked article and select **Post Metadata > Edit Metadata**. Confirm
that the existing metadata opens for editing, then cancel without saving.
**Regenerate Metadata** requires a configured API key. There is
no bulk unlink command. To undo incorrect links, keep writes paused and restore
this site's pre-link backup.

## 5. Integrate Search Into the Website

On a fresh installation the plugin creates three published WordPress pages.
It does not replace your theme or edit your navigation menus.

| Page | Shortcode | Default URL |
| --- | --- | --- |
| Browse Topics | `[ehrman_browse_topics]` | `/browse-topics/` |
| Keyword Search | `[ehrman_keyword_search]` | `/keyword-search/` |
| Ask AI | `[ehrman_ask_ai]` | `/ask-ai/` |

### 5.1 Check the pages

Open **Pages > All Pages**. Find each page above and select **View**. If the
search interface appears, the shortcode is already working. Do not add it again.
If an address belongs to unrelated content, resolve the conflict before continuing.

**Custom layout:** Edit the corresponding page in your theme or page builder.
Place its shortcode, including the brackets, in a Shortcode block or a field
that processes shortcodes. Keep one copy on the original page so search forms
and pagination continue to use the intended layout.

### 5.2 Add the navigation links

In the site's menu editor, select the main menu, add the three **pages** from
this installation and save. Use three direct links or group them under
**Search**. If mobile navigation uses a separate menu, update that menu too.
Use page links in the menu, not shortcode text or addresses from another site.

### 5.3 Configure Ask AI

Set `OPENAI_API_KEY` on the server. See [Shared API Credentials](docs/wordpress_developer_handoff_package.md#shared-api-credentials)
in the developer handoff guide. No key is supplied. Live AI requests can incur charges.

## 6. Verify the Installation

Complete these checks on the sandbox first, then on production after approval.
**Stop if a required check fails.** Record the problem and retest after correction.

### 6.1 Verify search functionality

- **Navigation:** Open each search page from the desktop and mobile menus.
  Each link should display its search interface, not a shortcode or an error.
- **Browse Topics:** Choose a subject area, a category and a topic with posts.
  Confirm the article list appears.
- **Keyword Search:** Start typing a known term, select a suggestion and run
  the search. Confirm matching articles appear.
- **Ask AI:** Ask a question covered by the archive. Confirm that relevant
  articles appear without an API error.
- **Article links:** Open a result from each search and check the article title.
  In an unlinked sandbox, imported results open on the original blog.

### 6.2 Verify WordPress integration

- **Blog Search:** As an administrator, open Post Metadata, Manage Topics, AI
  Analytics and Settings. Open the publisher guide from Guide & System Info.
- **Add Post:** Confirm the customized editor appears with Audience,
  Proofreading Status, Metadata Generation and Featured Image.
- **Linked posts:** Confirm Step 4.4 passed and existing metadata opens for
  editing. If you skipped Step 4 in the sandbox, record this check as **not
  tested**. It is required on production.
- **Membership:** Check a protected post as a visitor and as a member with
  access. Confirm the public preview and full article follow the site's rules.

### 6.3 Complete the installation

**Sandbox:** With editing and scheduled jobs paused, follow **Run the Delivered
Tests** in `developer-tests/README.md`. Then enable scheduled processing and
test manual approval, automatic generation, scheduling and editor integrations
with the publishing team. Record the results and obtain approval before
starting Step 1 on production.

**Production:** Use existing content for the checks. Do not run developer tests
or create test posts. Once all required checks pass, resume publishing and
scheduled processing. Retain the backups and rollback instructions privately.
