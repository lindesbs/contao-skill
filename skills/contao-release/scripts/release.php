<?php

/*
 * Checks whether a bundle is ready for a release, and which version number the changes need.
 *
 * Usage: php release.php <bundle> [<version>] [--results=<results.json of matrix.sh>]
 *
 * Prints a report in Markdown. Exit code 1 if something has to be done before the release. It changes nothing: no commit,
 * no tag, no push. What it compares is the committed state, as Composer would deliver it, with the last tag. It finds what
 * surface.php finds. Whether a method does something else than before is for you to judge.
 */

declare(strict_types=1);

const VERSION = '/^v?(\d+)\.(\d+)\.(\d+)(?:-(?:alpha|beta|RC)\.?\d+)?$/';
// Old tags may have only two numbers, Composer reads 0.1 as 0.1.0
const TAG = '/^v?(\d+)\.(\d+)(?:\.(\d+))?(?:-(?:alpha|beta|RC)\.?\d+)?$/';
const LEVELS = ['patch', 'minor', 'major'];

function fail(string $message): never
{
    fwrite(STDERR, "$message\n");
    exit(2);
}

/** @return array{int, string} */
function command(array $command): array
{
    exec(implode(' ', array_map(escapeshellarg(...), $command)).' 2>&1', $output, $code);

    return [$code, implode("\n", $output)];
}

function git(string ...$arguments): string
{
    global $bundle;
    [$code, $output] = command(['git', '-C', $bundle, ...$arguments]);

    return $code ? fail("git $arguments[0] failed: $output") : $output;
}

/** @return list<string> */
function lines(string $text): array
{
    return array_values(array_filter(explode("\n", $text), static fn ($line) => '' !== $line));
}

/** Writes the state as Composer delivers it, without the files marked with export-ignore. */
function export(string $state, string $directory): string
{
    mkdir($directory);
    git('archive', '--format=tar', "--output=$directory.tar", $state);
    [$code, $output] = command(['tar', '-xf', "$directory.tar", '-C', $directory]);

    return $code ? fail("tar failed: $output") : $directory;
}

/**
 * The lowest version of each part of a constraint: "^5.7 || ^6.0" gives 5.7 and 6.0.
 *
 * @return list<string>
 */
function versions(string $constraint): array
{
    preg_match_all('/(?:^|\|)\s*[\^~>=v]*\s*(\d+(?:\.\d+)*)/', $constraint, $matches);
    usort($matches[1], version_compare(...));

    return $matches[1];
}

/** What a changed requirement means for a website that has the bundle. */
function requirement(string $package, string $old, string $new): ?string
{
    if (!in_array($package, ['php', 'contao/core-bundle', 'contao/manager-bundle'], true) || !versions($old) || !versions($new)) {
        return null;
    }

    $majors = static fn (string $constraint) => array_unique(array_map(intval(...), versions($constraint)));

    // >=7.4 also allows 8
    return version_compare(versions($new)[0], versions($old)[0], '>') || (!str_contains($new, '>') && array_diff($majors($old), $majors($new)))
        ? 'break'
        : (array_diff($majors($new), $majors($old)) ? 'new' : null);
}

/**
 * Sorts the output of surface.php into what breaks, what is new and what somebody has to look at.
 *
 * @return array{break: list<string>, new: list<string>, check: list<string>}
 */
function changes(string $surface): array
{
    $sides = ['-' => [], '+' => []];

    foreach (lines($surface) as $line) {
        if (!preg_match('/^([-+]) (.+)$/', $line, $m)) {
            continue;
        }

        // The part that names a thing, so that a changed one is not counted as gone and new
        $name = preg_match('/^(?:requires|dca column) \S+|^method \S+ .*?function &?\w+|^(?:property|constant) \S+ .*?(?:\$\w+|\w+(?==))/', $m[2], $n) ? $n[0] : $m[2];
        $name = preg_replace('/^(method|property|constant) (\S+) .*?(\$?\w+)$/', '$1 $2::$3', $name);
        $sides[$m[1]][$name] = $m[2];
    }

    $result = ['break' => [], 'new' => [], 'check' => []];

    foreach ($sides['-'] as $name => $old) {
        $new = $sides['+'][$name] ?? null;

        if (str_starts_with($name, 'requires ')) {
            [, $package, $before] = explode(' ', $old, 3);
            $after = null === $new ? '' : explode(' ', $new, 3)[2];
            $kind = requirement($package, $before, $after);
            $kind && $result[$kind][] = "$package: `$before` is now `$after`";
        } elseif (str_starts_with($name, 'not readable') || str_contains($name, 'by hand')) {
            $result['check'][] = "$name (in the last release)";
        } elseif (null === $new) {
            $result['break'][] = "$name is gone";
        } else {
            // A constructor only matters to those who extend the class or create it themselves. The same goes for columns
            // that become longer, and for an optional parameter at the end.
            $optional = preg_match('/^(.*)\)(.*)$/', $old, $o) && preg_match('/^'.preg_quote($o[1], '/').'(?:(?:^|,|(?<=\())[^,()]+=[^,()]*)+\)'.preg_quote($o[2], '/').'$/', $new);
            $kind = $optional || str_starts_with($name, 'dca column') || str_ends_with($name, '::__construct') ? 'check' : 'break';
            $result[$kind][] = "$name changed from `$old` to `$new`";
        }
    }

    foreach (array_diff_key($sides['+'], $sides['-']) as $name => $new) {
        if (str_starts_with($name, 'not readable') || str_contains($name, 'by hand')) {
            $result['check'][] = $name;
        } elseif (!str_starts_with($name, 'requires ')) {
            $result['new'][] = $name;
        }
    }

    return $result;
}

