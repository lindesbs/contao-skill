#!/usr/bin/env bash
# Installs copies of a bundle against several Contao versions and runs ECS, Rector and PHPStan.
# Usage: matrix.sh <bundle> <workdir> [version ...]   (default: 5.7 6.0)
# Environment: PHP=/path/to/php
set -u
[ $# -ge 2 ] || { sed -n '2,4p' "$0"; exit 2; }
bundle=$(cd "$1" && pwd) || exit 2
mkdir -p "$2" && work=$(cd "$2" && pwd) || exit 2
shift 2; [ $# -gt 0 ] || set -- 5.7 6.0
for c in composer rsync; do command -v $c >/dev/null || { echo "$c is missing"; exit 2; }; done
php=${PHP:-php}; composer=$(command -v composer)
export XDEBUG_MODE=off

check() { # version
  local dir="$work/bundle-$1" rc=0 tool
  mkdir -p "$dir"
  rsync -a --delete --exclude .git --exclude vendor --exclude composer.lock "$bundle/" "$dir/"
  cd "$dir" || return 1
  "$php" "$composer" update --no-interaction --no-progress -q --with "contao/core-bundle:~$1.0" >"$work/install-$1.log" 2>&1 \
    || { echo "[$1] FAILED install, see $work/install-$1.log"; return 1; }
  for tool in "ecs check --no-progress-bar" "rector process --dry-run --no-progress-bar" "phpstan analyse --no-progress --memory-limit=1G"; do
    local name=${tool%% *}
    # shellcheck disable=SC2086
    if "$php" vendor/bin/$tool >"$work/$name-$1.log" 2>&1; then echo "[$1] OK $name"
    else echo "[$1] FAILED $name, see $work/$name-$1.log"; rc=1; fi
  done
  return $rc
}

pids=(); for v in "$@"; do ( check "$v" ) & pids+=($!); done
rc=0; for p in "${pids[@]}"; do wait "$p" || rc=1; done
exit $rc
