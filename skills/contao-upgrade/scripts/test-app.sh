#!/usr/bin/env bash
# Sets up a throwaway installation with the bundle and its own MariaDB per Contao version.
# Usage: test-app.sh up <bundle> <workdir> [version ...]   (default: 5.7 6.0)
#        test-app.sh down <workdir>
# Environment: PHP=/path/to/php
set -u
usage() { sed -n '2,5p' "$0"; exit 2; }
export XDEBUG_MODE=off
php=${PHP:-php}

case "${1:-}" in
down)
  [ $# -eq 2 ] || usage
  dbdir=$(cat "$2/db.dir" 2>/dev/null)
  [ -s "$dbdir/pid" ] || { echo "no running database for $2"; exit 0; }
  kill "$(cat "$dbdir/pid")" && echo "database stopped, its files remain in $dbdir"
  exit ;;
up) [ $# -ge 3 ] || usage ;;
*) usage ;;
esac

bundle=$(cd "$2" && pwd) || exit 2
mkdir -p "$3" && work=$(cd "$3" && pwd) || exit 2
shift 3; [ $# -gt 0 ] || set -- 5.7 6.0
for c in composer jq mariadbd mariadb mariadb-install-db; do command -v $c >/dev/null || { echo "$c is missing"; exit 2; }; done
composer=$(command -v composer); name=$(jq -r .name "$bundle/composer.json")

# MariaDB lives in the temp directory: AppArmor on Ubuntu blocks it in most other places, and socket
# paths are limited to about 100 characters.
[ -d "$(cat "$work/db.dir" 2>/dev/null)" ] || mktemp -d "${TMPDIR:-/tmp}/contao-db.XXXXXX" >"$work/db.dir"
dbdir=$(cat "$work/db.dir")
sock="$dbdir/s"
if ! kill -0 "$(cat "$dbdir/pid" 2>/dev/null)" 2>/dev/null; then
  [ -d "$dbdir/data" ] || mariadb-install-db --no-defaults --datadir="$dbdir/data" --auth-root-authentication-method=normal --skip-test-db >"$dbdir/install.log" 2>&1 \
    || { echo "FAILED database, see $dbdir/install.log"; exit 1; }
  mariadbd --no-defaults --datadir="$dbdir/data" --socket="$sock" --skip-networking --pid-file="$dbdir/pid" >"$dbdir/server.log" 2>&1 &
fi
sql() { mariadb --no-defaults --default-character-set=utf8mb4 -uroot -S "$sock" "$@"; }
for _ in $(seq 1 40); do sql -e 'select 1' >/dev/null 2>&1 && break; sleep 0.5; done
version=$(sql -Ne 'select version()') || { echo "FAILED database does not start, see $dbdir/server.log"; exit 1; }

app() { # version
  local dir="$work/app-$1" db="contao_${1//./_}" log="$work/app-$1.log"
  mkdir -p "$dir" && cd "$dir" || return 1
  sql -e "create database if not exists $db character set utf8mb4"
  jq -n --arg v "~$1.0" --arg n "$name" --arg b "$bundle" '{name:"test/app",type:"project",
    require:{"contao/manager-bundle":$v,($n):"*@dev"},
    repositories:[{type:"path",url:$b,options:{symlink:true,versions:{($n):"99.0.x-dev"}}}],
    extra:{"public-dir":"public"},
    config:{"allow-plugins":{"contao-components/installer":true,"contao/manager-plugin":true,"php-http/discovery":false}}}' >composer.json
  printf 'APP_ENV=prod\nAPP_SECRET=for-tests-only\nDATABASE_URL="mysql://root@localhost/%s?unix_socket=%s&serverVersion=%s&charset=utf8mb4"\n' "$db" "$sock" "$version" >.env
  { "$php" "$composer" update --no-interaction --no-progress --no-scripts -q \
      && "$php" vendor/bin/contao-setup --no-interaction \
      && "$php" vendor/bin/contao-console contao:migrate --no-interaction --no-backup; } >"$log" 2>&1 \
    && echo "[$1] OK $dir" || { echo "[$1] FAILED, see $log"; return 1; }
}

pids=(); for v in "$@"; do ( app "$v" ) & pids+=($!); done
rc=0; for p in "${pids[@]}"; do wait "$p" || rc=1; done
echo "SQL: mariadb --no-defaults --default-character-set=utf8mb4 -uroot -S $sock contao_${1//./_}"
exit $rc
