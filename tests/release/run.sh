#!/usr/bin/env bash
# Builds small Git repositories with known changes, and checks what release.php and the release workflow make of them
set -euo pipefail
cd "$(dirname "$0")"
release=$PWD/../../skills/contao-release/scripts/release.php workflow=$PWD/../../skills/contao-release/assets/release.yml
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
export GIT_AUTHOR_NAME=Test GIT_AUTHOR_EMAIL=test@example.com GIT_COMMITTER_NAME=Test GIT_COMMITTER_EMAIL=test@example.com
export GIT_CONFIG_GLOBAL=/dev/null
out=$work/out

has() { grep -qF -- "$1" "$out" || { echo "line ${BASH_LINENO[0]}: missing: $1"; cat "$out"; exit 1; }; }
hasnt() { ! grep -qF -- "$1" "$out" || { echo "line ${BASH_LINENO[0]}: unexpected: $1"; cat "$out"; exit 1; }; }
# "! command" does not stop a script with set -e
fails() { if "$@"; then echo "line ${BASH_LINENO[0]}: must fail: $*"; cat "$out"; exit 1; fi; }
check() { php "$release" "$work/b" "$@" >"$out" 2>&1; }
commit() { git -C "$work/b" add -A && git -C "$work/b" commit -qm "$1"; }
edit() { sed -i.bak "$2" "$work/b/$1" && rm "$work/b/$1.bak"; }