/** The part of the changelog about a version, null if there is none. */
function section(string $changelog, string $version): ?string
{
    return preg_match('/^##\s*\[?v?'.preg_quote($version, '/').'(?![\w.-])[^\n]*\n(.*?)(?=^##\s|\z)/msi', $changelog, $m)
        ? trim(preg_replace('/^\[[^\]]+\]:.*$|^#+.*$/m', '', $m[1]))
        : null;
}

/** Text for a table in Markdown. */
function cell(string $text): string
{
    return str_replace(['|', "\n"], ['\|', ' '], $text);
}

function bullets(array $items): string
{
    return $items ? implode("\n", array_map(static fn ($item) => "- $item", $items)) : 'Nothing.';
}

$results = null;
$arguments = [];

foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--results=(.+)$/', $argument, $m)) {
        $results = $m[1];
    } else {
        $arguments[] = $argument;
    }
}

if (!$arguments || count($arguments) > 2 || preg_grep('/^-/', $arguments)) {
    fail('Usage: php release.php <bundle> [<version>] [--results=<results.json of matrix.sh>]');
}

$bundle = realpath($arguments[0]) ?: fail("$arguments[0] does not exist");
is_file("$bundle/composer.json") || fail("$bundle has no composer.json");
realpath(git('rev-parse', '--show-toplevel')) === $bundle || fail("$bundle is not the root of a Git repository");

$work = sys_get_temp_dir().'/contao-release-'.bin2hex(random_bytes(6));
mkdir($work, 0o700);
register_shutdown_function(static fn () => command(['rm', '-rf', $work]));

$tags = array_values(preg_grep(TAG, lines(git('tag', '--merged', 'HEAD', '--sort=-version:refname'))));
usort($tags, static fn ($a, $b) => version_compare(ltrim($b, 'v'), ltrim($a, 'v')));
$last = array_values(preg_grep('/-/', $tags, PREG_GREP_INVERT))[0] ?? null;
$package = export('HEAD', "$work/new");
$composer = json_decode((string) @file_get_contents("$package/composer.json"), true) ?? fail('composer.json is not committed, or no valid JSON');
$require = $composer['require'] ?? [];
$commits = lines(git('log', '--no-merges', '--format=%h %s', $last ? "$last..HEAD" : 'HEAD'));

// Which version?
$changes = ['break' => [], 'new' => [], 'check' => []];
$level = 0;

if ($last) {
    [$code, $surface] = command([PHP_BINARY, __DIR__.'/surface.php', export($last, "$work/old"), $package]);
    $code > 1 && fail("surface.php failed: $surface");
    $changes = changes($surface);

    // "feat!: …" and "BREAKING CHANGE:" are from conventionalcommits.org
    $messages = git('log', '--no-merges', '--format=%h %s%n%b', "$last..HEAD");

    foreach (lines($messages) as $line) {
        if (preg_match('/^[0-9a-f]{7,} \w+(?:\([^)]*\))?!:|^BREAKING[ -]CHANGE:/', $line)) {
            $changes['break'][] = "According to a commit: $line";
        }
    }

    $level = $changes['break'] ? 2 : ($changes['new'] || preg_grep('/^\w+ feat(?:\([^)]*\))?:/', $commits) ? 1 : 0);
    preg_match(TAG, $last, $old);
    [, $major, $minor, $patch] = array_map(intval(...), $old + [3 => 0]);
    // In 0.x, Composer treats the second number like a major version
    $suggested = match (true) {
        2 === $level && $major > 0 => ($major + 1).'.0.0',
        2 === $level, 1 === $level && $major > 0 => "$major.".($minor + 1).'.0',
        default => "$major.$minor.".($patch + 1),
    };
} else {
    $suggested = '1.0.0';
}

