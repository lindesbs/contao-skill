<?php

/*
 * Boots a Contao installation, runs a file with your checks in it and reports the deprecations the bundle causes.
 *
 * Usage: php probe.php <app> <bundle> <file>
 *
 * The file has $container, e.g.
 *     <?php echo $container->get('contao.insert_tag.parser')->replaceInline('{{my_tag::1}}');
 *
 * Exit code 1 if the bundle caused a deprecation. Only code that runs is seen, so the file has to use everything the
 * bundle offers. In the log you find nothing: the Managed Edition throws deprecations away in the prod environment.
 */

declare(strict_types=1);

if (4 !== $argc || !($app = realpath($argv[1])) || !($bundle = realpath($argv[2])) || !($file = realpath($argv[3]))) {
    fwrite(STDERR, "Usage: php probe.php <app> <bundle> <file>\n");
    exit(2);
}

require "$app/vendor/autoload.php";

$found = [];
$elsewhere = 0;
$handler = static function (int $type, string $message) use (&$found, &$elsewhere, $bundle): bool {
    foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
        if (str_starts_with($frame['file'] ?? '', $bundle.DIRECTORY_SEPARATOR) && !str_starts_with($frame['file'], "$bundle/vendor/")) {
            $found[substr($frame['file'], strlen($bundle) + 1).':'.$frame['line'].'  '.$message] = true;

            return true;
        }
    }

    ++$elsewhere;

    return true;
};

// Doctrine keeps its deprecations to itself unless told otherwise
if (class_exists(Doctrine\Deprecations\Deprecation::class)) {
    Doctrine\Deprecations\Deprecation::enableWithTriggerError();
}

set_error_handler($handler, E_USER_DEPRECATED | E_DEPRECATED);

$kernel = Contao\ManagerBundle\HttpKernel\ContaoKernel::fromInput($app, new Symfony\Component\Console\Input\ArgvInput(['x', '--env=prod']));
$kernel->boot();
$container = $kernel->getContainer();
$container->get('contao.framework')->initialize();

// Again, in case booting has set a handler of its own
set_error_handler($handler, E_USER_DEPRECATED | E_DEPRECATED);

(static function () use ($container, $file): void { require $file; })();

foreach (array_keys($found) as $line) {
    echo "\nDEPRECATED $line";
}

echo "\n", count($found), " deprecations caused by the bundle, $elsewhere elsewhere\n";
exit($found ? 1 : 0);
