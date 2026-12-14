"""Check that plugin documentation is shipped and matches the sharing copies."""

import json
from html.parser import HTMLParser
from pathlib import Path
import unittest

ROOT = Path(__file__).resolve().parents[2]
PLUGIN_DOCS = ROOT / "wordpress-plugin/ehrman-blog-discovery/docs"


class GuideParser(HTMLParser):
    def __init__(self):
        super().__init__()
        self.ids = set()
        self.links = []
        self.images = []
        self.heading_levels = []

    def handle_starttag(self, tag, attrs):
        values = dict(attrs)
        if "id" in values:
            self.ids.add(values["id"])
        if tag == "a":
            self.links.append(values.get("href", ""))
        if tag == "img":
            self.images.append(values.get("src", ""))
        if tag in ("h1", "h2", "h3", "h4"):
            self.heading_levels.append(int(tag[1]))


class PublisherGuideTests(unittest.TestCase):
    def test_packaged_copies_match(self):
        for path in (ROOT / "docs/user-guide/ehrman_blog_publisher_guide.html",
                     ROOT / "output/pdf/ehrman_blog_publisher_guide.pdf"):
            with self.subTest(format=path.suffix):
                self.assertEqual(path.read_bytes(), (PLUGIN_DOCS / path.name).read_bytes())
        self.assertTrue((PLUGIN_DOCS / "ehrman_blog_publisher_guide.pdf").read_bytes().startswith(b"%PDF-"))

    def test_guide_is_self_contained_and_has_current_navigation(self):
        source = json.loads((ROOT / "docs/user-guide/guide.json").read_text(encoding="utf-8"))
        html = (PLUGIN_DOCS / "ehrman_blog_publisher_guide.html").read_text(encoding="utf-8")
        self.assertIn("<title>Ehrman Blog Publisher Guide</title>", html)
        self.assertNotIn("Settings and Status", html)
        self.assertIn("Blog Search > Settings", html)
        self.assertIn("Blog Search > Guide &amp; System Info", html)
        self.assertNotIn("Info &amp; Documentation", html)
        self.assertIn("Download PDF", html)
        self.assertIn('aria-label="Quick Guide"', html)
        self.assertIn("What Is Search Metadata?", html)
        self.assertIn('aria-label="Table of Contents"', html)
        self.assertIn("Back to contents", html)
        parser = GuideParser()
        parser.feed(html)
        expected_ids = {"contents"}
        expected_contents = []
        previous = None
        for page in source["pages"]:
            expected_ids.add(page["id"])
            if page["section"] != previous:
                expected_ids.add("section-" + page["id"])
                expected_contents.append("#section-" + page["id"])
            if page["title"] != page["section"]:
                expected_contents.append("#" + page["id"])
            for block in page["blocks"]:
                if "id" in block:
                    expected_ids.add(block["id"])
                    expected_contents.append("#" + block["id"])
            previous = page["section"]
        self.assertEqual(expected_ids, parser.ids)
        self.assertTrue(parser.links)
        self.assertEqual(26, len(expected_contents))
        self.assertEqual(expected_contents, parser.links[:26])
        self.assertEqual(["#publish", "#manual", "#manage", "#analytics", "#settings", "#system-status"], parser.links[26:32])
        for link in parser.links:
            self.assertTrue(link.startswith("#") and link[1:] in parser.ids, link)
        self.assertTrue(parser.images)
        self.assertTrue(all(image.startswith("data:image/") for image in parser.images))
        self.assertEqual(7, len(set(page["section"] for page in source["pages"])))
        self.assertEqual(1, parser.heading_levels.count(1))
        self.assertEqual(8, parser.heading_levels.count(2))
        self.assertEqual("1. Introduction", source["pages"][0]["title"])
        for previous, current in zip(parser.heading_levels, parser.heading_levels[1:]):
            self.assertLessEqual(current, previous + 1, "Heading levels must not be skipped")

    def test_section_and_subsection_numbering(self):
        source = json.loads((ROOT / "docs/user-guide/guide.json").read_text(encoding="utf-8"))
        groups = {}
        for page in source["pages"]:
            titles = groups.setdefault(page["section"], [])
            if page["title"] != page["section"]:
                titles.append(page["title"])
            titles.extend(block["text"] for block in page["blocks"] if "id" in block)
        self.assertEqual([2, 4, 2, 5, 3, 1, 2], [len(titles) for titles in groups.values()])
        for section_number, (section, titles) in enumerate(groups.items(), 1):
            self.assertTrue(section.startswith(f"{section_number}. "), section)
            for subsection_number, title in enumerate(titles, 1):
                self.assertTrue(title.startswith(f"{section_number}.{subsection_number} "), title)

    def test_settings_and_documentation_have_separate_sections(self):
        source = json.loads((ROOT / "docs/user-guide/guide.json").read_text(encoding="utf-8"))
        pages = {page["id"]: page for page in source["pages"]}
        self.assertEqual("6. Settings", pages["settings"]["section"])
        self.assertEqual("6.1 Set the site defaults", pages["settings"]["title"])
        self.assertEqual("7. Guide & System Info", pages["system-status"]["section"])
        self.assertEqual("7.1 Read or download the publisher guide", pages["system-status"]["title"])
        self.assertNotIn("Section 6.2", json.dumps(source))
        blocks = pages["system-status"]["blocks"]
        self.assertEqual(["p", "image", "h2", "p", "table"], [block["type"] for block in blocks])
        self.assertIn("Read Guide", blocks[0]["text"])
        self.assertIn("Download PDF", blocks[0]["text"])
        self.assertEqual("guide-buttons.png", blocks[1]["file"])
        self.assertEqual("system-information", blocks[2]["id"])
        self.assertEqual("7.2 View system information", blocks[2]["text"])
        html = (PLUGIN_DOCS / "ehrman_blog_publisher_guide.html").read_text(encoding="utf-8")
        self.assertIn('<h3 id="system-information">7.2 View system information</h3>', html)
        self.assertIn('width="260"', html)
        for phrase in ("Use the right screen for the question", "When to contact your site administrator",
                       "Installation, AI-account configuration", "the support guidance in Section"):
            self.assertNotIn(phrase, json.dumps(source))

    def test_deletion_and_export_are_separate_tasks(self):
        source = json.loads((ROOT / "docs/user-guide/guide.json").read_text(encoding="utf-8"))
        pages = {page["id"]: page for page in source["pages"]}
        deletion = pages["delete-export"]
        export = pages["export"]
        self.assertEqual("4.4 Delete carefully", deletion["title"])
        self.assertEqual("4.5 Export the structure", export["title"])
        self.assertEqual(deletion["section"], export["section"])
        self.assertEqual(source["pages"].index(deletion) + 1, source["pages"].index(export))
        self.assertNotIn("Download", json.dumps(deletion))
        for phrase in ("Allow Deletion", "last Category", "assigned to posts", "unlinking"):
            self.assertIn(phrase, json.dumps(deletion))
        for phrase in ("Entire structure", "Selected Subject Areas", "Download PDF", "Download CSV",
                       "alphabetically", "Unlinked Categories and Topics", "not a backup"):
            self.assertIn(phrase, json.dumps(export))
        self.assertTrue(any(block.get("file") == "export.png" for block in export["blocks"]))
        self.assertNotIn("Permanently Delete", json.dumps(export))

    def test_manual_publishing_and_metadata_page_are_separate_workflows(self):
        source = json.loads((ROOT / "docs/user-guide/guide.json").read_text(encoding="utf-8"))
        pages = {page["id"]: page for page in source["pages"]}
        publishing = pages["publishing-modes"]
        self.assertEqual("2.2 Publish with Manual metadata", publishing["title"])
        manual_steps = next(block["items"] for block in publishing["blocks"] if block["type"] == "steps")
        manual_text = " ".join(manual_steps)
        for text in ("Add/Edit Post screen", "Create Metadata", "Description", "Summary", "Topics",
                     "Keywords", "Add topic", "Add keyword", "Approve and Add to Search", "same screen"):
            self.assertIn(text, manual_text)
        self.assertNotIn("Blog Search > Post Metadata", manual_text)
        self.assertNotIn('href="#manual"', manual_text)
        self.assertNotIn("Section 3.1", manual_text)
        self.assertTrue(any(block.get("file") == "metadata-review.png" for block in publishing["blocks"]))
        review = pages["manual"]
        self.assertEqual("3.1 Create and review from Post Metadata", review["title"])
        self.assertIn("alternative", review["intro"])
        review_text = " ".join(review["blocks"][0]["items"])
        for text in ("Blog Search > Post Metadata", "Not generated", "progress page", "Needs approval",
                     "Review and approve", "review page"):
            self.assertIn(text, review_text)
        self.assertFalse(any(block.get("file") == "metadata-review.png" for block in review["blocks"]))

    def test_publishing_order_and_automatic_follow_up(self):
        source = json.loads((ROOT / "docs/user-guide/guide.json").read_text(encoding="utf-8"))
        pages = {page["id"]: page for page in source["pages"]}
        form = pages["publish"]
        steps = [item for block in form["blocks"] if block["type"] == "steps" for item in block["items"]]
        self.assertIn("Title", steps[0])
        self.assertIn("Metadata Generation", steps[1])
        self.assertIn("site default", steps[1])
        self.assertIn("Publish", steps[2])
        self.assertIn('href="#publishing-modes"', steps[3])
        self.assertIn('href="#automatic-publishing"', steps[3])
        self.assertEqual([1, 2, 3], [block.get("start", 1) for block in form["blocks"] if block["type"] == "steps"])
        after_step = 0
        screenshots = []
        for block in form["blocks"]:
            if block["type"] == "steps":
                after_step += len(block["items"])
            elif block["type"] == "image":
                screenshots.append((after_step, block["file"]))
        self.assertEqual([(1, "post-fields.png"), (2, "metadata-mode.png"), (4, "publish-panel.png")], screenshots)
        self.assertEqual(1, sum(block["type"] == "page_break" for block in form["blocks"]))
        html = (PLUGIN_DOCS / "ehrman_blog_publisher_guide.html").read_text(encoding="utf-8")
        self.assertIn('<ol start="2">', html)
        self.assertIn('<ol start="3">', html)
        automatic = pages["automatic-publishing"]
        self.assertEqual("2.3 Publish with Automatic metadata", automatic["title"])
        steps = next(block["items"] for block in automatic["blocks"] if block["type"] == "steps")
        text = " ".join(steps)
        for phrase in ("Posts list", "background", "View Metadata", "do not need to keep the editor open"):
            self.assertIn(phrase, text)
        self.assertTrue(any(block.get("file") == "automatic-confirmation.png" for block in automatic["blocks"]))
        notes = " ".join(next(block["items"] for block in automatic["blocks"] if block["type"] == "bullets"))
        self.assertIn("Schedule", notes)
        self.assertIn("leaves you in the editor", notes)
        self.assertIn("Later article edits do not automatically regenerate", notes)

    def test_video_text_and_private_transcript_guidance(self):
        source = json.loads((ROOT / "docs/user-guide/guide.json").read_text(encoding="utf-8"))
        pages = {page["id"]: page for page in source["pages"]}
        video = pages["video-posts"]
        self.assertEqual("2.4 Add a video and supporting text", video["title"])
        self.assertEqual("2. Adding a Post", video["section"])
        self.assertEqual(source["pages"].index(pages["automatic-publishing"]) + 1, source["pages"].index(video))
        text = json.dumps(video)
        for phrase in ("Add Media", "Upload files", "Media Library", "Insert from URL", "Insert into post", "YouTube", "Vimeo",
                       "does not watch the video or retrieve its transcript", "one-line introduction",
                       "Transcript (optional)", "not displayed in the published article", "both fields",
                       "Automatic", "Manual", "Needs text", "add and save text", "Ignore", "no vector"):
            self.assertIn(phrase, text)
        self.assertTrue(any(block.get("file") == "add-media.png" for block in video["blocks"]))
        for phrase in ("Audience", "All Users", "Gold", "Platinum", "Other tags are preserved", "does not remove a paywall"):
            self.assertIn(phrase, json.dumps(pages["publish"]))
        self.assertIn('href="#video-posts"', pages["publish"]["blocks"][0]["items"][0])
        self.assertIn("Transcript", json.dumps(pages["publish"]))
        status_table = next(block for block in pages["metadata-status"]["blocks"] if block["type"] == "table")
        row = next(row for row in status_table["rows"] if row[0] == "Needs text")
        for phrase in ("Add text", "save the post", "create metadata"):
            self.assertIn(phrase, row[1])


if __name__ == "__main__":
    unittest.main()
