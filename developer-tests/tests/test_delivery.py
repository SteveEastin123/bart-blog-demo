import copy
import hashlib
import importlib.util
import json
from pathlib import Path
import re
import subprocess
import sys
import tempfile
import unittest
import zipfile
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[2]


def module(name, path):
    spec = importlib.util.spec_from_file_location(name, path)
    result = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(result)
    return result


compare = module("test_compare", ROOT / "developer-tests/compare.py")
with patch.object(sys, "path", [str(ROOT / "scripts"), *sys.path]):
    import package_wordpress_tests as packager
    import package_wordpress_handoff as handoff
    import build_wordpress_developer_guide as guides
    from guide_inventory import inventory_pages, source_inventory


def capture():
    cases = json.loads((ROOT / "developer-tests/cases/search.json").read_text())
    return {
        "schemaVersion": 1, "testCases": cases,
        "dataFingerprint": {"sha256": "fixture"}, "counts": {"posts": 2},
        "results": [{"id": case["id"], "operation": case["operation"], "ok": True,
                     "posts": [{"id": 1}, {"id": 2}]} for case in cases],
    }


class DeveloperDeliveryTests(unittest.TestCase):
    def test_equal_results_and_different_runtimes(self):
        a, b = capture(), capture()
        b.update(runtime={"php": "8.3"}, commit="new-commit")
        self.assertEqual(compare.compare(a, b), [])

    def test_order_counts_fingerprints_and_cases_are_significant(self):
        original = capture()
        changes = [lambda b: b["results"][0]["posts"].reverse(),
                   lambda b: b["counts"].update(posts=3),
                   lambda b: b["dataFingerprint"].update(sha256="different"),
                   lambda b: b["testCases"][0].update(terms=["different"])]
        for mutate in changes:
            candidate = copy.deepcopy(original)
            mutate(candidate)
            self.assertTrue(compare.compare(original, candidate))

    def test_invalid_incomplete_failed_and_duplicate_cases(self):
        invalid = [{}, {"schemaVersion": 2}, capture(), capture(), capture(), capture()]
        invalid[2]["results"] = []
        invalid[3]["results"][0]["ok"] = False
        invalid[4]["testCases"][1]["id"] = invalid[4]["testCases"][0]["id"]
        invalid[5]["results"].reverse()
        with tempfile.TemporaryDirectory() as directory:
            file = Path(directory) / "capture.json"
            for value in invalid:
                file.write_text(json.dumps(value))
                with self.assertRaises(ValueError):
                    compare.read_capture(file)

    def test_standalone_cli_exit_codes(self):
        with tempfile.TemporaryDirectory() as directory:
            baseline, actual = Path(directory) / "base.json", Path(directory) / "actual.json"
            baseline.write_text(json.dumps(capture()))
            actual.write_bytes(baseline.read_bytes())
            command = [sys.executable, "-B", str(ROOT / "developer-tests/compare.py"), str(baseline), str(actual)]
            self.assertEqual(subprocess.run(command, capture_output=True).returncode, 0)
            changed = capture()
            changed["counts"]["posts"] = 3
            actual.write_text(json.dumps(changed))
            self.assertEqual(subprocess.run(command, capture_output=True).returncode, 1)
            actual.write_text("invalid")
            self.assertEqual(subprocess.run(command, capture_output=True).returncode, 2)

    def test_packaged_delivery_and_no_overwrite(self):
        with tempfile.TemporaryDirectory() as directory:
            baseline, output = Path(directory) / "baseline.json", Path(directory) / "bundle.zip"
            baseline.write_text(json.dumps(capture()))
            packager.build(output, baseline)
            with zipfile.ZipFile(output) as archive:
                names = archive.namelist()
                self.assertIn("ehrman-discovery-developer-tests/baseline.json", names)
                self.assertIn("ehrman-discovery-developer-tests/regressions/search-page-tests.php", names)
                self.assertIn("ehrman-discovery-developer-tests/regressions/install-data-tests.php", names)
                self.assertFalse(any("reviewer" in name or "experiments" in name or "data/raw" in name for name in names))
                archive.extractall(Path(directory) / "unpacked")
            unpacked = Path(directory) / "unpacked/ehrman-discovery-developer-tests"
            result = subprocess.run([sys.executable, "-B", str(unpacked / "compare.py"),
                                     str(unpacked / "baseline.json"), str(unpacked / "baseline.json")], capture_output=True)
            self.assertEqual(result.returncode, 0, result.stderr)
            with self.assertRaises(FileExistsError):
                packager.build(output, baseline)

    def test_design_inventory_matches_the_source_archive(self):
        source = handoff.SOURCE.relative_to(ROOT).as_posix()
        expected = handoff.git("ls-files", "--", source).splitlines()
        listed = []
        for page in inventory_pages(source_inventory(handoff.SOURCE), "## 7. Source file inventory"):
            lines = page[-1].splitlines()
            self.assertEqual(lines[0], "| Source file | Responsibility |")
            for row in lines[2:]:
                name, summary = row.strip("|").split("|")
                self.assertTrue(summary.strip())
                listed.append(name.strip())
        expected = [name.removeprefix(source + "/") for name in expected]
        expected.remove("ehrman-blog-discovery.php")
        self.assertCountEqual(listed, [*expected, "ehrman-blog-search.php"])

    def test_search_archives_have_one_matching_install_folder(self):
        entry = "ehrman-blog-search.php"
        sources = handoff.delivery_files(handoff.SOURCE)
        files = {name: sources[name].read_bytes() for name in (entry, "readme.txt")}
        with tempfile.TemporaryDirectory() as directory:
            folder = Path(directory)
            handoff.write_plugin_archives(folder, files)
            with zipfile.ZipFile(folder / "ehrman-blog-search.zip") as plugin, \
                    zipfile.ZipFile(folder / "plugin-source.zip") as source:
                self.assertCountEqual(source.namelist(), ["ehrman-blog-search/" + name for name in source_inventory(handoff.SOURCE)])
                self.assertEqual(set(plugin.namelist()), {"ehrman-blog-search/" + name for name in files})
                for name in plugin.namelist():
                    self.assertEqual(plugin.read(name), source.read(name))
                self.assertIn(b"Plugin Name: Ehrman Blog Search", plugin.read("ehrman-blog-search/" + entry))
                self.assertIn(entry.encode(), source.read("ehrman-blog-search/phpstan.neon.dist"))

    def test_guide_references_match_numbered_headings(self):
        number = re.compile(r"\b\d+(?:\.\d+)*\b")
        for source in (guides.DEVELOPER_SOURCE, guides.TESTING_SOURCE, guides.DESIGN_SOURCE):
            text = source.read_text(encoding="utf-8")
            headings = {guides.slug(title): title for title in re.findall(r"^#{2,4} (.+)$", text, re.M)}
            for label, target in re.findall(r"\[([^\]]+)\]\(#([^)]+)\)", text):
                with self.subTest(guide=source.name, link=label, target=target):
                    self.assertIn(target, headings)
                    if match := number.search(label):
                        self.assertEqual(match.group(), headings[target].split()[0].rstrip("."))

    def test_handoff_guide_layout_and_publisher_links(self):
        with tempfile.TemporaryDirectory() as directory:
            folder = Path(directory)
            entry = (handoff.SOURCE / (handoff.PLUGIN + ".php")).read_text(encoding="utf-8")
            version = next(line.split()[-1] for line in entry.splitlines() if "* Version:" in line)
            handoff.write_guides(folder, version)
            expected = {"START-HERE.md", "docs/Ehrman-Search-Publisher-Guide.html"}
            expected.update(f"docs/Ehrman-Search-{name}.pdf" for name in (
                "Installation-and-Integration-Guide", "Developer-Reference", "Testing-Guide", "Publisher-Guide"))
            self.assertEqual(expected, set(handoff.GUIDE_FILES))
            self.assertEqual(expected, {p.relative_to(folder).as_posix() for p in folder.rglob("*") if p.is_file()})
            contents = (folder / "START-HERE.md").read_text(encoding="utf-8").split("## 3. Prerequisites")[0]
            self.assertIn(handoff.PLUGIN_ZIP, contents)
            links = (handoff.SOURCE / "templates/admin/plugin-information.php").read_text(encoding="utf-8")
            for path in expected:
                self.assertIn(Path(path).name, contents)
                if "Publisher" in path:
                    self.assertIn(path, links)
                    self.assertEqual((folder / path).read_bytes(), (handoff.SOURCE / path).read_bytes())

    def test_handoff_checks_reference_without_delivering_tests(self):
        with tempfile.TemporaryDirectory() as directory, patch.object(handoff, "git", return_value="fixture"):
            folder = Path(directory) / "release"
            reference = Path(directory) / "reference.json"
            files = {"plugin-source.zip", *handoff.GUIDE_FILES}
            files.update("ehrman-data/" + name for name in handoff.DATA)
            for name in files:
                path = folder / name
                path.parent.mkdir(parents=True, exist_ok=True)
                path.write_bytes(b"fixture")
            digest = hashlib.sha256(b"fixture").hexdigest()
            plugin = handoff.PLUGIN_ZIP
            with zipfile.ZipFile(folder / plugin, "x") as archive:
                archive.writestr(handoff.INSTALL_FOLDER + "/index.php", b"fixture")
            info = {"sourceCommit": "fixture", "pluginFiles": {"index.php": digest},
                    "guideFiles": {name: digest for name in handoff.GUIDE_FILES}}
            (folder / "release.json").write_text(json.dumps(info))
            sample = capture()
            sample["dataFingerprint"]["files"] = []
            reference.write_text(json.dumps(sample))
            with self.assertRaisesRegex(ValueError, "different data set"):
                handoff.finish(folder, reference, False)

            sample["dataFingerprint"]["files"] = [
                {"path": "data/index/" + name, "sha256": digest} for name in handoff.DATA[:4]]
            reference.write_text(json.dumps(sample))
            handoff.finish(folder, reference, False)
            with zipfile.ZipFile(folder.with_suffix(".zip")) as archive:
                expected = files | {plugin, "release.json"}
                self.assertEqual(set(archive.namelist()), {"release/" + n for n in expected | {"SHA256SUMS.txt"}})
                checks = archive.read("release/SHA256SUMS.txt").decode().splitlines()
                self.assertEqual(checks, [hashlib.sha256(archive.read("release/" + n)).hexdigest() + "  " + n
                                          for n in sorted(expected)])

    def test_missing_required_file_fails_packaging(self):
        original = Path.read_bytes
        def missing(file):
            if file.name == "Parity_Service.php":
                raise FileNotFoundError("fixture missing")
            return original(file)
        with patch.object(Path, "read_bytes", missing):
            with self.assertRaises(FileNotFoundError):
                packager.payloads()

    def test_baseline_case_mismatch_fails_packaging(self):
        with tempfile.TemporaryDirectory() as directory:
            value = capture()
            value["testCases"][0]["terms"] = ["other"]
            baseline = Path(directory) / "baseline.json"
            baseline.write_text(json.dumps(value))
            with self.assertRaises(ValueError):
                packager.build(Path(directory) / "bad.zip", baseline)


if __name__ == "__main__":
    unittest.main()
