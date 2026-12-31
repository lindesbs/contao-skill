#!/usr/bin/env bash
# Reviews a bundle with planted problems and the same things done right. After an intended change: run.sh --update
set -eu
cd "$(dirname "$0")"
review=../../skills/contao-review/scripts/review.php work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
php $review bundle >"$work/findings.json"
jq -r '.findings[] | "\(.kind) \(.severity) \(.status) \(.rule) \(.title): \([.locations[] | "\(.file):\(.line)"] | join(", "))"' "$work/findings.json" >"$work/list.txt"
[ "${1:-}" = --update ] && cp "$work/list.txt" expected.txt
diff expected.txt "$work/list.txt"

# The report never shows the value of a password, and keeps candidates apart from confirmed findings
if grep -q sk4f9a8b7c "$work/findings.json"; then echo "the key is in the report"; exit 1; fi
php $review --markdown "$work/findings.json" >"$work/report.md"
grep -qF '## Not checked yet' "$work/report.md" || { echo "the candidates are missing"; exit 1; }
jq '.findings |= map(.status = "confirmed")' "$work/findings.json" >"$work/confirmed.json"
php $review --markdown "$work/confirmed.json" >"$work/report.md"
if grep -qF '## Not checked yet' "$work/report.md"; then echo "all findings are confirmed"; exit 1; fi
grep -qF 'src/Repository/NoteRepository.php:21' "$work/report.md" || { echo "the critical finding is missing"; exit 1; }

# What only Contao 6 lacks is no error in a bundle for Contao 5
php $review bundle --contao=5.7 | jq -e '[.findings[] | select(.title | contains("child_record_callback"))][0].kind == "recommendation"' >/dev/null \
  || { echo "child_record_callback must be a recommendation for 5.7"; exit 1; }

# A report with a missing or unknown value is refused
jq '.findings[0].severity = "bad"' "$work/findings.json" >"$work/bad.json"
if php $review --markdown "$work/bad.json" >/dev/null 2>&1; then echo "an unknown severity must be refused"; exit 1; fi
echo OK
