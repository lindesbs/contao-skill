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
  [ -s "$2/db.pid" ] || { echo "no running database in $2"; exit 0; }
  kill "$(cat "$2/db.pid")" && echo "database stopped, files remain in $2"
  exit ;;
up) [ $# -ge 3 ] || usage ;;
*) usage ;;
esac

bundle=$(cd "$2" && pwd) || exit 2
mkdir -p "$3" && work=$(cd "$3" && pwd) || exit 2
shift 3; [ $# -gt 0 ] || set -- 5.7 6.0
for c in composer jq mariadbd mariadb mariadb-install-db; do command -v $c >/dev/null || { echo "$c is missing"; exit 2; }; done
composer=$(command -v composer); name=$(jq -r .name "$bundle/composer.json")

# Socket paths are limited to about 100 characters, so it does not go into the workdir.
if ! { [ -s "$work/db.pid" ] && kill -0 "$(cat "$work/db.pid")" 2>/dev/null; }; then
  mktemp -d "${TMPDIR:-/tmp}/contao-db.XXXXXX" >"$work/db.sockdir"
  [ -d "$work/db" ] || mariadb-install-db --no-defaults --datadir="$work/db" --auth-root-authentication-method=normal --skip-test-db >"$work/db-install.log" 2>&1 \
    || { echo "FAILED database, see $work/db-install.log"; exit 1; }
  mariadbd --no-defaults --datadir="$work/db" --socket="$(cat "$work/db.sockdir")/s" --skip-networking --pid-file="$work/db.pid" >"$work/db.log" 2>&1 &
fi
sock="$(cat "$work/db.sockdir")/s"
sql() { mariadb --no-defaults --default-character-set=utf8mb4 -uroot -S "$sock" "$@"; }
for _ in $(seq 1 40); do sql -e 'select 1' >/dev/null 2>&1 && break; sleep 0.5; done
version=$(sql -Ne 'select version()') || { echo "FAILED database does not start, see $work/db.log"; exit 1; }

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
