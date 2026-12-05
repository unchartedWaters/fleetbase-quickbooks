#!/usr/bin/env python3
"""Fail when a colour in the engine stylesheet is missing from docs/design-tokens.json."""

import json
import re
import sys
from pathlib import Path

CSS = Path("addon/styles/quickbooks-engine.css")
TOKENS = Path("docs/design-tokens.json")
# shortcut: hex colours only; rgb(), hsl() and named colours pass unchecked. Add them if the stylesheet starts using them.
HEX = re.compile(r"#(?:[0-9a-fA-F]{8}|[0-9a-fA-F]{6}|[0-9a-fA-F]{4}|[0-9a-fA-F]{3})\b")


def normalize(value: str) -> str:
    value = value.lower()
    if len(value) in (4, 5):
        value = "#" + "".join(c * 2 for c in value[1:])
    return value


def token_colors() -> set[str]:
    try:
        data = json.loads(TOKENS.read_text(encoding="utf-8"))
        tokens = data["color"]["tokens"]
    except (OSError, json.JSONDecodeError, KeyError, TypeError) as exc:
        print(f"{TOKENS}: {exc}", file=sys.stderr)
        sys.exit(1)

    colors = set()
    for token in tokens:
        value = token.get("value")
        values = value.values() if isinstance(value, dict) else [value]
        colors.update(normalize(v) for v in values if isinstance(v, str) and HEX.fullmatch(v))
    return colors


def main() -> None:
    known = token_colors()
    missing = []
    for number, line in enumerate(CSS.read_text(encoding="utf-8").splitlines(), 1):
        for match in HEX.findall(line):
            if normalize(match) not in known:
                missing.append(f"{CSS}:{number}: {match}")

    if missing:
        print("Colours in the engine stylesheet that docs/design-tokens.json does not define.", file=sys.stderr)
        print("Add a token for each (see docs/DESIGN.md), or use an existing one:", file=sys.stderr)
        print("\n".join(missing), file=sys.stderr)
        sys.exit(1)
    print(f"{CSS}: every colour is a design token")


if __name__ == "__main__":
    main()
