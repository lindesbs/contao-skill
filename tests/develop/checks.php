<?php

/*
 * Uses the examples of contao-develop in a real Contao. CI runs it with probe.php, after an import from branches.csv.
 * Writes the element with the search field to the file in FILTER_HTML, for the test in a browser.
 */

declare(strict_types=1);

use Acme\BranchBundle\Controller\Backend\BranchOverviewController;
use Contao\BackendUser;
use Contao\ContentModel;
use Contao\Controller;
use Contao\CoreBundle\Exception\PageNotFoundException;
use Contao\CoreBundle\Security\DataContainer\DeleteAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use Contao\CoreBundle\Session\Attribute\ArrayAttributeBag;
use Contao\Input;
use Contao\ModuleModel;
use Contao\PageModel;
use Contao\System;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

$failed = false;
$check = static function (string $name, mixed $expected, mixed $actual) use (&$failed): void {
    $ok = is_string($expected) && is_string($actual) && str_starts_with($expected, '~') ? preg_match($expected, $actual) : $expected === $actual;
    $failed = $failed || !$ok;
    echo $ok ? 'OK      ' : 'FAILED  ', $name, $ok ? '' : "\n  expected ".var_export($expected, true)."\n  got      ".var_export($actual, true), "\n";
};

$connection = $container->get('database_connection');
$find = static fn (string $name): array => $connection->fetchAssociative('SELECT * FROM tl_acme_branch WHERE name LIKE ?', ["%$name%"]);

$api = static function (string $method, array $data = []) use ($container): array {
    $response = $container->get('http_kernel')->handle(Request::create('https://example.com/api/acme-branch/branches', $method, server: ['HTTP_AUTHORIZATION' => 'Bearer secret'], content: json_encode($data)));

    return [$response->getStatusCode(), json_decode($response->getContent(), true)];
};

// Hooks as Contao calls them, but only those of the bundle
$hook = static function (string $name, mixed ...$arguments): string {
    $result = '';

    foreach ($GLOBALS['TL_HOOKS'][$name] as $callback) {
        if (str_starts_with($callback[0], 'acme_branch.')) {
            $result .= System::importStatic($callback[0])->{$callback[1]}(...$arguments);
        }
    }

    return $result;
};

$check('API creates', 201, $api('POST', ['name' => 'Altona', 'city' => 'Hamburg'])[0]);
$check('API knows the branch', 409, $api('POST', ['name' => 'Altona', 'city' => 'Hamburg'])[0]);
$check('API refuses', 422, $api('POST', ['name' => '', 'city' => 'Hamburg'])[0]);
$check('New branches are not published', [200, ['branches' => []]], $api('GET'));
$check('Hint in the back end', '~^<p class="tl_info">3 ~', $hook('getSystemMessages'));

$connection->executeStatement('UPDATE tl_acme_branch SET published = 1');
$cheese = $find('Käse');
$altona = $find('Altona');
$check('API returns plain text', ['id' => (int) $cheese['id'], 'name' => '<b>Käse</b> & "Brot"', 'city' => 'Bad Homburg', 'phone' => '+49 (0)6172 1234'], $api('GET')[1]['branches'][0] ?? null);

$hook('processFormData', ['name' => 'Form', 'city' => 'Köln'], ['formID' => 'acme_branch'], [], [], null);
$check('Form creates', 'form', $find('Form')['alias']);

$connection->insert('tl_page', ['pid' => 0, 'type' => 'root', 'title' => 'Root', 'alias' => 'root', 'language' => 'en', 'fallback' => 1, 'published' => 1]);
$connection->insert('tl_page', ['pid' => (int) $connection->lastInsertId(), 'type' => 'regular', 'title' => 'Branches', 'alias' => 'branches', 'published' => 1]);
$page = PageModel::findWithDetails((int) $connection->lastInsertId());

$request = Request::create('https://example.com/branches');
$request->attributes->set('_scope', 'frontend');
$request->attributes->set('pageModel', $page);
$container->get('request_stack')->push($request);
$GLOBALS['objPage'] = $page;
$context = $container->get('contao.routing.response_context_factory')->createContaoWebpageResponseContext($page);

$renderElement = static function (array $values): string {
    $model = new ContentModel();
    $model->setRow($values);

    return Controller::getContentElement($model);
};

// 5.7 has other entities in the database than Twig uses in 6.0
$name = '(?:&lt;|&\#60;)b(?:&gt;|&\#62;)Käse(?:&lt;|&\#60;)/b(?:&gt;|&\#62;) (?:&amp;|&\#38;|&) (?:&quot;|&\#34;)Brot';
$html = $renderElement(['type' => 'acme_branch_list']);
$check('Element shows all and escapes once', "~content-acme-branch-list.*$name.*href=\"tel:\\+4961721234\".*Mitte.*Altona~s", $html);
$check('Element in one city', [false, true], [str_contains($html = $renderElement(['type' => 'acme_branch_list', 'acme_branch_city' => 'Berlin']), 'Altona'), str_contains($html, 'Mitte')]);
$check('Element without a result', '~There are no branches in Rome\.~', $renderElement(['type' => 'acme_branch_list', 'acme_branch_city' => 'Rome']));
$check('Element with cities', '~Bad Homburg \(1\).*Berlin \(1\).*Hamburg \(1\)~s', $renderElement(['type' => 'acme_branch_cities']));