# A new repository with a first version. Argument: its tag
start() {
  rm -rf "$work/b"; mkdir -p "$work/b/src"; git -C "$work/b" init -q
  cat >"$work/b/composer.json" <<'JSON'
{
    "name": "acme/note-bundle",
    "description": "Notes",
    "license": "MIT",
    "type": "contao-bundle",
    "require": { "php": "^8.3", "contao/core-bundle": "^5.7 || ^6.0" },
    "autoload": { "psr-4": { "Acme\\NoteBundle\\": "src/" } }
}
JSON
  cat >"$work/b/src/Note.php" <<'PHP'
<?php

namespace Acme\NoteBundle;

class Note
{
    public function __construct(private int $id)
    {
    }

    public function text(string $a): string
    {
        return $a;
    }

    public function title(): string
    {
        return '';
    }
}
PHP
  printf '# Notes\n\nContao 5.7 or 6.0, PHP 8.3\n' >"$work/b/README.md"
  printf '# Changelog\n\n## [Unreleased]\n\n- Something\n' >"$work/b/CHANGELOG.md"
  commit 'First version'
  [ $# -eq 0 ] || git -C "$work/b" tag "$1"
}

# The first release
start
fails check; has 'There is no release yet'; has 'note-bundle 1.0.0'; has 'Rename "Unreleased"'

# A correction, and the changelog in both ways of writing
start 1.2.3
edit src/Note.php "s/return \$a;/return trim(\$a);/"
printf '# Changelog\n\n## [1.2.4] - 2026-12-31\n\n### Fixed\n\n- Blanks are gone\n\n## 1.2.3\n\n- Old\n\n[1.2.4]: https://example.com\n' >"$work/b/CHANGELOG.md"
commit 'Remove blanks'
check; has 'at least **1.2.4** (patch)'; has 'No check failed'; has '| Changelog | ok |'; has '| 1.x | ^5.7 \|\| ^6.0 | ^8.3 |'; has 'Remove blanks'
fails check 1.2.3; has '1.2.3 already exists'
fails check 1.2.2; has '| Version number | **failed** |'
fails check 1.5; has 'is not a version'

# Something new
edit src/Note.php 's/^}$/    public function author(): string\n    {\n        return "";\n    }\n}/'
commit 'Add the author'
fails check 1.2.4; has 'The changes need at least 1.3.0'; has 'method Acme\NoteBundle\Note::author'

# An optional parameter and a constructor are for a human to judge, a new type breaks
edit src/Note.php 's/int $id/int $id, private int $pid/; s/text(string $a)/text(string $a, string $b = "")/'
commit 'Extend'
fails check; has 'at least **1.3.0** (minor)'; has 'Note::__construct changed'; has 'Note::text changed'
edit src/Note.php 's/text(string $a, string $b = "")/text(int $a)/'
commit 'Other type'
fails check; has 'at least **2.0.0** (major)'; has 'Write a section "2.0.0" in UPGRADE.md'
edit CHANGELOG.md 's/1\.2\.4\]/2.0.0-RC1]/'; printf '## 2.0.0-RC1\n\nPass a number.\n' >"$work/b/UPGRADE.md"; commit 'Notes'
check 2.0.0-RC1; has '| Upgrade notes | ok |'

# 0.x: a break needs the second number, everything else the third. The prefix of the tags stays
start v0.4.1
edit src/Note.php 's/title()/name()/'; commit 'Rename'
fails check; has 'at least **0.5.0** (major)'; has 'Tag: `v0.5.0`'; has '| 0.5.x |'; has '| 0.4.x |'

# An old tag with two numbers
start v0.1
edit README.md 's/Notes/Note/'; commit 'Text'
fails check; has 'at least **0.1.1** (patch)'; has 'Last release: v0.1,'

# Requirements: a dropped version breaks, one more is new
start 1.0.0
edit composer.json 's/\^5.7 || \^6.0/^6.0/'; commit 'Drop 5.7'
fails check; has '2.0.0'; has '`^5.7 || ^6.0` is now `^6.0`'
start 1.0.0
edit composer.json 's/ || ^6.0 / /; s/"\^5.7 || \^6.0"/"^5.7 || ^6.0 || ^7.0"/'; commit 'Allow 7'
fails check; has 'at least **1.1.0** (minor)'; has 'Not mentioned: 7.0'
start 1.0.0
commit() { git -C "$work/b" add -A && git -C "$work/b" commit -qm "$1" ${2:+-m "$2"}; }
edit README.md 's/Notes/Note/'; commit 'fix: other result' 'BREAKING CHANGE: the text is trimmed'
fails check; has 'at least **2.0.0**'

# What is delivered
start 1.0.0
mkdir -p "$work/b/public" "$work/b/tests" "$work/b/contao/dca"
echo '/public/' >"$work/b/.gitignore"; echo x >"$work/b/public/a.js"; echo x >"$work/b/tests/a.php"
echo '<?php' >"$work/b/contao/dca/tl_a.php"; echo '/contao export-ignore' >"$work/b/.gitattributes"
edit composer.json 's/"src\/"/"lib\/"/; s/"\^8.3"/"^8.3", "acme\/other": "dev-main"/'
commit 'Break the package'; echo x >"$work/b/new"
fails check
has 'Only on this computer: public/'; has 'Not in the package: contao/dca/tl_a.php'; has 'Missing: lib/'; has 'export-ignore: tests'
has 'Nobody can install it with acme/other'; has '1 changed or new files'

# Results of matrix.sh
start 1.0.0
results() { printf '[{"name":"5.7","versions":{"contao/core-bundle":"5.7.20"},"checks":[{"name":"%s","result":"%s","note":"","log":""}]}]' "$1" "$2" >"$work/results.json"; }
results phpunit failed; fails check --results="$work/results.json"; has 'phpunit in 5.7'; has 'No result for Contao 6.0'
results phpunit ok; fails check --results="$work/results.json"; has '| Tests | ok |'; hasnt 'No unit test ran'
touch -t 202001010000 "$work/results.json"; fails check --results="$work/results.json"; has 'older than the last commit'

# Nothing was changed, and nothing is left behind
[ "$(git -C "$work/b" tag)" = 1.0.0 ] && [ -z "$(git -C "$work/b" status --porcelain)" ]
[ -z "$(find "${TMPDIR:-/tmp}" -maxdepth 1 -name 'contao-release-*' -user "$(id -un)")" ]

# The step of the workflow that reads the notes
python3 -c '
import sys, yaml
steps = yaml.safe_load(open(sys.argv[1]))["jobs"]["prepare"]["steps"]
print(next(s["run"] for s in steps if "run" in s))' "$workflow" >"$work/notes.sh"
notes() { (cd "$work/b" && VERSION=$1 bash -e "$work/notes.sh") >"$out" 2>&1; }
printf '# Changelog\n\n## [Unreleased]\n\n## [1.10.0] - 2026-12-31\n\n### Added\n\n- Ten\n\n## v1.1.0\n\n- One\n\n[1.10.0]: https://example.com\n' >"$work/b/CHANGELOG.md"
notes 1.10.0; has '- Ten'; has '### Added'; hasnt '- One'; hasnt https
notes v1.1.0; has '- One'; hasnt '- Ten'
fails notes 1.0.0; has 'already exists'
fails notes 1.1.1; has 'says nothing about 1.1.1'
# shellcheck disable=SC2016
fails notes '$(id)'; has 'is not a version'
echo OK