$prefix = $tags && str_starts_with($tags[0], 'v') ? 'v' : '';
$version = ltrim($arguments[1] ?? $suggested, 'v');
preg_match(VERSION, $version, $new) || fail("\"$version\" is not a version like 1.2.0 or 1.2.0-RC1");

// Is it ready?
$gates = [];
$gate = static function (string $name, string $result, string $note = '') use (&$gates): void {
    $gates[] = [$name, $result, $note];
};

if ($last) {
    $enough = version_compare("$new[1].$new[2].$new[3]", preg_replace('/-.*/', '', $suggested), '>=');
    $gate('Version number', version_compare($version, ltrim($last, 'v'), '>') && $enough ? 'ok' : 'failed',
        $enough ? '' : "The changes need at least $suggested");
}

if (in_array($version, array_map(static fn ($t) => ltrim($t, 'v'), lines(git('tag'))), true)) {
    $gate('Tag', 'failed', "$version already exists. A published version never changes, choose the next number");
}

$status = lines(git('status', '--porcelain'));
$gate('Everything is committed', $status ? 'failed' : 'ok', $status ? count($status).' changed or new files are not in the release' : '');
[$code, $ahead] = command(['git', '-C', $bundle, 'rev-list', '--count', '@{upstream}..HEAD']);
$gate('Everything is pushed', $code ? 'warning' : ('0' === $ahead ? 'ok' : 'warning'), $code ? 'The branch has no counterpart on a server' : ('0' === $ahead ? '' : "$ahead commits are only on this computer"));

$changelog = (string) @file_get_contents("$bundle/CHANGELOG.md");
$notes = section($changelog, $version);
$gate('Changelog', $notes ? 'ok' : 'failed', match (true) {
    (bool) $notes => '',
    '' === $changelog => 'There is no CHANGELOG.md',
    (bool) section($changelog, 'Unreleased') => "Rename \"Unreleased\" to \"[$version] - ".date('Y-m-d').'"',
    default => "Nothing is written about $version",
});

if ($changes['break']) {
    $upgrade = section((string) @file_get_contents("$bundle/UPGRADE.md"), $version) || preg_match('/upgrad|UPGRADE\.md/i', (string) $notes);
    $gate('Upgrade notes', $upgrade ? 'ok' : 'failed', $upgrade ? '' : "Something breaks. Write a section \"$version\" in UPGRADE.md");
}

$readme = (string) @file_get_contents("$bundle/README.md");
$missing = array_filter([...versions($require['contao/core-bundle'] ?? ''), ...versions($require['php'] ?? '')], static fn ($v) => !str_contains($readme, $v));
$gate('Versions in the README', $missing ? 'warning' : 'ok', $missing ? 'Not mentioned: '.implode(', ', $missing) : '');

[$code, $output] = command(['composer', 'validate', '--strict', '--no-check-lock', '--no-plugins', '--no-interaction', "--working-dir=$package"]);
$gate('composer validate', 127 === $code ? 'skipped' : ($code ? 'failed' : 'ok'), 127 === $code ? 'Composer is missing' : ($code ? strtok(implode(' ', preg_grep('/^- |error|invalid/i', lines($output))) ?: $output, "\n") : ''));

if (isset($composer['version'])) {
    $gate('`version` in composer.json', $composer['version'] === $version ? 'warning' : 'failed', 'Remove it, the tag is the version');
}

$unstable = array_keys(array_filter($require, static fn ($c) => (bool) preg_match('/dev-|-dev\b|@(?!stable)/', $c)));
$gate('Only stable packages are required', $unstable ? 'failed' : 'ok', $unstable ? 'Nobody can install it with '.implode(', ', $unstable) : '');

if (isset($composer['repositories'])) {
    $gate('No `repositories`', 'warning', 'Composer ignores them in a package. Everything in `require` has to be on Packagist');
}

// What is delivered?
$paths = [];

foreach (['psr-4', 'psr-0', 'classmap', 'files'] as $type) {
    array_push($paths, ...array_merge(...array_map(static fn ($p) => (array) $p, array_values($composer['autoload'][$type] ?? []))));
}

$missing = array_filter($paths, static fn ($path) => !file_exists("$package/$path"));
$gate('The package has all classes', $missing ? 'failed' : 'ok', $missing ? 'Missing: '.implode(', ', $missing) : '');
$ignored = preg_grep('~^(?:src|contao|config|public|templates|translations|assets/dist)(?:/|$)~', lines(git('ls-files', '--others', '--ignored', '--exclude-standard', '--directory')));
$gate('Nothing is missing because of .gitignore', $ignored ? 'failed' : 'ok', $ignored ? 'Only on this computer: '.implode(', ', $ignored) : '');

