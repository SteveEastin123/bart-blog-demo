"""Map the demo checkout to the public layout shared by both handoff ZIPs."""
import subprocess

INSTALL_FOLDER = "ehrman-blog-search"
ENTRY_FILE = INSTALL_FOLDER + ".php"


def delivery_files(root):
    """Keep the demo's entry point in place; only its delivered filename changes."""
    paths = subprocess.check_output(["git", "ls-files", "--", "."], cwd=root, text=True).splitlines()
    if not paths:
        raise ValueError("No plugin source files found")
    files = {}
    for name in paths:
        target = ENTRY_FILE if name == root.name + ".php" else name
        if target in files:
            raise ValueError(f"Duplicate plugin path: {target}")
        files[target] = root / name
    return files
