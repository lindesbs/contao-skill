<?php

/*
 * Uses the features of the profile "complex" in a real Contao. CI runs it with probe.php, after an import from feed.json.
 */

declare(strict_types=1);

use Contao\ContentModel;
use Contao\Controller;
use Contao\CoreBundle\DataContainer\RecordLabel;
use Contao\ModuleModel;
use Contao\PageModel;
use Symfony\Component\HttpFoundation\Request;

$failed = false;
$check = static function (string $name, mixed $expected, mixed $actual) use (&$failed): void {
    $ok = is_string($expected) && is_string($actual) && str_starts_with($expected, '~') ? preg_match($expected, $actual) : $expected === $actual;
    $failed = $failed || !$ok;
    echo $ok ? 'OK      ' : 'FAILED  ', $name, $ok ? '' : "\n  expected ".var_export($expected, true)."\n  got      ".var_export($actual, true), "\n";
};

$handle = static fn (string $token): array => (static fn ($response) => [$response->getStatusCode(), $response->getContent()])(
    $container->get('http_kernel')->handle(Request::create('https://example.com/api/acme-example/reading-time', 'POST', server: ['HTTP_AUTHORIZATION' => $token], content: '{"text":"Hello world"}')),
);
$check('API', [200, '{"minutes":1}'], $handle('Bearer secret'));
$check('API with a wrong token', 401, $handle('Bearer wrong')[0]);

// words_per_minute is 100
$check('Twig filter', '2', $container->get('twig')->createTemplate('{{ text|acme_example_reading_time }}')->render(['text' => str_repeat('word ', 101)]));

$connection = $container->get('database_connection');
$connection->insert('tl_page', ['pid' => 0, 'type' => 'root', 'title' => 'Root', 'alias' => 'root', 'language' => 'en', 'fallback' => 1, 'published' => 1]);
$root = (int) $connection->lastInsertId();
$connection->insert('tl_page', ['pid' => $root, 'type' => 'regular', 'title' => 'Page', 'alias' => 'page', 'published' => 1]);
$page = (int) $connection->lastInsertId();

foreach ([1, 0] as $published) {
    $connection->insert('tl_article', ['pid' => $page, 'title' => 'Article', 'alias' => "article-$published", 'inColumn' => 'main', 'published' => $published]);
    $connection->insert('tl_content', ['pid' => (int) $connection->lastInsertId(), 'ptable' => 'tl_article', 'type' => 'text', 'text' => str_repeat('<p>Käse</p>', 201)]);
}

$request = Request::create('https://example.com/page');
$request->attributes->set('_scope', 'frontend');
$request->attributes->set('pageModel', PageModel::findById($page));
$container->get('request_stack')->push($request);

$element = new ContentModel();
$element->type = 'acme_example_text';
$element->text = '<p>Käse &amp; Brötchen</p><script>alert(1)</script>';
$html = Controller::getContentElement($element);
$check('Element', '~class="content-acme-example-text.*Reading time: 1 min.*<p>Käse &amp; Brötchen</p>~s', $html);
$check('Element without script', false, str_contains($html, '<script'));

$module = new ModuleModel();
$module->type = 'acme_example_reading_time';
$check('Module only counts the published article', '~class="module-acme-example-reading-time.*Reading time: 3 min~s', Controller::getFrontendModule($module));

// 5.7 stores encoded values, 6.0 raw ones
$title = class_exists(RecordLabel::class) ? '<b>Käse</b> & "Brot"' : '&#60;b&#62;Käse&#60;/b&#62; & &#34;Brot&#34;';
$check('Imported items', [[$title, 'https://example.com/1?a=1&b=2'], ['Second', 'https://example.com/2']], $connection->fetchAllNumeric('SELECT title, url FROM tl_acme_example_item ORDER BY id'));
$check('Aliases are unique', 2, count(array_filter(array_unique($connection->fetchFirstColumn('SELECT alias FROM tl_acme_example_item')))));

if ($failed) {
    exit(1);
}
