#!/usr/bin/env bash
# Installs copies of a bundle in several combinations of versions and runs the checks the bundle has a config file for:
# ECS, Rector, PHPStan, Deptrac, Twig-CS-Fixer and PHPUnit. Known vulnerabilities are always listed.
# Usage: matrix.sh [option ...] <bundle> <workdir> [Contao version ...]   (default: 5.7 6.0)
#   --php=8.3,8.4            versions (php8.3 or php83 in the PATH) or paths, default: $PHP or php
#   --symfony=7.4,8.2        default: the highest version that fits
#   --with=<package>:<constraint>   for every combination, can be repeated, e.g. --with=doctrine/dbal:^3.7
#   --lowest                 every combination once more with the lowest versions that fit, PHPUnit only
#   --jobs=2                 combinations at the same time, default: all
#   --legacy-compatibility   also install packages with known vulnerabilities, for old versions of Contao
# Results in <workdir>: results.json, one log per check, junit-*.xml. Exit code 1 if a check failed.
set -u
usage() { sed -n '2,12p' "$0"; exit 2; }
php_versions='' symfony_versions='' lowest='' jobs=0 with=()
export XDEBUG_MODE=off
while [ $# -gt 0 ]; do
  case "$1" in
    --php=?*) php_versions=${1#*=} ;;
    --symfony=?*) symfony_versions=${1#*=} ;;
    --with=?*:?*) with+=(--with "${1#*=}") ;;
    --lowest) lowest=1 ;;
    --jobs=[1-9]*) jobs=${1#*=} ;;
    --legacy-compatibility) export COMPOSER_NO_SECURITY_BLOCKING=1 ;;
    -*) echo "unknown option $1"; usage ;;
    *) break ;;
  esac
  shift
done
[ $# -ge 2 ] || usage
bundle=$(cd "$1" && pwd -P) || exit 2
mkdir -p "$2" && work=$(cd "$2" && pwd -P) || exit 2
case "$work/" in "$bundle"/*) echo "the working directory must be outside the bundle"; exit 2 ;; esac
shift 2; [ $# -gt 0 ] || set -- 5.7 6.0
for c in composer rsync; do command -v $c >/dev/null || { echo "$c is missing"; exit 2; }; done
composer=$(command -v composer)

find_php() { # version or path
  case "$1" in [0-9]*.[0-9]*) command -v "php$1" || command -v "php${1//./}" ;; *) command -v "$1" ;; esac
}

check() { # label contao php symfony lowest
  local label=$1 contao=$2 php=$3 symfony=$4 low=$5 dir="$work/bundle-$1" rc=0 tool name log
  local result="$work/result-$label.tsv" args=(${with[@]+"${with[@]}"} --with "contao/core-bundle:~$2.0")
  # Only the note is for people, the rest ends up in results.json
  say() { # status check note log
    printf '%s\t%s\t%s\t%s\n' "$1" "$2" "${3:-}" "${4:-}" >>"$result"
    echo "[$label] $1 $2${3:+, $3}${4:+$([ "$1" = OK ] || echo ", see $4")}"
    [ "$1" != FAILED ] || rc=1
  }
  printf 'contao\t%s\nlowest\t%s\n' "$contao" "$low" >"$result"
  # rsync deletes what is not in the bundle, so only touch directories of our own
  if [ -d "$dir" ] && [ ! -f "$dir/.contao-matrix" ]; then say FAILED install "$dir exists and is not from matrix.sh"; return 1; fi
  # The tools cache in the temp directory; with a shared one, parallel runs delete each other's files
  export TMPDIR="$work/tmp-$label"
  mkdir -p "$dir" "$TMPDIR" && touch "$dir/.contao-matrix"
  rsync -a --delete --exclude .git --exclude /vendor --exclude /composer.lock --exclude /.contao-matrix "$bundle/" "$dir/"
  cd "$dir" || return 1
  [ -z "$low" ] || args+=(--prefer-lowest --prefer-stable)

  log="$work/install-$label.log"
  # Without the second check a composer command that is a shell script would pass: PHP only prints it
  update() { "$php" "$composer" update --no-interaction --no-progress "${args[@]}" >>"$log" 2>&1 && [ -f vendor/autoload.php ]; }
  : >"$log"; update; local installed=$?
  if [ $installed = 0 ] && [ -n "$symfony" ]; then
    # Composer has no option for all Symfony components at once. Contracts and polyfills have other version numbers.
    while read -r name; do args+=(--with "$name:~$symfony.0"); done < <("$php" -r '
      foreach (json_decode(file_get_contents("vendor/composer/installed.json"))->packages as $p) {
          if (preg_match("~^symfony/(?!ux-)~", $p->name) && preg_match("/^v?[4-9]\.\d+\.\d+$/", $p->version) && !str_ends_with($p->name, "-bundle") || in_array($p->name, ["symfony/framework-bundle", "symfony/security-bundle", "symfony/twig-bundle"], true)) echo $p->name, "\n";
      }')
    : >"$log"; update; installed=$?
  fi
  if [ $installed != 0 ]; then
    if grep -qE 'contao/core-bundle\S* .*requires? php .*does not satisfy' "$log"; then say SKIPPED install "Contao $contao does not support this PHP version" "$log"
    elif [ -n "$symfony" ] && grep -qE 'contao/core-bundle\S* .*requires? symfony/.*temporary update constraint' "$log"; then say SKIPPED install "Contao $contao does not support Symfony $symfony" "$log"
    elif grep -qi 'security advisor' "$log"; then say FAILED install "known vulnerabilities, --legacy-compatibility installs them anyway" "$log"
    else say FAILED install "" "$log"; fi
    return $rc
  fi
  say OK install
  "$php" -r '
    printf("version\tphp\t%s\n", PHP_VERSION);
    foreach (json_decode(file_get_contents("vendor/composer/installed.json"))->packages as $p) {
        if (preg_match("~^(contao/|doctrine/(dbal|orm)$|symfony/(http-kernel|phpunit-bridge)$|twig/twig$|phpunit/phpunit$|phpstan/|rector/|deptrac/|vincentlanglet/)~", $p->name)) printf("version\t%s\t%s\n", $p->name, ltrim($p->version, "v"));
    }' >>"$result"

  "$php" "$composer" audit --no-interaction --abandoned=ignore >"$work/audit-$label.log" 2>&1
  case $? in
    0) say OK audit ;;
    1|3) say WARNING audit "known vulnerabilities in the installed packages" "$work/audit-$label.log" ;;
    *) say SKIPPED audit "no answer" "$work/audit-$label.log" ;;
  esac

  while IFS='|' read -r name tool files; do
    log="$work/$name-$label.log"
    # shellcheck disable=SC2086
    if [ -z "$(ls $files 2>/dev/null)" ]; then say SKIPPED "$name" "the bundle has no ${files%% *}"; continue; fi
    if [ -n "$low" ] && [ "$name" != phpunit ]; then say SKIPPED "$name" "not with the lowest versions"; continue; fi
    # shellcheck disable=SC2086
    if "$php" vendor/bin/$tool >"$log" 2>&1 </dev/null; then
      local skipped=0
      [ "$name" != phpunit ] || skipped=$(sed -n 's/.*skipped="\([0-9]*\)".*/\1/p' "$work/junit-$label.xml" | head -1)
      say OK "$name" "$([ "${skipped:-0}" = 0 ] || echo "$skipped tests skipped")" "$log"
    else say FAILED "$name" "" "$log"; fi
  done <<EOF
ecs|ecs check --no-progress-bar|ecs.php
rector|rector process --dry-run --no-progress-bar|rector.php
phpstan|phpstan analyse --no-progress --memory-limit=1G|phpstan.dist.neon phpstan.neon phpstan.neon.dist
deptrac|deptrac analyse --no-progress --no-cache|deptrac.yaml
twig-cs-fixer|twig-cs-fixer lint|.twig-cs-fixer.php .twig-cs-fixer.dist.php
phpunit|phpunit --log-junit $work/junit-$label.xml|phpunit.xml phpunit.dist.xml phpunit.xml.dist
EOF
  return $rc
}

