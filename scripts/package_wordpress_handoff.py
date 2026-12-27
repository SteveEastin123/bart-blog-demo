"""Build a private, versioned WordPress handoff from a clean plugin and local data.

Build the plugin and data first. Close the package with a matching, independently
reviewable search capture after installation. Never replace an existing archive.
"""
import argparse
import gzip
import hashlib
import json
from pathlib import Path
import re
import shutil
import subprocess
from zipfile import ZipFile, ZIP_DEFLATED

import package_wordpress_tests

ROOT = Path(__file__).resolve().parents[1]
PLUGIN = "ehrman-blog-discovery"
SOURCE = ROOT / "wordpress-plugin" / PLUGIN
DATA = ("ehrman_post_search_index.json", "ehrman_post_topics.json",
        "ehrman_post_categories.json", "ehrman_post_subject_areas.json",
        "ehrman_post_embeddings.jsonl.gz")
GUIDE = ROOT / "docs/wordpress_developer_handoff_package.md"
DEVELOPER_PDF = "Ehrman-Blog-Developer-Guide.pdf"


def git(*args):
    return subprocess.check_output(["git", "-C", str(ROOT), *args], text=True).strip()


def digest(data):
    return hashlib.sha256(data).hexdigest()


def plugin_files():
    if git("status", "--porcelain", "--", f"wordpress-plugin/{PLUGIN}"):
        raise ValueError("Commit plugin changes before packaging.")
    files = {}
    for name in git("ls-files", "--", f"wordpress-plugin/{PLUGIN}").splitlines():
        path = ROOT / name
        rel = path.relative_to(SOURCE)
        if path.is_symlink() or any(p.startswith(".") for p in rel.parts):
            raise ValueError(f"Unexpected source: {name}")
        if rel.parts[0] in ("src", "templates", "assets", "docs") or rel.as_posix() in (
                PLUGIN + ".php", "readme.txt", "uninstall.php"):
            files[rel.as_posix()] = path.read_bytes()
    for required in (PLUGIN + ".php", "src/Core/Autoloader.php",
                     "docs/Ehrman-Blog-Publisher-Guide.html", "docs/Ehrman-Blog-Publisher-Guide.pdf"):
        if required not in files:
            raise ValueError(f"Missing runtime file: {required}")
    if not any(name.startswith("assets/vendor/pdfmake/") for name in files):
        raise ValueError("Missing local PDF export assets")
    return files


def copy(source, target):
    target.parent.mkdir(exist_ok=True, parents=True)
    shutil.copyfile(source, target)


def prepare(folder):
    from build_wordpress_developer_guide import build as build_guide

    files = plugin_files()
    version = re.search(rb"\* Version:\s+(\S+)", files[PLUGIN + ".php"])[1].decode()
    folder.mkdir(parents=True, exist_ok=False)
    with ZipFile(folder / (PLUGIN + ".zip"), "x", ZIP_DEFLATED) as archive:
        for name, data in sorted(files.items()):
            archive.writestr(f"{PLUGIN}/{name}", data)
    # Build from the same checkout as the runtime so Git's line-ending
    # conversion cannot change the delivered source relative to the plugin.
    with ZipFile(folder / "plugin-source.zip", "x", ZIP_DEFLATED) as archive:
        for name in git("ls-files", "--", f"wordpress-plugin/{PLUGIN}").splitlines():
            path = ROOT / name
            archive.write(path, path.relative_to(SOURCE.parent).as_posix())
    for name in DATA:
        copy(ROOT / "data/index" / name, folder / "ehrman-data" / name)
    copy(GUIDE, folder / "START-HERE.md")
    build_guide(folder / "START-HERE.md", folder / DEVELOPER_PDF, version)
    for ext in ("pdf", "html"):
        name = f"Ehrman-Blog-Publisher-Guide.{ext}"
        copy(SOURCE / "docs" / name, folder / "docs/user-guide" / name)
    posts = json.loads((folder / "ehrman-data" / DATA[0]).read_bytes())
    with gzip.open(folder / "ehrman-data" / DATA[-1], "rt", encoding="utf-8") as stream:
        header = json.loads(next(stream))
        vectors = sum(1 for line in stream if line.strip())
    if vectors != header["count"]:
        raise ValueError("Unexpected vector count")
    info = {"plugin": version, "sourceCommit": git("rev-parse", "HEAD"),
            "posts": len(posts), "newest": posts[0]["dateText"], "oldest": posts[-1]["dateText"],
            "vectors": vectors, "pluginFiles": {k: digest(v) for k, v in files.items()},
            "guideFiles": {n: digest((folder / n).read_bytes()) for n in ("START-HERE.md", DEVELOPER_PDF)}}
    (folder / "release.json").write_text(json.dumps(info, indent=2) + "\n", encoding="utf-8")
    print(version, len(files), "runtime files;", len(posts), "posts;", vectors, "vectors")


