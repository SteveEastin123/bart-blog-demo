"""Build the design guide appendix from the same tracked files as plugin-source.zip."""
from collections import defaultdict
from html import escape
from math import ceil
import re
import subprocess

from guide_pdf import BODY_BOTTOM, CONTENT, HEIGHT, PAGE_TOP, paragraph


# For files without a useful class or template summary, keep a short editorial description.
DESCRIPTIONS = {
    "src/AskAI/AI_Search_Cache.php": "Builds separate cache keys for question vectors and AI reviews.",
    "src/Core/Page_Controller.php": "Registers search shortcodes and manages the WordPress search pages.",
    "src/Shared/Post_Visibility.php": "Checks publication status for results linked to local posts.",
    "src/Browse/Browse_Upgrade.php": "Migrates the older Browse Topics hierarchy to one active path.",
    "src/Browse/Category_Organization_Service.php": "Creates categories and updates subject area and topic links.",
    "src/Browse/Topic_Organization_Service.php": "Creates topics and updates their category links.",
    "src/Import/Import_Values.php": "Normalizes names and dates for validation and database writes.",
    "src/Import/Installation_Verifier.php": "Compares the installed index and optional links with the delivery.",
    "src/Import/Cli_Command.php": "Handles WP-CLI installation, verification, linking, status and vectors.",
    "src/Ingestion/Post_Publisher.php": "Arranges classic editor controls and saves publishing preferences.",
    "src/Ingestion/Post_Public_Preview_Settings.php": "Validates the cutoff defaults and shortcode settings.",
    "templates/admin/post-ingestion/approved.php": "Approved metadata and available follow-up actions.",
    "templates/admin/post-ingestion/discard.php": "Confirmation before discarding proposed metadata.",
    "templates/admin/post-ingestion/draft.php": "Status and detail view of one metadata record.",
    "templates/admin/post-ingestion/history.php": "Post Metadata filters, worklist and pagination.",
    "templates/admin/post-ingestion/reanalyze.php": "Confirmation before regenerating metadata.",
    "templates/admin/post-ingestion/review.php": "Review form for proposed metadata and approval.",
    "assets/README.md": "Public asset ownership, build commands and checks.",
    "assets/css/admin-settings.css": "Site settings controls and save feedback.",
    "assets/css/discovery.css": "Generated public styles. Change src/css/ instead.",
    "assets/css/post-ingestion-editor.css": "Editor metadata panel and review controls.",
    "assets/css/post-ingestion-selections.css": "Selected topics and keywords and the term picker.",
    "assets/css/post-publisher-editor.css": "Visual editor styling for public preview shortcodes.",
    "assets/css/post-publisher.css": "Add Post form, panels and publishing controls.",
    "assets/css/search-organization.css": "Manage Topics forms and relationship lists.",
    "assets/js/admin-settings.js": "Saves settings when a radio selection changes.",
    "assets/js/discovery.js": "Generated public script. Change src/js/ instead.",
    "assets/js/organization-export.js": "Generates the Manage Topics PDF in the browser.",
    "assets/js/post-ingestion-editor.js": "Connects the editor metadata panel to REST actions.",
    "assets/js/post-ingestion-progress.js": "Submits the foreground generation request.",
    "assets/js/post-ingestion-review.js": "Handles metadata review form interactions.",
    "assets/js/post-ingestion-term-picker.js": "Adds and removes existing vocabulary during review.",
    "assets/js/post-public-preview-actions.js": "Sends insert, update and remove cutoff requests.",
    "assets/js/post-public-preview-editor.js": "Connects cutoff markers to the visual editor.",
    "assets/js/post-publisher.js": "Coordinates classic editor controls and panel behavior.",
    "assets/js/post-video.js": "Handles video preview and insertion.",
    "assets/js/search-organization.js": "Provides search and link selection in Manage Topics.",
    "assets/src/css/ask-ai-question.css": "Ask AI input and submission controls.",
    "assets/src/css/ask-ai-results.css": "Ask AI result groups and view controls.",
    "assets/src/css/base.css": "Shared layout and base search styles.",
    "assets/src/css/discovery.css": "Defines the public stylesheet import order.",
    "assets/src/css/responsive.css": "Adjusts the public tools for smaller screens.",
    "assets/src/css/results.css": "Search results and pagination.",
    "assets/src/css/search-controls.css": "Filters, suggestions and selection controls.",
    "assets/src/css/search-panel.css": "Search panel styling in the shared cascade.",
    "assets/src/css/utilities.css": "Shared utility classes for the search interface.",
    "assets/src/js/ask-ai.js": "Submits questions and switches result groups.",
    "assets/src/js/browse-topics.js": "Sorts hierarchy lists and remembers the tab preference.",
    "assets/src/js/descriptions.js": "Manages description preferences and tooltips.",
    "assets/src/js/discovery.js": "Starts the public tools and delegates browser events.",
    "assets/src/js/keyword-search.js": "Handles suggestions, filters and search requests.",
    "assets/src/js/results.js": "Renders, sorts and paginates results.",
    "assets/src/js/search-state.js": "Keeps terms, filters and browser URLs in sync.",
    "assets/src/js/shared.js": "Shares configuration, normalization and DOM helpers.",
    "assets/src/js/status.js": "Refreshes the public status display.",
    "assets/vendor/pdfmake/LICENSE.txt": "License for the bundled PDF library.",
    "assets/vendor/pdfmake/README.md": "Provenance of the PDF export dependencies.",
    "assets/vendor/pdfmake/ROBOTO-LICENSE.txt": "License for the bundled typeface.",
    "assets/vendor/pdfmake/pdfmake.min.js": "Third-party PDF generator for Manage Topics.",
    "assets/vendor/pdfmake/vfs_fonts.js": "Bundled font data for PDF export.",
    "composer.json": "PHP development dependencies and check commands.",
    "composer.lock": "Pins the development dependency versions.",
    "docs/Ehrman-Blog-Publisher-Guide.html": "Installed copy opened by Read Guide.",
    "docs/Ehrman-Blog-Publisher-Guide.pdf": "Installed copy served by Download PDF.",
    "ehrman-blog-discovery.php": "Plugin header, constants, autoloading and startup.",
    "phpcs.xml.dist": "WordPress coding standard rules and paths.",
    "phpstan-bootstrap.php": "Bootstrap definitions for static analysis.",
    "phpstan.neon.dist": "PHPStan configuration and analysis scope.",
    "readme.txt": "WordPress plugin description and release information.",
    "stubs/wp-cli.stub": "WP-CLI declarations for static analysis.",
    "uninstall.php": "WordPress uninstall entry point and data retention policy.",
}


