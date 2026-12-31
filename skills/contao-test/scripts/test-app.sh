#!/usr/bin/env bash
# Sets up a throwaway installation with the bundle and its own MariaDB per Contao version.
# Usage: test-app.sh up [--legacy-compatibility] <bundle> <workdir> [version ...]   (default: 5.7 6.0)
#        test-app.sh down <workdir>
# --legacy-compatibility also installs packages with known vulnerabilities, for old versions of Contao.
# Environment: PHP=/path/to/php
set -u
usage() { sed -n '2,6p' "$0"; exit 2; }
# As root Composer turns off plugins, but Contao needs its manager plugin.
export XDEBUG_MODE=off COMPOSER_ALLOW_SUPERUSER=1
php=${PHP:-php}
# After a crash the pid file stays and its number may belong to another process by now
running() { [ -s "$1/pid" ] && ps -ww -p "$(cat "$1/pid")" -o command= | grep -qF -- "--datadir=$1/data"; }

if [ "${1:-} ${2:-}" = "up --legacy-compatibility" ]; then
  export COMPOSER_NO_SECURITY_BLOCKING=1
  shift 2; set -- up "$@"
fi
case "${1:-}" in
down)
  [ $# -eq 2 ] || usage
  dbdir=$(cat "$2/db.dir" 2>/dev/null) && [ -d "$dbdir" ] || { echo "no database for $2"; exit; }
  [ "$(cat "$dbdir/owner" 2>/dev/null)" = "$(cd "$2" && pwd -P)" ] || { echo "$dbdir does not belong to $2, delete it yourself"; exit 1; }
  if running "$dbdir"; then
    kill "$(cat "$dbdir/pid")"
    for _ in $(seq 1 100); do running "$dbdir" || break; sleep 0.2; done
    running "$dbdir" && { echo "FAILED database does not stop, see $dbdir/server.log"; exit 1; }
  fi
  case "$dbdir" in */contao-db.*) rm -rf "$dbdir" "$2/db.dir" && echo "database stopped and deleted" ;; *) echo "no database for $2" ;; esac
  exit ;;
up) [ $# -ge 3 ] || usage ;;
*) usage ;;
esac

bundle=$(cd "$2" && pwd -P) || exit 2
mkdir -p "$3" && work=$(cd "$3" && pwd -P) || exit 2
case "$work/" in "$bundle"/*) echo "the working directory must be outside the bundle"; exit 2 ;; esac
shift 3; [ $# -gt 0 ] || set -- 5.7 6.0
for c in composer jq ps mariadbd mariadb mariadb-install-db; do command -v $c >/dev/null || { echo "$c is missing"; exit 2; }; done
composer=$(command -v composer); name=$(jq -r .name "$bundle/composer.json")

# MariaDB lives in the temp directory: AppArmor on Ubuntu blocks it in most other places, and socket
# paths are limited to about 100 characters.
[ -d "$(cat "$work/db.dir" 2>/dev/null)" ] || mktemp -d "${TMPDIR:-/tmp}/contao-db.XXXXXX" >"$work/db.dir"
dbdir=$(cat "$work/db.dir")
# down only deletes what belongs to this working directory
echo "$work" >"$dbdir/owner"
sock="$dbdir/s"
if ! running "$dbdir"; then
  # MariaDB deletes the temporary tables of other servers when it starts, so it needs its own tmpdir.
  # It only runs as root if told so.
  opts=(--no-defaults --tmpdir="$dbdir" --user="$(id -un)")
  # Set up under another name, so that an aborted setup does not look complete
  [ -d "$dbdir/data" ] || { new=$(mktemp -d "$dbdir/new.XXXXXX") \
      && mariadb-install-db "${opts[@]}" --datadir="$new" --auth-root-authentication-method=normal --skip-test-db >"$dbdir/install.log" 2>&1 \
      && mv "$new" "$dbdir/data"; } \
    || { echo "FAILED database, see $dbdir/install.log"; exit 1; }
  mariadbd "${opts[@]}" --datadir="$dbdir/data" --socket="$sock" --skip-networking --pid-file="$dbdir/pid" >"$dbdir/server.log" 2>&1 &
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
  { "$php" "$composer" update --no-interaction --no-progress --no-scripts \
      && "$php" vendor/bin/contao-setup --no-interaction \
      && "$php" vendor/bin/contao-console contao:migrate --no-interaction --no-backup; } >"$log" 2>&1 \
    || { echo "[$1] FAILED, see $log"; grep -qi 'security advisor' "$log" && echo "[$1] --legacy-compatibility installs packages with known vulnerabilities"; return 1; }
  echo "[$1] OK $dir"
  "$php" "$composer" audit --no-interaction --abandoned=ignore >"$work/audit-app-$1.log" 2>&1
  case $? in 1|3) echo "[$1] WARNING known vulnerabilities in the installed packages, see $work/audit-app-$1.log" ;; esac
}

pids=(); for v in "$@"; do ( app "$v" ) & pids+=($!); done
rc=0; for p in "${pids[@]}"; do wait "$p" || rc=1; done
echo "SQL: mariadb --no-defaults --default-character-set=utf8mb4 -uroot -S $sock contao_${1//./_}"
exit $rc
