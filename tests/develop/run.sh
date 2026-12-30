#!/usr/bin/env bash
# Tries the examples in the installations that test-app.sh has set up. Usage: run.sh <workdir> <bundle>
# Needs ACME_BRANCH_API_TOKEN=secret, and public/branch-filter.js has to be built.
set -euo pipefail
here=$(cd "$(dirname "$0")" && pwd); work=$(cd "$1" && pwd); bundle=$(cd "$2" && pwd)

app() { # version
  local dir="$work/app-$1" rc=0
  console() { php "$dir/vendor/bin/contao-console" --no-ansi "$@"; }
  sql() { console dbal:run-sql "$1"; }

  # Commands, and the checks of what they imported
  console acme-branch:import "$here/branches.csv" | grep -F '2 new branches.'
  console acme-branch:import "$here/branches.csv" | grep -F '0 new branches.'
  FILTER_HTML="$work/filter-$1.html" php "$here/../../skills/contao-develop/scripts/probe.php" "$dir" "$bundle" "$here/checks.php" || rc=1
  console acme-branch:list | grep -F 'Bad Homburg'

  # Cron job and message
  mkdir -p "$dir/var/acme_branch"
  echo 'Cron;Bremen' >"$dir/var/acme_branch/import.csv"
  console contao:cron --force 'Acme\BranchBundle\Cron\ImportBranchesCron'
  console messenger:consume contao_prio_low --time-limit=10
  sql "SELECT alias FROM tl_acme_branch WHERE city = 'Bremen'" | grep -F cron
  [ -z "$(ls "$dir/var/acme_branch")" ]

  # Migrations, from a table as version 1 had it
  sql "ALTER TABLE tl_acme_branch CHANGE city town VARCHAR(255) DEFAULT '' NOT NULL"
  sql "UPDATE tl_acme_branch SET alias = '' WHERE town IN ('Bremen', 'Berlin')"
  console contao:migrate --no-interaction --no-backup --with-deletes | grep -F 'Generated 2 aliases for branches.'
  sql "SELECT CONCAT(alias, '|', city) AS result FROM tl_acme_branch" | grep -F 'mitte|Berlin'
  console contao:migrate --no-interaction --no-backup --with-deletes --dry-run | tee "$work/migrate-$1.log"
  if grep -iE 'acme|alias' "$work/migrate-$1.log"; then exit 1; fi

  # The search field in a browser
  { cat "$work/filter-$1.html"; echo "<script src=\"file://$bundle/public/branch-filter.js\"></script>"; cat "$here/filter.html"; } >"$work/page-$1.html"
  google-chrome --headless --no-sandbox --disable-gpu --virtual-time-budget=3000 --dump-dom "file://$work/page-$1.html" 2>/dev/null | grep -F 'data-visible="Altona"'
  return $rc
}

pids=()
for v in 5.7 6.0; do ( app "$v" ) >"$work/examples-$v.log" 2>&1 & pids+=($!); done
rc=0; for p in "${pids[@]}"; do wait "$p" || rc=1; done
for v in 5.7 6.0; do echo "== $v"; cat "$work/examples-$v.log"; done
exit $rc
