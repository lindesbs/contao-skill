<?php

/*
 * Creates a Contao bundle from assets/skeleton.
 *
 * Usage: php create.php <vendor/name> <directory> [options]
 *   --profile=minimal         minimal, content-element, frontend-module, backend-module, api, integration, complex,
 *                             or several, separated by commas
 *   --namespace=Vendor\Bundle default: from the package name, without the prefix "contao-"
 *   --description=…           for composer.json and README
 *   --author=…                default: user.name of Git
 *   --license=MIT             for any other licence you have to add the LICENSE file yourself
 *
 * The skeleton is the complete bundle. A profile leaves out files (see FILES), packages (see PACKAGES) and the lines
 * between "@if <feature>|<feature>" and "@endif" whose features it does not have. "!" negates all of them.
 */

declare(strict_types=1);

const PROFILES = [
    'minimal' => ['text', 'twig'],
    'content-element' => ['text', 'element'],
    'frontend-module' => ['text', 'module'],
    'backend-module' => ['table'],
    'api' => ['text', 'api'],
    'integration' => ['client'],
    'complex' => ['text', 'twig', 'element', 'module', 'table', 'api', 'client', 'import'],
];

// The first match counts. Files that are not listed belong to every bundle.
const FILES = [
    '~ReadingTimeController~' => ['src/Controller/Api' => 'api', 'tests/Controller/Api' => 'api', 'src/Controller/FrontendModule' => 'module'],
    '~Service/ReadingTime~' => 'text',
    '~config/routes\.yaml$~' => 'api',
    '~ContentElement/|content_element/|dca/tl_content\.php$~' => 'element',
    '~frontend_module/|dca/tl_module\.php$|ArticleRepository~' => 'module',
    '~dot\.twig-root$|twig-cs-fixer\.php$|languages/\w+/default\.php$~' => 'element|module',
    '~languages/\w+/modules\.php$~' => 'module|table',
    '~example_item|contao/config/config\.php$|Item(?:Repository|AliasListener)~' => 'table',
    '~ItemImporter|ImportCommand~' => 'import',
    '~Feed(?:Client|Command|Entry|Exception)~' => 'client',
];

const PACKAGES = [
    'doctrine/dbal' => 'module|table',
    'symfony/config' => 'text|client',
    'symfony/console' => 'client',
    'symfony/http-client' => 'client',
    'symfony/http-client-contracts' => 'client',
    'symfony/http-foundation' => 'element|module|api',
    'symfony/routing' => 'api',
    'symfony/translation-contracts' => 'table',
    'twig/twig' => 'twig',
    'vincentlanglet/twig-cs-fixer' => 'element|module',
];

function fail(string $message): never
{
    fwrite(STDERR, "$message\n");
    exit(2);
}

function studly(string $name): string
{
    return str_replace(' ', '', ucwords(preg_replace('/[^a-z0-9]+/i', ' ', $name)));
}

/** Evaluates "a|b" (one of them) and "!a|b" (none of them). */
function applies(string $condition, array $features): bool
{
    $negated = str_starts_with($condition, '!');

    return $negated xor [] !== array_intersect(explode('|', ltrim($condition, '!')), $features);
}

function belongs(string $path, array $features): bool
{
    foreach (FILES as $pattern => $condition) {
        if (!preg_match($pattern, $path)) {
            continue;
        }

        return applies(is_array($condition) ? $condition[dirname($path)] : $condition, $features);
    }

    return true;
}

function render(string $content, array $features): string
{
    $lines = [];
    $open = [];

    foreach (explode("\n", $content) as $line) {
        if (preg_match('~^\s*(?://|#|<!--) @(?:if (\S+)|endif)~', $line, $match)) {
            isset($match[1]) ? $open[] = applies($match[1], $features) : array_pop($open);
        } elseif (!in_array(false, $open, true)) {
            $lines[] = $line;
        }
    }

    // Blank lines that are left over
    return rtrim(preg_replace(["/\n{3,}/", "/\n+(\n *\\})/", "/(\\{\n)\n+/"], ["\n\n", '$1', '$1'], implode("\n", $lines)))."\n";
}

function composer(string $json, array $features): string
{
    $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

    foreach (PACKAGES as $package => $condition) {
        if (!applies($condition, $features)) {
            unset($data['require'][$package], $data['require-dev'][$package]);
        }
    }

    if (!isset($data['require-dev']['vincentlanglet/twig-cs-fixer'])) {
        $data['scripts']['lint'] = array_values(array_diff($data['scripts']['lint'], ['twig-cs-fixer lint']));
        $data['scripts']['qa:fix'] = array_values(array_diff($data['scripts']['qa:fix'], ['twig-cs-fixer lint --fix']));
    }

    return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
}

$options = ['profile' => 'minimal', 'namespace' => '', 'description' => '', 'author' => '', 'license' => 'MIT'];
$arguments = [];