def description(root, name):
    if name in DESCRIPTIONS:
        return DESCRIPTIONS[name]
    if name.startswith(("src/", "templates/")) and name.endswith(".php"):
        text = (root / name).read_text(encoding="utf-8")
        # Classes have a separate file header. Templates describe the view in that header.
        for match in re.finditer(r"/\*\*(.*?)\*/", text, re.S):
            if name.startswith("src/") and not re.match(r"\s*(?:final |abstract )?class ", text[match.end():]):
                continue
            lines = [line.strip(" *\t") for line in match[1].strip().splitlines()]
            summary = " ".join(lines).split(" @")[0].strip()
            if summary and "|" not in summary and len(summary) <= 160:
                return summary
            break
    raise ValueError(f"Add a design guide description for {name}")


def inventory_pages(root, title):
    paths = subprocess.check_output(["git", "ls-files", "--", "."], cwd=root, text=True).splitlines()
    if not paths:
        raise ValueError("No plugin source files found")
    groups = defaultdict(list)
    for name in paths:
        folder = name.split("/")[0]
        base = folder + "/" if folder in ("src", "templates", "assets") else ""
        groups[base].append((name.removeprefix(base), description(root, name)))

    title = f"{title} ({len(paths)} files)"
    # Keep rows together, allowing for both heading levels and a table header.
    space = PAGE_TOP - BODY_BOTTOM - 127
    for base, section in [("src/", "7.1 PHP classes"), ("templates/", "7.2 Templates"),
                          ("assets/", "7.3 Scripts, styles and libraries"), ("", "7.4 Plugin files and tooling")]:
        rows = groups[base]
        heights = [12 + max(paragraph(escape(value), "cell").wrap(CONTENT * ratio - 14, HEIGHT)[1]
                            for value, ratio in zip(row, (0.52, 0.48))) for row in rows]
        start = 0
        while start < len(rows):
            # Distribute the remaining height to avoid a nearly empty last page.
            remaining = sum(heights[start:])
            target = remaining / ceil(remaining / space)
            end, used = start, 0
            while end < len(rows) and used + heights[end] <= space and used < target:
                used += heights[end]
                end += 1
            if end == start:
                raise ValueError(f"Inventory row too long: {rows[start][0]}")
            section_title = f"### {section} ({len(rows)})" + (" (continued)" if start else "")
            lines = [f"| File in {base or 'plugin root'} | Responsibility |", "| --- | --- |"]
            lines.extend(f"| {name} | {summary} |" for name, summary in rows[start:end])
            blocks = [section_title, "\n".join(lines)]
            if base == "src/" and not start:
                blocks.insert(0, title)
            yield blocks
            start = end