$html = $renderElement(['type' => 'acme_branch_list', 'customTpl' => 'content_element/acme_branch_list/filter']);
$check('Element with filter', '~data-controller="acme-branch--filter".*data-action="acme-branch--filter\#filter".*data-acme-branch--filter-target="item"~s', $html);
$check('Script is added', '~src="/?bundles/acmebranch/branch-filter\.js~', implode('', $GLOBALS['TL_BODY'] ?? []));
file_put_contents(getenv('FILTER_HTML'), $html);

$module = new ModuleModel();
$module->type = 'acme_branch_count';
$check('Module', '~<p>3</p>~', Controller::getFrontendModule($module));

$reader = static function (string|null $alias): string {
    Input::setGet('auto_item', $alias);
    $module = new ModuleModel();
    $module->type = 'acme_branch_reader';

    return Controller::getFrontendModule($module);
};

$check('Reader', "~<h1>$name~", $reader($cheese['alias']));
$check('Title is plain text', '<b>Käse</b> & "Brot"', $context->get(Contao\CoreBundle\Routing\ResponseContext\HtmlHeadBag\HtmlHeadBag::class)->getTitle());
$check('Reader without a branch', '', trim($reader(null)));

foreach (['unknown', 'form'] as $alias) {
    try {
        $reader($alias);
        $check("Reader with \"$alias\"", 'an exception', 'none');
    } catch (PageNotFoundException) {
        $check("Reader with \"$alias\"", true, true);
    }
}

$replace = static fn (string $tag): string => $container->get('contao.insert_tag.parser')->replaceInline($tag);
$check('Insert tags', ['Altona', 'Hamburg', '', '', '3'], array_map($replace, ["{{acme_branch::{$altona['id']}}}", "{{acme_branch::{$altona['id']}::city}}", "{{acme_branch::{$altona['id']}::tstamp}}", '{{acme_branch::x}}', '{{acme_branch_count}}']));
$check('Insert tag escapes', "~^$name~", $replace("{{acme_branch::{$cheese['id']}}}"));
$check('Twig function', 'Altona', $container->get('twig')->createTemplate('{{ acme_branch(id).name }}')->render(['id' => (int) $altona['id']]));

$container->get('request_stack')->pop();

// An editor who may only edit branches in Berlin
$connection->insert('tl_user_group', ['name' => 'Berlin', 'modules' => serialize(['acme_branch']), 'alexf' => serialize(['tl_acme_branch::city']), 'cud' => serialize(['tl_acme_branch::create', 'tl_acme_branch::update', 'tl_acme_branch::delete']), 'acme_branch_cities' => serialize(['Berlin'])]);
$connection->insert('tl_user', ['username' => 'editor', 'name' => 'Editor', 'email' => 'editor@example.com', 'language' => 'en', 'inherit' => 'group', '`groups`' => serialize([(int) $connection->lastInsertId()])]);
$connection->insert('tl_user', ['username' => 'root', 'name' => 'Root', 'email' => 'root@example.com', 'language' => 'en', 'admin' => 1]);

$request = Request::create('https://example.com/contao/acme-branch/overview');
$request->attributes->set('_scope', 'backend');
$session = new Session(new MockArraySessionStorage());
$bag = new ArrayAttributeBag('_contao_be_attributes');
$bag->setName('contao_backend');
$session->registerBag($bag);
$request->setSession($session);
$container->get('request_stack')->push($request);
Controller::loadDataContainer('tl_acme_branch');

$logIn = static function (string $name) use ($container): void {
    $user = BackendUser::loadUserByIdentifier($name);
    $container->get('security.token_storage')->setToken(new UsernamePasswordToken($user, 'contao_backend', $user->getRoles()));
};

$may = static fn (string $action, array $current, array ...$new): bool => $container->get('security.helper')->isGranted('contao_dc.tl_acme_branch', new $action('tl_acme_branch', $current, ...$new));
$berlin = $find('Mitte');

$logIn('editor');
$check('Editor may edit Berlin', true, $may(UpdateAction::class, $berlin, ['city' => 'Berlin']));
$check('Editor may not edit Hamburg', false, $may(UpdateAction::class, $altona));
$check('Editor may not move a branch to Hamburg', false, $may(UpdateAction::class, $berlin, ['city' => 'Hamburg']));
$check('Editor may not delete a published branch', false, $may(DeleteAction::class, $berlin));
$check('Editor may delete an unpublished branch', true, $may(DeleteAction::class, ['published' => 0] + $berlin));

$logIn('root');
$check('Administrator may delete it', true, $may(DeleteAction::class, $altona));
$check('Page in the back end', '~contao/acme-branch/overview.*<h1 id="main_headline">Branch overview</h1>.*Hamburg.*<td>1</td>~s', $container->get(BranchOverviewController::class)()->getContent());

if ($failed) {
    exit(1);
}
