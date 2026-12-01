#!/usr/bin/env python3
"""Fail when a release would omit files the Fleetbase registry serves.

`flb build` (Fleetbase CLI 2) makes two archives. The engine archive is
`npm pack`, which must hold the console package. The api archive is what
`composer require` installs from the registry's Composer repository. It holds
composer.json, the top-level folders its `autoload` maps point at, and the
README, LICENSE and CHANGELOG at the root, and nothing else, so a file the
PHP package reads from outside those folders is missing after an install.
`api_archive_paths` follows the CLI's `collectApiFiles` rules.
"""

import json
import subprocess
import sys
from pathlib import Path

REQUIRED = (
    "package.json",
    "extension.json",
    "translations/en-us.yaml",
)

# The PHP package, as `composer require` finds it in the api archive.
API_REQUIRED = (
    "composer.json",
    "server/src/Providers/QuickbooksServiceProvider.php",
    "server/src/routes.php",
    "server/src/Auth/Schemas/Quickbooks.php",
    "server/config/quickbooks.php",
    # Support/Translation.php reads these from the package root.
    "translations/en-us.yaml",
)

API_REQUIRED_PREFIXES = ("server/migrations/",)

ALWAYS_EXCLUDED = {
    ".git",
    ".github",
    "node_modules",
    "vendor",
    "server_vendor",
    ".fleetbase",
    "dist",
    "tmp",
}
DOC_FILES = ("readme", "license", "licence", "changelog", "copying")


def pack_paths() -> list[str]:
    result = subprocess.run(
        ["npm", "pack", "--dry-run", "--json", "--ignore-scripts"],
        check=False,
        capture_output=True,
        text=True,
    )
    if result.returncode != 0:
        sys.stderr.write(result.stderr)
        sys.exit(result.returncode)

    raw = result.stdout
    start = raw.find("[")
    if start < 0:
        sys.stderr.write(result.stderr)
        sys.stderr.write("npm pack did not return a JSON file list\n")
        sys.exit(1)

    try:
        packed = json.loads(raw[start:])
    except json.JSONDecodeError as exc:
        sys.stderr.write(f"npm pack JSON: {exc}\n")
        sys.exit(1)

    files = packed[0].get("files", []) if packed else []
    return [item["path"] for item in files if isinstance(item, dict) and "path" in item]


def strip_dot_slash(path):
    """Drop a leading ./ the way the CLI normalises an autoload path."""
    path = str(path)
    return path[2:] if path.startswith("./") else path


def autoload_roots(autoload):
    """Top-level paths the autoload maps reference, as the CLI's `composerPaths`."""
    roots = set()
    values = []
    for kind in ("psr-4", "psr-0"):
        values += list(autoload.get(kind, {}).values())
    values += [autoload.get("classmap", []), autoload.get("files", [])]
    for value in values:
        for item in value if isinstance(value, list) else [value]:
            top = strip_dot_slash(item).split("/")[0]
            if top not in ("", ".", ".."):
                roots.add(top)
    return roots


def api_archive_paths(composer):
    """Files the CLI puts in the api archive, relative to the package root."""
    roots = autoload_roots(composer.get("autoload", {})) | {"composer.json"}
    dev_paths = {
        strip_dot_slash(path).rstrip("/")
        for value in composer.get("autoload-dev", {}).get("psr-4", {}).values()
        for path in (value if isinstance(value, list) else [value])
    }
    for entry in Path(".").iterdir():
        if entry.is_file() and entry.name.lower().split(".")[0] in DOC_FILES:
            roots.add(entry.name)

    paths = []
    for root in sorted(roots):
        start = Path(root)
        if not start.exists():
            continue
        for found in [start, *start.rglob("*")] if start.is_dir() else [start]:
            relative = found.as_posix()
            parts = set(relative.split("/"))
            in_dev = any(relative == dev or relative.startswith(dev + "/") for dev in dev_paths)
            if not found.is_file() or found.is_symlink() or parts & ALWAYS_EXCLUDED or in_dev:
                continue
            paths.append(relative)
    return paths


def main() -> None:
    paths = pack_paths()
    missing = [name for name in REQUIRED if name not in paths]

    if missing:
        print("npm pack is missing Fleetbase registry files:", file=sys.stderr)
        for name in missing:
            print(f"  {name}", file=sys.stderr)
        sys.exit(1)

    composer = json.loads(Path("composer.json").read_text(encoding="utf-8"))
    api_paths = api_archive_paths(composer)
    api_missing = [name for name in API_REQUIRED if name not in api_paths]
    for prefix in API_REQUIRED_PREFIXES:
        if not any(path.startswith(prefix) for path in api_paths):
            api_missing.append(prefix)
    if any(path.startswith("server/tests/") for path in api_paths):
        api_missing.append("server/tests/ must stay out of the api archive")
    if api_missing:
        print("the api archive would be missing files the PHP package reads:", file=sys.stderr)
        for name in api_missing:
            print(f"  {name}", file=sys.stderr)
        sys.exit(1)

    package = json.loads(Path("package.json").read_text(encoding="utf-8"))
    if composer.get("name") != "unchartedwaters/quickbooks-api":
        print("composer.json name must be unchartedwaters/quickbooks-api", file=sys.stderr)
        sys.exit(1)
    if package.get("name") != "@unchartedwaters/fleetbase-quickbooks":
        print("package.json name must be @unchartedwaters/fleetbase-quickbooks", file=sys.stderr)
        sys.exit(1)

    print(f"engine tarball includes {len(paths)} files, api archive {len(api_paths)}")


if __name__ == "__main__":
    main()