foreach (array_slice($argv, 1) as $argument) {
    if (!str_starts_with($argument, '--')) {
        $arguments[] = $argument;
    } elseif (preg_match('/^--(\w+)=(.+)$/s', $argument, $match) && isset($options[$match[1]])) {
        $options[$match[1]] = $match[2];
    } else {
        fail("Unknown or empty option $argument");
    }
}

if (2 !== count($arguments)) {
    fail(preg_replace('~^ \* ?~m', '', strstr(substr(file_get_contents(__FILE__), 11), "\n *\n * The skeleton", true)));
}

[$package, $target] = $arguments;

if (!preg_match('~^[a-z0-9]+(?:[-_.][a-z0-9]+)*/[a-z0-9]+(?:[-_.][a-z0-9]+)*$~', $package)) {
    fail("\"$package\" is not a valid package name, expected something like acme/foo-bundle");
}

[$vendor, $name] = explode('/', $package);
$namespace = trim($options['namespace'], '\\')
    ?: studly($vendor).'\\'.studly(preg_replace('/^contao-|-?(?:contao-)?bundle$/', '', $name)).'Bundle';

if (!preg_match('/^[A-Z][A-Za-z0-9]*\\\\[A-Z][A-Za-z0-9]*Bundle$/', $namespace)) {
    fail("\"$namespace\" does not work as a namespace, set one with --namespace='Vendor\\NameBundle'");
}

$features = [];

foreach (explode(',', $options['profile']) as $profile) {
    $features = [...$features, ...PROFILES[$profile] ?? fail("Unknown profile \"$profile\", there are: ".implode(', ', array_keys(PROFILES)))];
}

if (is_dir($target) && [] !== array_diff(scandir($target), ['.', '..', '.git'])) {
    fail("$target is not empty");
}

$author = $options['author'] ?: trim((string) shell_exec('git config user.name')) ?: fail('Please set --author');
$description = $options['description'] ?: 'Contao bundle '.$package;

// Contao and Symfony derive names from the class in this way
$prefix = str_replace('\\', '', substr($namespace, 0, -6));
$snake = strtolower(preg_replace(['/([A-Z]+)([A-Z][a-z])/', '/([a-z\d])([A-Z])/'], '\1_\2', $prefix));

// The type of an element has 64 characters, and "_reading_time" and more have to fit
if (strlen($snake) > 40) {
    fail("The prefix \"$snake\" is too long, set a shorter one with --namespace");
}

$quote = static fn (string $value): string => substr(json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 1, -1);
$names = [
    'Acme\\\\ExampleBundle' => str_replace('\\', '\\\\', $namespace),
    'Acme\\ExampleBundle' => $namespace,
    'AcmeExample' => $prefix,
    'acme/example-bundle' => $package,
    'acme_example' => $snake,
    'acme-example' => str_replace('_', '-', $snake),
    'ACME_EXAMPLE' => strtoupper($snake),
    'Acme Example' => ucwords(str_replace('_', ' ', $snake)),
    '%year%' => date('Y'),
];

$skeleton = dirname(__DIR__).'/assets/skeleton';
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($skeleton, FilesystemIterator::SKIP_DOTS));

foreach ($files as $file) {
    $path = substr($file->getPathname(), strlen($skeleton) + 1);

    if (!belongs($path, $features) || ('LICENSE' === $path && 'MIT' !== $options['license'])) {
        continue;
    }

    $content = file_get_contents($file->getPathname());

    if ('composer.json' === $path) {
        $content = composer($content, $features);
        $texts = ['%description%' => $quote($description), '%author%' => $quote($author), '%license%' => $quote($options['license'])];
    } else {
        $content = '' === $content ? '' : render($content, $features);
        $texts = ['%description%' => $description, '%author%' => $author];
    }

    $content = strtr($content, $names + $texts);

    // Another namespace changes the order of the imports
    if (str_ends_with($path, '.php')) {
        $content = preg_replace_callback('/(?:^use [^;(]+;\n)+/m', static function ($match) {
            $lines = explode("\n", rtrim($match[0]));
            usort($lines, static fn ($a, $b) => strcasecmp(rtrim($a, ';'), rtrim($b, ';')));

            return implode("\n", $lines)."\n";
        }, $content);
    }

    // "dot." keeps the files from having an effect in the skeleton itself
    $path = "$target/".preg_replace('~(^|/)dot\.~', '$1.', strtr($path, $names));

    if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0777, true)) {
        fail('Cannot create '.dirname($path));
    }

    if (false === file_put_contents($path, $content)) {
        fail("Cannot write $path");
    }
}

echo "Created $package in $target\n  Namespace $namespace, prefix $snake, profile {$options['profile']}\n";

if ('MIT' !== $options['license']) {
    echo "  The text of the licence {$options['license']} is missing, add it as LICENSE\n";
}
