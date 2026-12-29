"""Build the design guide appendix from the same tracked files as plugin-source.zip."""
from collections import defaultdict
from html import escape
from math import ceil
import re

from guide_pdf import BODY_BOTTOM, CONTENT, HEIGHT, PAGE_TOP, paragraph
from wordpress_package_layout import ENTRY_FILE, delivery_files


# For files without a useful class or template summary, keep a short editorial description.
DESCRIPTIONS = {
    "src/Analytics/AI_Analytics_Page.php": "Selects the report for each AI Analytics tab and handles exports.",
    "src/Analytics/AI_Analytics_Renderer.php": "Renders the Ask AI report within AI Analytics.",
    "src/Analytics/AI_Cost_Renderer.php": "Renders the Overview and Post Metadata cost reports.",
    "src/AskAI/AI_Search_Cache.php": "Builds separate cache keys for question vectors and AI reviews.",
    "src/Core/Admin_Menu.php": "Registers Blog Search menu items, permissions and screen handlers.",
    "src/Core/Plugin.php": "Registers plugin services and renders Settings and Guide & System Info.",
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
    "assets/css/discovery.css": "Generated public styles. Edit assets/src/css/ instead.",
    "assets/css/post-ingestion-editor.css": "Editor metadata panel and review controls.",
    "assets/css/post-ingestion-selections.css": "Selected topics and keywords and the term picker.",
    "assets/css/post-publisher-editor.css": "Visual editor styling for public preview shortcodes.",
    "assets/css/post-publisher.css": "Add Post form, panels and publishing controls.",
    "assets/css/search-organization.css": "Manage Topics forms and relationship lists.",
    "assets/js/admin-settings.js": "Saves settings when a radio selection changes.",
    "assets/js/discovery.js": "Generated public script. Edit assets/src/js/ instead.",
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
    "docs/Ehrman-Search-Publisher-Guide.html": "Installed copy opened by Read Guide.",
    "docs/Ehrman-Search-Publisher-Guide.pdf": "Installed copy served by Download PDF.",
    ENTRY_FILE: "Plugin header, constants, autoloading and startup.",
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


def source_inventory(root):
    return {name: description(root, name) for name in delivery_files(root)}


# Match more specific prefixes before their parent. Each source file appears once.
SECTIONS = {
    "7.1 PHP classes": {
        "Startup, administration and REST requests": ("src/Core/", "src/Http/"),
        "Analytics and cost reporting": ("src/Analytics/",),
        "Ask AI and Keyword Search": ("src/AskAI/", "src/KeywordSearch/"),
        "Browse Topics and Manage Topics": ("src/Browse/",),
        "Import, linking and shared utilities": ("src/Import/", "src/Shared/"),
        "Metadata generation and review": ("src/Ingestion/Post_Ingestion_", "src/Ingestion/Imported_"),
        "Add Post and publishing controls": ("src/Ingestion/",),
    },
    "7.2 Templates": {
        "AI Analytics": ("templates/admin/analytics/",),
        "Add Post and Post Metadata": ("templates/admin/post-",),
        "Manage Topics, Settings and Guide & System Info": ("templates/admin/",),
        "Public search pages": ("templates/public/",),
    },
    "7.3 Scripts, styles and libraries": {
        "Browser scripts and the generated search bundle": ("assets/js/",),
        "Stylesheets and public CSS sources": ("assets/css/", "assets/src/css/"),
        "Public JavaScript sources and the PDF export library": ("assets/src/js/", "assets/vendor/", "assets/README.md"),
    },
    "7.4 Plugin files and tooling": {
        "Plugin entry points, publisher guides and development tools": ("",),
    },
}
FILE_WIDTHS = (0.52, 0.48)
FILE_PADDING = 4


def split_rows(rows):
    # Reserve space for the section, subsection, feature label and column headings.
    space = PAGE_TOP - BODY_BOTTOM - 147
    heights = [2 * FILE_PADDING + max(paragraph(escape(value), "cell").wrap(CONTENT * ratio - 14, HEIGHT)[1]
                                     for value, ratio in zip(row, FILE_WIDTHS)) for row in rows]
    start = 0
    while start < len(rows):
        remaining = sum(heights[start:])
        target = remaining / ceil(remaining / space)
        end, used = start, 0
        while end < len(rows) and used + heights[end] <= space and used < target:
            used += heights[end]
            end += 1
        if end == start:
            raise ValueError(f"Inventory row too long: {rows[start][0]}")
        yield rows[start:end]
        start = end


def inventory_pages(files, title):
    groups = defaultdict(list)
    for name, summary in files.items():
        group = next(label for section in SECTIONS.values() for label, prefixes in section.items()
                     if name.startswith(prefixes))
        groups[group].append((name, summary))

    first_page = True
    for section, labels in SECTIONS.items():
        count = sum(len(groups[label]) for label in labels)
        continued = ""
        for label in labels:
            pages = list(split_rows(groups[label]))
            for number, rows in enumerate(pages, 1):
                part = f" ({number} of {len(pages)})" if len(pages) > 1 else ""
                lines = ["| Source file | Responsibility |", "| --- | --- |"]
                lines.extend(f"| {name} | {summary} |" for name, summary in rows)
                blocks = [f"### {section} ({count}){continued}", f"#### {label}{part}", "\n".join(lines)]
                if first_page:
                    blocks.insert(0, f"{title} ({len(files)} files)")
                    first_page = False
                yield blocks
                continued = " (continued)"
