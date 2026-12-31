#!/usr/bin/env python3
"""Writes the examples of skills/contao-develop/references/components/ into a bundle, so that the usual tools can check them.

Usage: extract.py <bundle>   (package acme/branch-bundle, created with --profile=api,content-element)

A code block belongs to the bundle if the line above it is only a path: `src/Foo.php`:
A block without "<?php" and every block for a YAML file is added to the end of the file.
"""
import json
import re
import sys
from pathlib import Path

GUIDES = Path(__file__).resolve().parents[2] / "skills/contao-develop/references/components"
# The first ones create files that others add something to
FIRST = ["services.md", "translations.md", "content-elements.md", "frontend-modules.md"]
PARTS = ["Minimal", "Complete", "Mistakes", "Security", "Tests", "Versions", "Sources"]

bundle = Path(sys.argv[1])
composer = json.loads((bundle / "composer.json").read_text("utf-8"))
assert composer["name"] == "acme/branch-bundle", "wrong bundle"
names = FIRST + sorted(p.name for p in GUIDES.glob("*.md") if p.name not in FIRST)
count = 0

for name in names:
    text = (GUIDES / name).read_text("utf-8")
    assert re.findall(r"^## (.+)$", text, re.M) == PARTS, f"{name}: the parts must be {PARTS}"
    assert text.count("\n```") % 2 == 0, f"{name}: a code block is not closed"

    for command in re.findall(r"^composer require (.+)$", text, re.M):
        for package in re.findall(r'"([^":]+):([^"]+)"', command):
            composer["require"].setdefault(*package)

    for path, code in re.findall(r"^`([^`\n]+)`:\n\n```\w+\n(.*?)^```$", text, re.M | re.S):
        file = bundle / path
        assert ".." not in Path(path).parts and not Path(path).is_absolute(), f"{name}: {path}"
        exists = file.exists()
        appends = path.endswith(".yaml") or path.endswith(".php") and not code.startswith("<?php")
        assert appends or not exists, f"{name}: {path} already exists"
        file.parent.mkdir(parents=True, exist_ok=True)
        with file.open("a", encoding="utf-8") as handle:
            if appends:
                handle.write("\n" if exists else "<?php\n\n")
            handle.write(code)
        count += 1

composer["require"] = dict(sorted(composer["require"].items(), key=lambda p: ("/" in p[0], p[0])))
(bundle / "composer.json").write_text(json.dumps(composer, indent=4, ensure_ascii=False) + "\n", "utf-8")
print(f"{count} examples from {len(names)} guides")
