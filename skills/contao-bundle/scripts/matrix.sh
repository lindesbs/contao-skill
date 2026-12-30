#!/usr/bin/env bash
# Installs copies of a bundle against several Contao versions and runs ECS, Rector and PHPStan,
# plus Twig-CS-Fixer and PHPUnit if the bundle has a config file for them.
# Usage: matrix.sh <bundle> <workdir> [version ...]   (default: 5.7 6.0)
# Environment: PHP=/path/to/php
set -u
[ $# -ge 2 ] || { sed -n '2,5p' "$0"; exit 2; }
bundle=$(cd "$1" && pwd -P) || exit 2
mkdir -p "$2" && work=$(cd "$2" && pwd -P) || exit 2
case "$work/" in "$bundle"/*) echo "the working directory must be outside the bundle"; exit 2 ;; esac
shift 2; [ $# -gt 0 ] || set -- 5.7 6.0
for c in composer rsync; do command -v $c >/dev/null || { echo "$c is missing"; exit 2; }; done
php=${PHP:-php}; composer=$(command -v composer)
# Old Contao versions have security advisories, Composer would refuse to install them
export XDEBUG_MODE=off COMPOSER_NO_SECURITY_BLOCKING=1

check() { # version
  local dir="$work/bundle-$1" rc=0 tool
  # The tools cache in the temp directory; with a shared one, parallel runs delete each other's files
  export TMPDIR="$work/tmp-$1"
  mkdir -p "$dir" "$TMPDIR"
  rsync -a --delete --exclude .git --exclude /vendor --exclude /composer.lock "$bundle/" "$dir/"
  cd "$dir" || return 1
  # Without the second check a composer command that is a shell script would pass: PHP only prints it
  { "$php" "$composer" update --no-interaction --no-progress --with "contao/core-bundle:~$1.0" && [ -f vendor/autoload.php ]; } >"$work/install-$1.log" 2>&1 \
    || { echo "[$1] FAILED install, see $work/install-$1.log"; return 1; }
  local tools=("ecs check --no-progress-bar" "rector process --dry-run --no-progress-bar" "phpstan analyse --no-progress --memory-limit=1G")
  if [ -f .twig-cs-fixer.php ] || [ -f .twig-cs-fixer.dist.php ]; then tools+=("twig-cs-fixer lint"); fi
  if [ -f phpunit.xml ] || [ -f phpunit.dist.xml ] || [ -f phpunit.xml.dist ]; then tools+=("phpunit"); fi
  for tool in "${tools[@]}"; do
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
