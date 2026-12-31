<?php

/*
 * Checks that everything a bundle offers arrives in Contao: elements, modules, templates, columns, routes, commands.
 * Elements and modules are also rendered with empty settings, because errors in their services only show then.
 *
 * Usage, after contao:migrate: php probe.php <app> <bundle> smoke.php
 */

declare(strict_types=1);

use Contao\CoreBundle\ContaoCoreBundle;
use Symfony\Component\HttpFoundation\Request;

$bundle = realpath($_SERVER['argv'][2]);
exec(implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, __DIR__.'/surface.php', $bundle])), $surface);

$connection = $container->get('database_connection');
$schema = method_exists($connection, 'createSchemaManager') ? $connection->createSchemaManager() : null;
$routes = $container->get('router')->getRouteCollection();
$twig = $container->get('twig')->getLoader();
exec(implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, $_SERVER['argv'][1].'/vendor/bin/contao-console', 'list', '--raw', '--no-ansi'])), $commands);
$commands = array_map(static fn ($line) => strtok($line, ' '), $commands);
$groups = static fn (string $key): array => array_merge(...array_values(array_map(static fn ($group) => (array) $group, $GLOBALS[$key] ?? [])));

// Elements and modules need a front end request
$request = Request::create('https://example.com/');
$request->attributes->set('_scope', ContaoCoreBundle::SCOPE_FRONTEND);
$container->get('request_stack')->push($request);

$renderElement = static function (string $type): void {
    $model = new Contao\ContentModel();
    $model->type = $type;
    Contao\Controller::getContentElement($model);
};

$renderModule = static function (string $type): void {
    $model = new Contao\ModuleModel();
    $model->type = $type;
    Contao\Controller::getFrontendModule($model);
};

$failed = 0;
$passed = 0;

foreach ($surface as $line) {
    if (!preg_match('/^(content element|front end module|back end module|template(?! variable | \(bundle\) )|dca column|route|command) (\S+)/', $line, $match)) {
        continue;
    }

    [, $kind, $name] = $match;
    $error = null;

    try {
        $exists = match ($kind) {
            'content element' => isset($groups('TL_CTE')[$name]),
            'front end module' => isset($groups('FE_MOD')[$name]),
            'back end module' => isset($groups('BE_MOD')[$name]),
            'template' => $twig->exists("@Contao/$name.html.twig") || is_file("$bundle/contao/templates/$name.html5") || is_file("$bundle/src/Resources/contao/templates/$name.html5"),
            'dca column' => isset($schema->listTableColumns(strtok($name, '.'))[strtolower(strtok(''))]),
            'route' => null !== $routes->get($name),
            'command' => in_array($name, $commands, true),
        };

        if (!$exists) {
            $error = 'does not exist in Contao';
        } elseif ('content element' === $kind) {
            $renderElement($name);
        } elseif ('front end module' === $kind) {
            $renderModule($name);
        }
    } catch (Throwable $exception) {
        $error = $exception::class.': '.$exception->getMessage();
    }

    null === $error ? ++$passed : ++$failed;
    echo null === $error ? 'OK      ' : 'FAILED  ', "$kind $name", null === $error ? '' : "  $error", "\n";
}

echo "$passed OK, $failed failed\n";

if ($failed || !$passed) {
    exit(1);
}
