# Bart Ehrman Blog Discovery

This repository contains the discovery system for browsing and searching Bart
Ehrman's blog. The current product and handoff target is the WordPress/MariaDB
implementation. The production plugin provides Browse Topics, Keyword Search,
Ask AI, AI analytics, and administrator metadata publishing. Reviewer Tools is
a separate demo-only companion, not part of the production plugin.

The repository is private because its indexing sources include member-only post
content. Do not publish the repository or its raw data.

## Current Architecture

| Component | Location | Purpose |
| --- | --- | --- |
| WordPress plugin | `wordpress-plugin/ehrman-blog-discovery/` | Search, browsing, AI retrieval, analytics, ingestion, and custom database tables |
| Demo theme | `wordpress-theme/ehrman-discovery-demo/` | Production-equivalent presentation and landing page |
| Local/Render image | `wordpress-production/` | Reproducible WordPress/PHP image with MariaDB local build and acceptance tooling |
| Render blueprint | `render-wordpress.yaml` | Existing WordPress web service and a fresh private MariaDB target; applied manually |
| Canonical discovery data | Four selected files in `data/index/` | Current JSON source of truth for imported posts and taxonomy |
| Portable semantic index | `data/index/ehrman_post_embeddings.jsonl.gz` | Precomputed Ask AI title-and-summary vectors |

The four imported JSON files are:

- `ehrman_post_search_index.json`
- `ehrman_post_topics.json`
- `ehrman_post_categories.json`
- `ehrman_post_subject_areas.json`

The local preparation copy explicitly uses JSON-managed mode. A rebuild imports
those files into MariaDB, preserving the downloaded-post workflow. The plugin
itself already defaults to database-managed approval: production uses JSON and
supplied vectors for initial installation, then updates the database through the
post-editor metadata workflow. Metadata generation defaults to Automatic on
first publication unless a site or post preference overrides it. Manual mode
requires explicit review and approval. Data ownership and metadata mode are
separate settings.

See the [handoff package guide](docs/wordpress_developer_handoff_package.md),
[remaining-work checklist](docs/wordpress_developer_handoff_remaining_work.md),
and [publishing guide](docs/wordpress_post_ingestion_handoff.md) for current
integration boundaries and release acceptance requirements.

## Local WordPress Build

Docker Desktop must be running. Build or refresh the production-equivalent
local system on port `8086`:

```powershell
.\wordpress-production\setup-production-test.ps1
```

The main entry points are:

- `http://localhost:8086/`
- `http://localhost:8086/browse-topics/`
- `http://localhost:8086/keyword-search/`
- `http://localhost:8086/ask-ai/`
- `http://localhost:8086/structure-review/`

Browse Topics uses the selected first hierarchy and `[ehrman_browse_topics]`.
Both old numbered browsing URLs redirect to `/browse-topics/`; the second
hierarchy and its JSON source are no longer part of the import or handoff.

Ask AI is the selected title-and-summary semantic search. Its public shortcode
is `[ehrman_ask_ai]`. Previous numbered URLs redirect to `/ask-ai/`, and existing
shortcode embeds remain compatible. Historical comparison reports retain their
original method names.

Run the full local regression command after plugin, theme, canonical-data, or
build changes (PowerShell 7.2+, Docker, Python, Node, PHP and development
dependencies are required):

```powershell
.\wordpress-production\verify-all.ps1 -PythonExecutable 'C:\path\to\python.exe'
```

This builds a separate temporary MariaDB/WordPress stack, leaving the normal
demo untouched. It runs static analysis, unit tests, database/REST regressions,
desktop/mobile browser checks, installation, developer-test delivery and
backup/restore checks. Logs and a consolidated `report.txt`/`report.json` are
saved under `.tmp/full-regression/`. Paid AI calls are disabled.

The browser checks default to Microsoft Edge. To repeat them on Firefox or
WebKit, install the matching Playwright engines once, then choose one browser
per run. Each run uses a separate test database and report.

```powershell
node .\node_modules\playwright-core\cli.js install firefox webkit
.\wordpress-production\verify-all.ps1 -Browser firefox
.\wordpress-production\verify-all.ps1 -Browser webkit
```

