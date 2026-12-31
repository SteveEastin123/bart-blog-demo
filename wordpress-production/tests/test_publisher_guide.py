"""Check that plugin documentation is shipped and matches the sharing copies."""

import json
import re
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
        for path in (ROOT / "docs/user-guide/Ehrman-Search-Publisher-Guide.html",
                     ROOT / "output/pdf/Ehrman-Search-Publisher-Guide.pdf"):
            with self.subTest(format=path.suffix):
                self.assertEqual(path.read_bytes(), (PLUGIN_DOCS / path.name).read_bytes())
        self.assertTrue((PLUGIN_DOCS / "Ehrman-Search-Publisher-Guide.pdf").read_bytes().startswith(b"%PDF-"))

    def test_guide_is_self_contained_and_has_current_navigation(self):
        source = json.loads((ROOT / "docs/user-guide/guide.json").read_text(encoding="utf-8"))
        html = (PLUGIN_DOCS / "Ehrman-Search-Publisher-Guide.html").read_text(encoding="utf-8")
        self.assertIn("<title>Ehrman Search Publisher Guide</title>", html)
        self.assertNotIn("Settings and Status", html)
        self.assertIn("Blog Search > Settings", html)
        self.assertIn("Blog Search > Guide &amp; System Info", html)
        self.assertNotIn("Info &amp; Documentation", html)
        self.assertIn("Download PDF", html)
        self.assertIn('aria-label="Quick Guide"', html)
        self.assertIn("What is search metadata?", html)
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
        count = len(expected_contents)
        self.assertEqual(expected_contents, parser.links[:count])
        self.assertEqual(["#publish", "#manual", "#manage", "#analytics", "#settings", "#system-status"], parser.links[count:count+6])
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
        self.assertEqual([2, 4, 3, 5, 3, 2, 2], [len(titles) for titles in groups.values()])
        for section_number, (section, titles) in enumerate(groups.items(), 1):
            self.assertTrue(section.startswith(f"{section_number}. "), section)
            for subsection_number, title in enumerate(titles, 1):
                self.assertTrue(title.startswith(f"{section_number}.{subsection_number} "), title)

    def test_settings_and_documentation_have_separate_sections(self):
        source = json.loads((ROOT / "docs/user-guide/guide.json").read_text(encoding="utf-8"))
        pages = {page["id"]: page for page in source["pages"]}
        self.assertEqual("6. Settings", pages["settings"]["section"])
        self.assertEqual("6.1 Choose publishing defaults", pages["settings"]["title"])
        self.assertEqual("7. Guide & System Info", pages["system-status"]["section"])
        self.assertEqual("7.1 Read or download the publisher guide", pages["system-status"]["title"])
        self.assertEqual("6. Settings", pages["editor-settings"]["section"])
        self.assertIn("Post Editor Panels", json.dumps(pages["editor-settings"]))
        blocks = pages["system-status"]["blocks"]
        self.assertEqual(["p", "image", "h2", "p", "table"], [block["type"] for block in blocks])
        self.assertIn("Read Guide", blocks[0]["text"])
        self.assertIn("Download PDF", blocks[0]["text"])
        self.assertEqual("guide-buttons.png", blocks[1]["file"])
        self.assertEqual("system-information", blocks[2]["id"])
        self.assertEqual("7.2 View system information", blocks[2]["text"])
        html = (PLUGIN_DOCS / "Ehrman-Search-Publisher-Guide.html").read_text(encoding="utf-8")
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

    def setUp(self):
        guide = json.loads((ROOT / "docs/user-guide/guide.json").read_text(encoding="utf-8"))
        self.pages = {page["id"]: page for page in guide["pages"]}

    def test_reader_introduction_precedes_quick_guide_and_definitions(self):
        intro = self.pages["start"]
        self.assertEqual(["reader-search", "quick-guide"], [b["id"] for b in intro["blocks"] if "id" in b])
        reader_text = json.dumps(intro["blocks"][:3])
        for label in ("Browse Topics", "Keyword Search", "Ask AI"):
            self.assertIn(label, reader_text)
        self.assertNotIn("vector", json.dumps(intro).lower())
        definition = self.pages["search-metadata"]
        self.assertTrue(definition["title"].startswith("3.1 "))
        for label in ("Description", "Summary", "Topics", "Keywords", "title and summary", "vector"):
            self.assertIn(label, json.dumps(definition))

    def test_numbered_cross_references_point_to_the_correct_subsection(self):
        targets = {p["id"]: p["title"].split()[0] for p in self.pages.values()}
        targets.update({b["id"]: b["text"].split()[0] for p in self.pages.values()
                        for b in p["blocks"] if "id" in b})
        html = (PLUGIN_DOCS / "Ehrman-Search-Publisher-Guide.html").read_text(encoding="utf-8")
        refs = re.findall(r'<a href="#([^"]+)">Section (\d+\.\d+)</a>', html)
        self.assertTrue(refs)
        for target, label in refs:
            self.assertEqual(targets[target], label, target)

    def test_publishing_chapter_and_screenshots_follow_the_panes(self):
        expected = {
            "publish": ["editor-map.png", "add-media.png"],
            "audience-cutoff": ["audio-video-transcript.png", "featured-image.png", "cutoff-before.png", "cutoff-after.png"],
            "prepare-publish": ["publish-panel.png"],
            "publishing-modes": ["metadata-review.png"],
        }
        chapter = [p for p in self.pages.values() if p["section"] == "2. Adding a Post"]
        self.assertEqual(list(expected), [page["id"] for page in chapter])
        for page in chapter:
            with self.subTest(page=page["id"]):
                self.assertEqual(expected[page["id"]], [b["file"] for b in page["blocks"] if "file" in b])
                self.assertTrue(all(b["caption"].strip() for b in page["blocks"] if "file" in b))

    def test_audience_proofreading_media_and_cutoff_are_distinct(self):
        publish_blocks = self.pages["prepare-publish"]["blocks"]
        beside_screenshot = next(b for b in publish_blocks if b.get("file") == "publish-panel.png")
        self.assertTrue(beside_screenshot["items"][1].startswith("<b>Audience:</b>"))
        self.assertTrue(beside_screenshot["items"][2].startswith("<b>Proofreading Status:</b>"))
        mode = beside_screenshot["items"][3]
        for phrase in ("Metadata:", "Automatic", "article text or a transcript", "publish or schedule", "Manual", "Needs text"):
            self.assertIn(phrase, mode)
        self.assertEqual(["Publish now or schedule"], [b["text"] for b in publish_blocks if b["type"] == "h2"])
        writing = json.dumps(self.pages["publish"])
        for phrase in ("Add Media", "Upload files", "Media Library", "Insert from URL", "Insert into post"):
            self.assertIn(phrase, writing)
        for phrase in ("Proofreading Status", "Automatic", "Manual", "Needs text"):
            self.assertNotIn(phrase, writing)
        sidebar = json.dumps(self.pages["prepare-publish"])
        for phrase in ("Save Draft", "Proofreading Status", "In Progress", "Complete", "Posts > All Posts",
                       "Automatic", "Manual", "site default", "All Users", "Gold", "Platinum",
                       "Other tags are preserved", "Schedule", "editing lock", "narrator"):
            self.assertIn(phrase, sidebar)
        preview = json.dumps(self.pages["audience-cutoff"])
        self.assertEqual(self.pages["audience-cutoff"]["blocks"][0]["text"], "Audio/Video Transcript (optional)")
        after_media = self.pages["publish"]["blocks"][-1]["text"]
        self.assertIn("no extra text is needed", after_media)
        self.assertIn('href="#audience-cutoff"', after_media)
        for term in ("<b>Automatic</b>", "<b>Manual</b>", "Needs text"):
            self.assertNotIn(term, preview)
        self.assertNotIn('"text": "Format"', preview)
        for phrase in ("Featured Image", "Additional Settings", "manually placed",
                       "Audio/Video Transcript", "not displayed in the published article",
                       "Words visible to everyone", "Finish the paragraph", "Insert Cutoff",
                       "Update Cutoff", "Remove Cutoff"):
            self.assertIn(phrase, preview)

    def test_manual_review_is_in_editor_and_automatic_starts_at_publication(self):
        publishing = self.pages["publishing-modes"]
        text = json.dumps(publishing)
        for phrase in ("Posts list", "View Metadata", "background", "actual publication", "Add/Edit Post screen",
                       "Generating", "Refresh status", "Create Metadata", "Approve and Add to Search", "same screen"):
            self.assertIn(phrase, text)
        manual_steps = next(block["items"] for block in publishing["blocks"] if block["type"] == "steps")
        self.assertNotIn("Blog Search > Post Metadata", " ".join(manual_steps))
        worklist = self.pages["manual"]
        self.assertIn("alternative", worklist["intro"])
        for phrase in ("Not generated", "Needs approval", "progress page", "Review and approve", "metadata-worklist.png"):
            self.assertIn(phrase, json.dumps(worklist))

    def test_global_defaults_do_not_imply_actions_on_posts(self):
        publishing = json.dumps(self.pages["settings"])
        for phrase in ("Automatic", "Initial default", "100", "Finish the paragraph", "existing cutoffs",
                       "Shortcode format", "Current", "Legacy", "MemberPress Rule ID", "674"):
            self.assertIn(phrase, publishing)
        panels = json.dumps(self.pages["editor-settings"])
        for phrase in ("Both start collapsed", "Additional Settings", "Audio/Video Transcript",
                       "post needs text", "Allow Deletion", "Disabled"):
            self.assertIn(phrase, panels)


if __name__ == "__main__":
    unittest.main()