cells=()
for contao in "$@"; do
  for p in $(echo "${php_versions:-${PHP:-php}}" | tr , ' '); do
    binary=$(find_php "$p") || { echo "PHP $p is missing"; exit 2; }
    for s in $(echo "${symfony_versions:--}" | tr , ' '); do
      for l in - ${lowest:+lowest}; do
        label=$contao
        [ -z "$php_versions" ] || label="$label-php$("$binary" -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;')"
        [ "$s" = - ] || label="$label-symfony$s"
        [ "$l" = - ] || label="$label-lowest"
        cells+=("$label|$contao|$binary|${s#-}|${l#-}")
      done
    done
  done
done

rm -f "$work"/result-*.tsv "$work/results.json"
pids=()
trap 'kill ${pids[@]+"${pids[@]}"} 2>/dev/null; exit 130' INT TERM
for cell in "${cells[@]}"; do
  while [ "$jobs" -gt 0 ] && [ "$(jobs -rp | wc -l)" -ge "$jobs" ]; do sleep 0.3; done
  IFS='|' read -r label contao binary s l <<<"$cell"
  ( check "$label" "$contao" "$binary" "$s" "$l" ) & pids+=($!)
done
rc=0; for p in "${pids[@]}"; do wait "$p" || rc=1; done

"$binary" -r '
  $cells = [];
  foreach (array_slice($argv, 2) as $label) {
      $cell = ["name" => $label, "contao" => null, "lowest" => false, "versions" => [], "checks" => []];
      foreach (file("$argv[1]/result-$label.tsv", FILE_IGNORE_NEW_LINES) as $line) {
          $f = explode("\t", $line);
          match ($f[0]) {
              "contao" => $cell["contao"] = $f[1],
              "lowest" => $cell["lowest"] = "" !== $f[1],
              "version" => $cell["versions"][$f[1]] = $f[2],
              default => $cell["checks"][] = ["name" => $f[1], "result" => strtolower($f[0]), "note" => $f[2], "log" => basename($f[3])],
          };
      }
      $cells[] = $cell;
  }
  file_put_contents("$argv[1]/results.json", json_encode($cells, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
' "$work" "${cells[@]%%|*}"
exit $rc
