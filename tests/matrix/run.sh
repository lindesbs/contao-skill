#!/usr/bin/env bash
# Runs matrix.sh and the safety checks of test-app.sh with a stand-in for Composer, without network and database
set -eu
cd "$(dirname "$0")"
scripts=$PWD/../../skills/contao-upgrade/scripts work=$(cd "$(mktemp -d)" && pwd -P)
trap 'rm -rf "$work"' EXIT
chmod +x bin/composer
export PATH="$PWD/bin:$PATH"
matrix() { "$scripts/matrix.sh" "$@" >"$work/out" 2>&1; }
has() { grep -qF -- "$1" "${2:-$work/out}" || { echo "missing: $1"; cat "${2:-$work/out}"; exit 1; }; }
hasnt() { ! grep -qF -- "$1" "${2:-$work/out}" || { echo "unexpected: $1"; exit 1; }; }

# Failed, skipped and passed checks
if matrix --lowest --jobs=1 --with=doctrine/dbal:^3.7 bundle "$work/a" 5.7; then echo "a failed check must give exit code 1"; exit 1; fi
has '[5.7] OK ecs'; has '[5.7] FAILED rector, see'; has '[5.7] SKIPPED phpstan, the bundle has no phpstan.dist.neon'
has '[5.7] OK phpunit, 2 tests skipped'; has '[5.7-lowest] SKIPPED ecs, not with the lowest versions'
has '--with doctrine/dbal:^3.7 --with contao/core-bundle:~5.7.0 --prefer-lowest' "$work/a/bundle-5.7-lowest/calls.log"
php -r '
  $r = json_decode(file_get_contents($argv[1]), true);
  $c = array_column($r[0]["checks"], "result", "name");
  exit(2 === count($r) && !$r[0]["lowest"] && $r[1]["lowest"] && "5.7.20" === $r[0]["versions"]["contao/core-bundle"]
    && "failed" === $c["rector"] && "ok" === $c["phpunit"] && "skipped" === $c["phpstan"] ? 0 : 1);
' "$work/a/results.json" || { echo "wrong results.json"; cat "$work/a/results.json"; exit 1; }
[ -f "$work/a/junit-5.7.xml" ]

# Symfony: components and its own bundles, no contracts, polyfills or other bundles
matrix --symfony=7.4,2.0 bundle "$work/b" 5.7 || true
calls=$work/b/bundle-5.7-symfony7.4/calls.log
has 'symfony/console:~7.4.0' "$calls"; has 'symfony/framework-bundle:~7.4.0' "$calls"
hasnt contracts "$calls"; hasnt polyfill "$calls"; hasnt monolog "$calls"
has '[5.7-symfony2.0] SKIPPED install, Contao 5.7 does not support Symfony 2.0'

# Vulnerable packages are only installed on request, and reported even then
if matrix bundle "$work/c" 9.9; then echo "a blocked installation must fail"; exit 1; fi
has 'FAILED install, known vulnerabilities, --legacy-compatibility installs them anyway'
matrix --legacy-compatibility bundle "$work/c" 9.9 || true
has '[9.9] OK install'; has '[9.9] WARNING audit, known vulnerabilities in the installed packages'
matrix bundle "$work/c" 1.0; has 'SKIPPED install, Contao 1.0 does not support this PHP version'

# A directory of the user with the same name stays as it is
mkdir -p "$work/d/bundle-5.7"; echo mine >"$work/d/bundle-5.7/file"
if matrix bundle "$work/d" 5.7; then exit 1; fi
has 'exists and is not from matrix.sh'; [ "$(cat "$work/d/bundle-5.7/file")" = mine ]

# test-app.sh down only deletes a database directory of its own
mkdir -p "$work/e" "$work/contao-db.other"; echo "$work/contao-db.other" >"$work/e/db.dir"
if "$scripts/test-app.sh" down "$work/e" >"$work/out"; then exit 1; fi
has 'does not belong to'; [ -d "$work/contao-db.other" ]
echo "$work/e" >"$work/contao-db.other/owner"
"$scripts/test-app.sh" down "$work/e" >"$work/out"; [ ! -e "$work/contao-db.other" ]
"$scripts/test-app.sh" down "$work/e" | grep -qF 'no database'
echo OK