def finish(folder, reference, approved):
    info = json.loads((folder / "release.json").read_bytes())
    if info["sourceCommit"] != git("rev-parse", "HEAD"):
        raise ValueError("Source changed since preparation")
    package_wordpress_tests.check_plugin_isolation()
    actual = package_wordpress_tests.read_reference(reference, (ROOT / "developer-tests/cases/search.json").read_bytes())
    expected = {"data/index/" + name: digest((folder / "ehrman-data" / name).read_bytes()) for name in DATA[:4]}
    if expected != {r["path"]: r["sha256"] for r in actual["dataFingerprint"]["files"]}:
        raise ValueError("Search reference is for a different data set")
    with ZipFile(folder / (PLUGIN + ".zip")) as archive:
        hashes = {name.removeprefix(PLUGIN + "/"): digest(archive.read(name)) for name in archive.namelist()}
        if hashes != info["pluginFiles"]:
            raise ValueError("Runtime changed after preparation")
    if info["guideFiles"] != {n: digest((folder / n).read_bytes()) for n in ("START-HERE.md", DEVELOPER_PDF)}:
        raise ValueError("Developer guide changed after preparation")
    allowed = {"release.json", "plugin-source.zip", PLUGIN + ".zip", "START-HERE.md", DEVELOPER_PDF,
               "docs/user-guide/Ehrman-Blog-Publisher-Guide.pdf",
               "docs/user-guide/Ehrman-Blog-Publisher-Guide.html"}
    allowed.update("ehrman-data/" + name for name in DATA)
    if allowed != {p.relative_to(folder).as_posix() for p in folder.rglob("*") if p.is_file()}:
        raise ValueError("Unexpected or missing file in the handoff directory")
    info["searchReference"] = "approved" if approved else "candidate - review required before production"
    (folder / "release.json").write_text(json.dumps(info, indent=2) + "\n", encoding="utf-8")
    checks = "".join(f"{digest((folder / n).read_bytes())}  {n}\n" for n in sorted(allowed))
    (folder / "SHA256SUMS.txt").write_text(checks, encoding="ascii", newline="\n")
    output = folder.parent / (folder.name + ".zip")
    with ZipFile(output, "x", ZIP_DEFLATED) as archive:
        for name in sorted(allowed | {"SHA256SUMS.txt"}):
            archive.write(folder / name, folder.name + "/" + name)
    with ZipFile(output) as archive:
        if archive.testzip():
            raise ValueError("Failed archive verification")
    print(output, digest(output.read_bytes()))


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("folder", type=Path)
    parser.add_argument("--reference", type=Path, help="Seal previously prepared files with this capture")
    parser.add_argument("--approved", action="store_true", help="Only for an explicitly approved search reference")
    opts = parser.parse_args()
    if opts.reference:
        finish(opts.folder.resolve(), opts.reference, opts.approved)
    else:
        prepare(opts.folder.resolve())
