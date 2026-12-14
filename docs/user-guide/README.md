# Ehrman Blog Publisher Guide

Publisher-facing instructions for adding posts, reviewing metadata, managing
Subject Areas/Categories/Topics, reading AI Analytics, and using Settings and
Guide & System Info. This guide is separate from installation and developer documentation.

A linked Table of Contents lists all seven numbered sections and their task headings.
Section 1, Introduction, includes 1.1 Quick Guide and 1.2 What Is Search Metadata?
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
groups related tasks under each section heading. Section 2 follows the form's
vertical order: article fields, Metadata Generation choice, Publish controls,
then Post Metadata. Section 2.1 covers completing the form; 2.2 covers the complete
Manual workflow in the Add/Edit Post screen; 2.3 covers Automatic publication,
the return to the Posts list, and optional status checks. Section 2.4 covers video
insertion, supporting text in Post versus the private Transcript field, and the
different Manual/Automatic requirements. It explains that AI does not watch the
video or fetch its transcript, and that minimal text may be excluded from search.
The Section 3.2 status table includes Needs text and its recovery steps. Section 2.1 places
focused screenshots after steps 1 (article fields), 2 (Metadata Generation),
and 4 (Publish). It spans two PDF pages while remaining one HTML subsection.
Section 3.1 covers the separate Blog Search > Post Metadata entry point; it is an
alternative, not a required next step after publishing. Section 3.2 covers status
and follow-up actions.

Headings have more space above than below so they stay visually attached to the
content they introduce. PDF in-task headings use an 18-point gap above and a
6-point gap below; this replaces the preceding block's gap rather than adding
to it. HTML uses 36 pixels above and 12 below, with larger gaps between tasks
and major sections. Keep the existing type sizes when adjusting page layouts.

## Deliverables

- `../../output/pdf/ehrman_blog_publisher_guide.pdf`: sharing/printing copy.
- `ehrman_blog_publisher_guide.html`: self-contained, editable HTML, including images.
- `guide.json`: canonical wording and page structure for rebuilding both formats.
- `images/`: screenshots captured from local sites on November 27-29, 2026.

Include the PDF and HTML in the developer handoff's user-documentation materials.
The source content, images, and builder remain in the repository for maintenance.
The builder also copies both finished formats into
`wordpress-plugin/ehrman-blog-discovery/docs/`. Include that directory in the
installable plugin: **Blog Search > Guide & System Info** links to these bundled
copies using the installed plugin URL. No Render or local-demo URL is required.
They are static, public-readable documentation with no credentials or live data;
the administrative information page itself requires `manage_options`.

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

Screenshots reflect source commit `795acd09d01f41359ad6fe1f5a6b39cc0d504a8c`,
with the Manage Topics screenshot refreshed for the November 27 change hiding
the redundant Search button when live suggestions are available.
The Settings controls image was captured read-only from the normal local demo
at commit `e8e9b65`; its selected modes are illustrative, not recommended defaults.
All other images originated from the isolated test site.
`guide-buttons.png` is a cropped capture of the actual Read Guide and Download PDF
buttons, taken read-only from that test site's Guide & System Info page on
November 28. No publisher data or settings were changed for this capture.
The November 28 publishing screenshots show the current single-column form,
with Metadata Generation before Publish and Post Metadata after it.
`post-fields.png`, `metadata-mode.png`, and `publish-panel.png` show the actual
article fields, mode choice, and Publish controls separately.
These three images replace the combined `publishing-controls.png` in Section 2.1;
`metadata-review.png` shows illustrative AI output in the real editor component,
with its text areas resized using their native handles for a readable capture;
`automatic-confirmation.png` shows the actual Posts-list notice after publishing
an Automatic-mode fixture. No automatic worker ran: external requests and cron
were disabled. Section 2.2 identifies the review screenshot as the post editor,
not the separate Post Metadata screen described in Section 3.1.
The earlier `add-post.png` and `publishing-mode.png` are retained as source
references but are no longer displayed in the guide.
On November 29, `post-fields.png` was refreshed from the current source in the
isolated regression site to include Add Video and the optional Transcript field.
The blank writing area was shortened using TinyMCE's native sizing API so the
actual controls remain readable together; labels and typography were unchanged.
`add-video.png` shows the real dialog with an illustrative YouTube URL before
preview. No video was inserted, remote player loaded, article published, or AI
request made. Only the temporary screenshot fixture was removed.
On December 9, `post-fields.png` was refreshed again to show Audience and the
restored native Add Media button. `add-media.png` replaces the old video-dialog
image in the guide and shows WordPress's Insert from URL workflow. The capture
uses the isolated local regression site; no article is published or AI called.
Analytics show an empty reporting history. No paid AI calls were made, no Render
changes were made, and temporary demonstration posts were removed from the
isolated test database. The normal local demo's posts were not modified.

Before the production handoff, replace site-specific screenshots if the
development team's theme/editor integration changes these screens.