$files = lines(git('ls-tree', '-r', '--name-only', 'HEAD'));
$excluded = array_filter($files, static fn ($f) => preg_match('~^(?:src|contao|config|public|templates|translations)/~', $f) && !file_exists("$package/$f"));
$gate('Nothing is missing because of export-ignore', $excluded ? 'failed' : 'ok', $excluded ? 'Not in the package: '.implode(', ', array_slice($excluded, 0, 5)) : '');
$superfluous = array_filter(['tests', '.github', 'node_modules', 'vendor', 'phpunit.dist.xml', 'phpunit.xml.dist', 'phpstan.dist.neon', 'ecs.php', 'rector.php', 'deptrac.yaml'], static fn ($f) => file_exists("$package/$f"));
$large = array_filter($files, static fn ($f) => is_file("$package/$f") && filesize("$package/$f") > 1_000_000);
$gate('Nothing superfluous', $superfluous || $large ? 'warning' : 'ok', $superfluous || $large ? 'Add to .gitattributes with export-ignore: '.implode(', ', [...$superfluous, ...$large]) : '');

$tested = [];

if (null === $results) {
    $gate('Tests', 'skipped', 'Run matrix.sh and pass its results.json with --results');
} else {
    $cells = json_decode((string) @file_get_contents($results), true) ?: fail("$results is not a result of matrix.sh");
    $checks = array_merge(...array_column($cells, 'checks'));
    $by = static fn (string $result) => array_filter(array_map(
        static fn ($cell) => implode(', ', array_map(static fn ($c) => "$c[name] in $cell[name]", array_filter($cell['checks'], static fn ($c) => $c['result'] === $result))),
        $cells,
    ));

    if (filemtime($results) < (int) git('log', '-1', '--format=%ct')) {
        $gate('Tests', 'failed', 'The results are older than the last commit. Run matrix.sh again');
    } elseif (!$checks || $by('failed')) {
        $gate('Tests', 'failed', implode(', ', $by('failed')));
    } else {
        $gate('Tests', $by('warning') ? 'warning' : 'ok', implode(', ', $by('warning')));
    }

    $tests = array_filter($checks, static fn ($c) => 'phpunit' === $c['name'] && 'ok' === $c['result']);
    $tests || $gate('PHPUnit', 'skipped', 'No unit test ran');
    $tested = array_column(array_column($cells, 'versions'), 'contao/core-bundle');
    $untested = array_filter(versions($require['contao/core-bundle'] ?? ''), static fn ($v) => !array_filter($tested, static fn ($t) => (int) $t === (int) $v));
    $gate('All supported versions were tested', $untested ? 'failed' : 'ok', $untested ? 'No result for Contao '.implode(', ', $untested) : '');
}

// Which versions of the bundle run where? The newest tag of each major version, in 0.x of each minor one.
$rows = [];

foreach ([$prefix.$version => $composer] + array_combine($tags, array_map(static fn ($tag) => json_decode((string) command(['git', '-C', $bundle, 'show', "$tag:composer.json"])[1], true), $tags)) as $tag => $data) {
    preg_match(TAG, (string) $tag, $m);
    $line = $m[1].('0' === $m[1] ? ".$m[2]" : '').'.x';
    $rows[$line] ??= "| $line | ".cell($data['require']['contao/core-bundle'] ?? $data['require']['contao/manager-bundle'] ?? '?').' | '.cell($data['require']['php'] ?? '?').' |';
}

$icon = ['ok' => 'ok', 'warning' => '**warning**', 'failed' => '**failed**', 'skipped' => 'skipped'];
$failed = count(array_filter($gates, static fn ($g) => 'failed' === $g[1]));

echo "# Release check: {$composer['name']} $version\n\n";
echo $last
    ? "Last release: $last, ".count($commits)." commits since then. The changes need at least **$suggested** (".LEVELS[$level].").\n"
    : "There is no release yet. 1.0.0, or 0.1.0 as long as names and settings may still change.\n";
echo "Tag: `$prefix$version`. ".($failed ? "**Not ready, failed checks: $failed.**" : 'No check failed.')."\n\n";

if ($last) {
    echo "## Breaks\n\n", bullets($changes['break']), "\n\n## New\n\n", bullets($changes['new']), "\n\n## Look at these\n\n", bullets($changes['check']), "\n\n";
}

echo "## Checks\n\n| Check | Result | |\n|---|---|---|\n";

foreach ($gates as [$name, $result, $note]) {
    echo "| $name | $icon[$result] | ", cell($note), " |\n";
}

echo $tested ? "\nTested with Contao ".implode(', ', array_unique(array_filter($tested))).".\n" : '';
echo "\n## Supported versions\n\n| Bundle | Contao | PHP |\n|---|---|---|\n", implode("\n", $rows), "\n\n## Commits\n\n", bullets($commits), "\n";

exit($failed ? 1 : 0);
