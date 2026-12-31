#!/usr/bin/env bash
# Compares two states of a small bundle. After an intended change of the output: run.sh --update
set -u
cd "$(dirname "$0")" || exit 2
surface=../../skills/contao-upgrade/scripts/surface.php
out=$(php $surface old new 2>&1); code=$?
[ "${1:-}" = --update ] && printf '%s\n' "$out" > expected.txt
diff expected.txt <(printf '%s\n' "$out") || exit 1
[ $code -eq 1 ] || { echo "gone entries must give exit code 1, not $code"; exit 1; }
php $surface new new >/dev/null || { echo "no change must give exit code 0"; exit 1; }
echo "OK"
