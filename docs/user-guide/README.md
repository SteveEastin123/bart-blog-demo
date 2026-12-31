# Ehrman Search Publisher Guide

Publisher-facing instructions for adding posts, reviewing metadata, managing
Subject Areas/Categories/Topics, reading AI Analytics, and using Settings and
Guide & System Info. This guide is separate from installation and developer documentation.

A linked Table of Contents lists all seven numbered sections and their task headings.
Section 1 introduces the reader's three ways to find posts (1.1), followed by
the linked Quick Guide to the publisher's WordPress screens (1.2).
Sections 2-7 cover Adding a Post, Post Metadata, Managing Topics, AI Analytics,
Settings, and Guide & System Info. Sections 6 and 7 are separate, matching their
WordPress menu items. Each task has a matching subsection number, such
as 2.1 or 2.2. Smaller in-task labels remain unnumbered.
Section 7 separates 7.1 Read or download the publisher guide from 7.2 View system
information on the same PDF page. Both headings have their own contents entry
and bookmark; a cropped screenshot identifies the two guide buttons in 7.1.

The Quick Guide links WordPress screens to their instructions; the contents and
PDF bookmarks navigate the document's full structure. Contents entries are
generated from the same headings in both formats, with page numbers in the PDF.
Main section headings are larger than task titles and subheadings, and HTML
groups related tasks under each section heading.

Section 2 follows the panes on Add Post: writing and Add Media (2.1); preparation,
starting with the private transcript immediately after Add Media, then covering
the featured image, cutoff, and Additional Settings
(2.2); the Publish pane, including audience, proofreading, and generation mode
(2.3); and the two paths
after publication (2.4). Introduce each choice where the publisher makes it.
Section 3 opens with the metadata fields and how Ask AI uses the summary (3.1),
then covers the separate worklist (3.2) and follow-up (3.3). The worklist is not
an extra publishing step. Section 6 covers site-wide defaults.

Headings have more space above than below so they stay visually attached to the
content they introduce. PDF in-task headings use an 18-point gap above and a
6-point gap below; this replaces the preceding block's gap rather than adding
to it. HTML uses 36 pixels above and 12 below, with larger gaps between tasks
and major sections. Keep the existing type sizes when adjusting page layouts.

## Deliverables

- `../../output/pdf/Ehrman-Search-Publisher-Guide.pdf`: sharing/printing copy.
- `Ehrman-Search-Publisher-Guide.html`: self-contained, editable HTML, including images.
- `guide.json`: canonical wording and page structure for rebuilding both formats.
- `images/`: screenshots from the local WordPress editor and management screens.

Include the PDF and HTML in the developer handoff's user-documentation materials.
The source content, images, and builder remain in the repository for maintenance.
The builder also copies both finished formats into
`wordpress-plugin/ehrman-blog-discovery/docs/`. Include that directory in the
installable plugin: **Blog Search > Guide & System Info** links to these bundled
copies using the installed plugin URL. No Render or local-demo URL is required.
They are static, public-readable documentation with no credentials or live data;
the Guide & System Info page in WordPress requires `publish_posts` (Author,
Editor or Administrator). Editors can also read all AI reports and view and
export the topic structure as PDF or CSV. Only Administrators can change the
structure or settings, export AI reports or reset analytics.

## Maintenance

Update `guide.json` and, when needed, replace screenshots with captures of the
actual interface. Then run:

```text
python scripts/build_blog_publisher_guide.py
```

Rebuilding refreshes both the sharing copies and the plugin copies. Do not edit
the bundled copies independently. Verify packaging with:

```text
python -m unittest discover -s wordpress-production/tests -p test_publisher_guide.py
```

Dependencies: ReportLab and Pillow; the builder embeds Arial when available on
Windows and falls back to PDF standard Helvetica elsewhere. Re-render every PDF
page after changes and inspect for clipping, unreadable images, and incorrect
page references. The builder rejects page overflow instead of silently spilling
content onto an unplanned page. PDF page breaks are intentional; the HTML is
responsive and scrollable. A `page_break` block continues the same task on a new
PDF page without adding a contents entry or changing its HTML structure. Use
`start` on a `steps` block to continue numbering after an image. Contents page
numbers and footers account for these explicit breaks. For print distribution,
use the supplied PDF.

An image block may set `display_width` in pixels for a small HTML screenshot;
its PDF size is still constrained by `height`. Numbered in-page headings with
an `id` render as subsection-level headings in both formats.

The HTML can be edited directly, but rebuilding replaces it. Make lasting changes
in `guide.json` so the PDF and HTML remain consistent.

The Manage Topics section separates finding an item from creating one. It covers
focus-to-browse suggestions, live filtering and keyboard selection, Browse All
and View All Matches, the fallback Search button, relationship pickers and saves,
optional Subject Area links, zero-post Topics, description editing, deletion
safeguards, and the scope of PDF/CSV exports. Section 4.4, Delete carefully,
covers deletion separately from Section 4.5, Export the structure. Each has its
own PDF page and contents entry; existing deletion links retain their destination.

## Screenshot Provenance

The December 14 publishing and editor-panel screenshots were captured on the
isolated local WordPress test site using the editor at commit `921f6ea`.
The example article, *How Ancient Letters Reached Their Readers*, is fictional.
The form, draft saves, scheduling, and cutoff controls are real. The manual
review illustrates the actual editor with a sample response, not a paid AI run.
The automatic path was checked by scheduling a post, confirming that there was
no metadata job yet, and advancing that post to publication. Processing was
queued; workers and external requests were disabled. Disposable posts were removed.

The editor overview and Publish close-up were refreshed with Yoast SEO active to
show its SEO and readability rows above Audience, Proofreading Status, and Metadata.
The expanded transcript screenshot uses illustrative text on the isolated site.
On December 30, we checked playback in WordPress Preview with the Twenty
Twenty-Five theme and captured the player. The Post Metadata worklist and
AI Analytics screenshots use fictional posts and illustrative usage records
on the isolated site. No paid requests were made for these examples.
The unchanged Manage Topics and Guide & System Info images are from
November 27-29. Do not capture private accounts, real subscriber
content, credentials, or plugin notices unrelated to the documented action.
When updating the guide, use current screenshots where behavior has changed;
do not replace a still-accurate image merely to change its date.

Before production handoff, check site-specific screenshots if the development
team's theme or editor integration changes these screens.