For individual browser scripts, set `EHRMAN_TEST_BROWSER` to `edge`, `firefox`
or `webkit` in the isolated test environment. Run scripts sequentially on
each database: publisher tests create temporary posts that change list counts.
Mobile checks resize the viewport. WebKit is not a substitute for a final
check in Safari on an actual Apple device.

An approved search baseline is required: the default local path is
`.tmp/test-tools-approved-baseline.json`; supply `-BaselinePath` elsewhere.
Never replace a failing baseline with the current output just to pass tests.
See [full-regression prerequisites and scope](wordpress-production/README.md#full-local-regression).
The narrower `verify-production-test.ps1` remains available for focused checks
against an existing demo.

## Semantic Index

Ask AI uses one title-and-summary vector for every eligible post. The vectors
are stored in the database and are not part of the canonical JSON files. A versioned,
compressed package at `data/index/ehrman_post_embeddings.jsonl.gz` supplies the
initial index without paid embedding calls. Fresh production-equivalent
installations import it automatically.

Export or restore the complete package through WP-CLI:

```bash
wp ehrman-discovery embeddings export --file=/secure/ehrman_post_embeddings.jsonl.gz --allow-root --path=/var/www/html
wp ehrman-discovery embeddings import --file=/secure/ehrman_post_embeddings.jsonl.gz --allow-root --path=/var/www/html
```

Build only vectors that are missing or stale after new posts are ingested with:

```bash
wp ehrman-discovery embeddings --allow-root --path=/var/www/html
```

The selected production pipeline uses the title-and-summary vector together
with lexical and exact topic, alias, and secondary-keyword ranking signals.
The retired two-vector experiment is preserved only in historical evaluation
reports under `docs/` and `data/evaluations/`.

Import is transactional and idempotent. It validates the package version,
embedding model, dimensions, post IDs, title-and-summary hashes, binary lengths,
and vector norms before changing the database. The semantic index is ready only when
every eligible post has a current vector. `wp ehrman-discovery status` reports
current, missing, stale, and obsolete vector counts. See
`docs/wordpress_portable_vector_index.md` for the package contract.

## Render

`render-wordpress.yaml` defines the fresh MariaDB replacement for the demo. Keep
the existing public web service and URL, deploy current code, and initialize the
new database from packaged JSON/vectors. Applying this configuration is a separate
manual operation; a local edit is not evidence of a live migration. Back up first,
verify the actual service identity, and delete the old MySQL service/disk only
after acceptance and explicit approval. Disable Blueprint Auto Sync separately
from service auto-deploy. Follow `docs/wordpress_render_deployment_runbook.md`.

The root `render.yaml` belongs to the legacy Python demonstration and is not the
WordPress handoff or deployment definition.

## Development Checks

The plugin has WordPress Coding Standards and maximum-level PHPStan checks:

```powershell
cd wordpress-plugin\ehrman-blog-discovery
composer install
composer check
```

GitHub Actions runs static checks and production-equivalent database regressions
on MariaDB only. The Oracle MySQL compatibility job and local build configuration
have been retired. `verify-all.ps1` adds the local browser workflows and
approved-baseline comparison, also on MariaDB.

## Data Maintenance

The established post-ingestion workflow downloads new posts, prepares their
descriptions and search summaries, assigns controlled topics and secondary
keywords, updates the canonical JSON, rebuilds the local WordPress/MariaDB demo,
and creates missing title-and-summary vectors.

Temporary member credentials belong only in `.ehrman_credentials.env`, which is
ignored by Git. API keys and WordPress credentials must be supplied through
environment variables and must never be committed.

The production post-editor workflow, configuration, recovery states, security
boundaries, and acceptance steps are documented in
`docs/wordpress_post_ingestion_handoff.md`.

## Legacy Reference Implementations

The following directories remain for historical comparison and parity evidence;
they are not the current product or handoff target:

- `webapp/` and `app.py`: Python/SQLite demonstration
- `phpapp/`: independent PHP/SQLite comparison application
- `wordpress-demo/`: earlier WordPress development stack on port `8085`
- `ehrman_search_demo.html`: standalone HTML demonstration
- `render.yaml`: legacy Python Render service

Search-parity tooling and prior validation reports remain useful as historical
evidence, but new production work should be made and verified against
`wordpress-plugin/`, `wordpress-theme/`, and `wordpress-production/`.
