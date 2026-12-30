# Back end modules

| What | Where |
|---|---|
| Module for a table | `$GLOBALS['BE_MOD']` in `contao/config/config.php` |
| Page of its own | `src/Controller/Backend/BranchOverviewController.php`, route in the back end, entry in the menu |
| Label | `$GLOBALS['TL_LANG']['MOD']` in `modules.php` |

Records are edited with a table and its [DCA](dca.md). Only write a page if there is something to show that is not a list
of records.

## Minimal

`contao/config/config.php`:

```php
$GLOBALS['BE_MOD']['content']['acme_branch'] = array
(
	'tables' => array('tl_acme_branch')
);
```

`contao/languages/en/modules.php`:

```php
$GLOBALS['TL_LANG']['MOD']['acme_branch'] = array('Branches', 'Manage the branches.');
$GLOBALS['TL_LANG']['MOD']['acme_branch_overview'] = array('Branch overview', 'Shows how many branches a city has.');
```

`contao/languages/de/modules.php`:

```php
$GLOBALS['TL_LANG']['MOD']['acme_branch'] = array('Filialen', 'Die Filialen verwalten.');
$GLOBALS['TL_LANG']['MOD']['acme_branch_overview'] = array('Filialübersicht', 'Zeigt, wie viele Filialen ein Ort hat.');
```

Child tables belong to the same module: `'tables' => array('tl_acme_branch', 'tl_acme_branch_hours')`.

## Complete

```bash
composer require "knplabs/knp-menu:^3.1" "symfony/event-dispatcher:^7.4 || ^8.0" "symfony/security-bundle:^7.4 || ^8.0"
```

`src/Controller/Backend/BranchOverviewController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Controller\Backend;

use Acme\BranchBundle\Repository\BranchRepository;
use Contao\CoreBundle\Controller\Backend\AbstractBackendController;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * @internal
 */
#[AsController]
#[Route('%contao.backend.route_prefix%/acme-branch/overview', name: 'acme_branch_overview', defaults: ['_scope' => 'backend'], methods: ['GET'])]
class BranchOverviewController extends AbstractBackendController
{
    public function __construct(private readonly BranchRepository $branchRepository)
    {
    }

    public function __invoke(): Response
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_MODULE, 'acme_branch');

        return $this->render('@Contao/backend/acme_branch_overview.html.twig', [
            'cities' => $this->branchRepository->countByCity(),
        ]);
    }
}
```

`contao/templates/backend/acme_branch_overview.html.twig`:

```twig
{% trans_default_domain 'contao_modules' %}
{% extends '@Contao/be_main.html.twig' %}

{% block main %}
    <main id="main" aria-labelledby="main_headline">
        <div class="content-top">
            <h1 id="main_headline">{{ 'MOD.acme_branch_overview.0'|trans }}</h1>
        </div>
        <div class="content">
            <table class="tl_show">
                {% for city in cities %}
                    <tr>
                        <th scope="row">{{ city.city }}</th>
                        <td>{{ city.count }}</td>
                    </tr>
                {% endfor %}
            </table>
        </div>
    </main>
{% endblock %}
```

`src/EventListener/BranchMenuListener.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\EventListener;

use Acme\BranchBundle\Controller\Backend\BranchOverviewController;
use Contao\CoreBundle\Event\MenuEvent;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * @internal
 */
#[AsEventListener]
class BranchMenuListener
{
    public function __construct(
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function __invoke(MenuEvent $event): void
    {
        $tree = $event->getTree();

        if ('mainMenu' !== $tree->getName() || !$this->security->isGranted(ContaoCorePermissions::USER_CAN_ACCESS_MODULE, 'acme_branch')) {
            return;
        }

        $item = $event->getFactory()->createItem('acme_branch_overview');
        $item->setLabel('MOD.acme_branch_overview.0');
        $item->setExtra('translation_domain', 'contao_modules');
        $item->setUri($this->urlGenerator->generate('acme_branch_overview'));
        $item->setLinkAttribute('class', 'navigation acme-branch-overview');
        $item->setCurrent(BranchOverviewController::class === $this->requestStack->getCurrentRequest()?->attributes->get('_controller'));

        $tree->getChild('content')?->addChild($item);
    }
}
```

`config/services.yaml`:

```yaml
    Acme\BranchBundle\Controller\Backend\BranchOverviewController:
        arguments:
            - '@acme_branch.repository.branch'
        calls:
            - [setContainer, ['@Psr\Container\ContainerInterface']]

    acme_branch.listener.branch_menu:
        class: Acme\BranchBundle\EventListener\BranchMenuListener
        arguments:
            - '@security.helper'
            - '@router'
            - '@request_stack'
```

`config/routes.yaml`:

```yaml
acme_branch_backend:
    resource: ../src/Controller/Backend
    type: attribute
```

The plugin of the Contao Manager has to load `config/routes.yaml`, see [api-controllers.md](api-controllers.md).

## Mistakes

- `'callback' => SomeClass::class` with `BackendModule` for a new page. It works, but has no route and no services.
- A route without `'_scope' => 'backend'`. The firewall of the back end is then not in charge, and nobody has to log in.
- A fixed `/contao` in the path. The prefix is configurable.
- No `setContainer`: "Call to a member function has() on null". Contao only does it for content elements and modules.

## Security

`_scope` only makes sure that somebody is logged in. The controller checks the permission, the menu does not count as
protection. Forms need the hidden field `REQUEST_TOKEN` with `{{ contao.request_token }}`.

## Tests

`tests/EventListener/BranchMenuListenerTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Tests\EventListener;

use Acme\BranchBundle\EventListener\BranchMenuListener;
use Contao\CoreBundle\Event\MenuEvent;
use Knp\Menu\MenuFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class BranchMenuListenerTest extends TestCase
{
    #[DataProvider('menus')]
    public function testAddsTheItem(string $menu, bool $isGranted, int $expected): void
    {
        $factory = new MenuFactory();

        $tree = $factory->createItem($menu);
        $tree->addChild('content');

        $security = $this->createStub(Security::class);
        $security
            ->method('isGranted')
            ->willReturn($isGranted)
        ;

        (new BranchMenuListener($security, $this->createStub(UrlGeneratorInterface::class), new RequestStack()))(new MenuEvent($factory, $tree));

        $this->assertCount($expected, $tree->getChild('content')?->getChildren() ?? []);
    }

    /**
     * @return iterable<string, array{string, bool, int}>
     */
    public static function menus(): iterable
    {
        yield 'main menu' => ['mainMenu', true, 1];
        yield 'no access' => ['mainMenu', false, 0];
        yield 'other menu' => ['headerMenu', true, 0];
    }
}
```

Then open the page in the back end as administrator and as a user without the module.

## Versions

The base class is in `Controller\Backend` since 5.7. Up to 5.6 it was `Controller\AbstractBackendController`.

## Sources

- <https://docs.contao.org/5.x/dev/framework/back-end-modules/>, <https://docs.contao.org/5.x/dev/reference/events/>
- In the core: `src/Controller/Backend/`, `src/EventListener/Menu/`
