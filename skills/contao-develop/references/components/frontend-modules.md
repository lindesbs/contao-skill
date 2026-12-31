# Front end modules

Like a [content element](content-elements.md), but created once in the theme and used on many pages. Use a module for what
belongs to the page as a whole, such as navigation or a detail page, and an element for content.

| What | Name |
|---|---|
| Class | `src/Controller/FrontendModule/AcmeBranchReaderController.php` |
| Type, derived from the class | `acme_branch_reader` |
| Template | `contao/templates/frontend_module/acme_branch_reader.html.twig` |
| Palette | `contao/dca/tl_module.php` |
| Label | `$GLOBALS['TL_LANG']['FMD']['acme_branch_reader']` in `modules.php` |

## Minimal

`src/Controller/FrontendModule/AcmeBranchCountController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Controller\FrontendModule;

use Acme\BranchBundle\Repository\BranchRepository;
use Contao\CoreBundle\Controller\FrontendModule\AbstractFrontendModuleController;
use Contao\CoreBundle\DependencyInjection\Attribute\AsFrontendModule;
use Contao\CoreBundle\Twig\FragmentTemplate;
use Contao\ModuleModel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @internal
 */
#[AsFrontendModule(category: 'miscellaneous')]
class AcmeBranchCountController extends AbstractFrontendModuleController
{
    public function __construct(private readonly BranchRepository $branchRepository)
    {
    }

    protected function getResponse(FragmentTemplate $template, ModuleModel $model, Request $request): Response
    {
        $this->tagResponse('contao.db.tl_acme_branch');

        $template->set('count', \count($this->branchRepository->findPublished()));

        return $template->getResponse();
    }
}
```

`contao/templates/frontend_module/acme_branch_count.html.twig`:

```twig
{% extends '@Contao/frontend_module/_base.html.twig' %}

{% block content %}
    <p>{{ count }}</p>
{% endblock %}
```

## Complete

A detail page. The page `branches` with this module answers `/branches/altona`; the part after the page is `auto_item`.

`src/Controller/FrontendModule/AcmeBranchReaderController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Controller\FrontendModule;

use Acme\BranchBundle\Repository\BranchRepository;
use Contao\CoreBundle\Controller\FrontendModule\AbstractFrontendModuleController;
use Contao\CoreBundle\DependencyInjection\Attribute\AsFrontendModule;
use Contao\CoreBundle\Exception\PageNotFoundException;
use Contao\CoreBundle\Twig\FragmentTemplate;
use Contao\Input;
use Contao\ModuleModel;
use Contao\StringUtil;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @internal
 */
#[AsFrontendModule(category: 'miscellaneous')]
class AcmeBranchReaderController extends AbstractFrontendModuleController
{
    public function __construct(private readonly BranchRepository $branchRepository)
    {
    }

    protected function getResponse(FragmentTemplate $template, ModuleModel $model, Request $request): Response
    {
        // Reading auto_item marks it as used, otherwise Contao answers with 404
        $alias = $this->getContaoAdapter(Input::class)->get('auto_item');

        // The page without a branch, so there is nothing to show
        if (!\is_string($alias) || '' === $alias) {
            return new Response();
        }

        if (!$branch = $this->branchRepository->findPublishedByAlias($alias)) {
            throw new PageNotFoundException(\sprintf('The branch "%s" does not exist.', $alias));
        }

        $this->tagResponse('contao.db.tl_acme_branch.'.$branch->id);

        // The title is plain text, but 5.7 stores the name encoded
        $this->getHtmlHeadBag()?->setTitle(StringUtil::revertInputEncoding($branch->name));

        $template->set('branch', $branch);

        return $template->getResponse();
    }
}
```

`contao/templates/frontend_module/acme_branch_reader.html.twig`:

```twig
{% trans_default_domain 'contao_default' %}
{% extends '@Contao/frontend_module/_base.html.twig' %}

{% block content %}
    <h1>{{ branch.name }}</h1>
    <p>{{ branch.city }}</p>
    {% if branch.phone %}
        <p>{{ 'MSC.acme_branch_phone'|trans }}: <a href="{{ branch.phone|acme_branch_phone_uri }}">{{ branch.phone }}</a></p>
    {% endif %}
{% endblock %}
```

`contao/dca/tl_module.php`:

```php
<?php

$GLOBALS['TL_DCA']['tl_module']['palettes']['acme_branch_count'] = '{title_legend},name,headline,type;{template_legend:hide},customTpl;{protected_legend:hide},protected;{expert_legend:hide},cssID';
$GLOBALS['TL_DCA']['tl_module']['palettes']['acme_branch_reader'] = '{title_legend},name,headline,type;{template_legend:hide},customTpl;{protected_legend:hide},protected;{expert_legend:hide},cssID';
```

`contao/languages/en/modules.php`:

```php
<?php

$GLOBALS['TL_LANG']['FMD']['acme_branch_count'] = array('Number of branches', 'Shows the number of published branches.');
$GLOBALS['TL_LANG']['FMD']['acme_branch_reader'] = array('Branch reader', 'Shows a single branch.');
```

`contao/languages/de/modules.php`:

```php
<?php

$GLOBALS['TL_LANG']['FMD']['acme_branch_count'] = array('Zahl der Filialen', 'Zeigt die Zahl der veröffentlichten Filialen.');
$GLOBALS['TL_LANG']['FMD']['acme_branch_reader'] = array('Filialleser', 'Zeigt eine einzelne Filiale.');
```

`config/services.yaml`:

```yaml
    Acme\BranchBundle\Controller\FrontendModule\AcmeBranchCountController:
        arguments:
            - '@acme_branch.repository.branch'

    Acme\BranchBundle\Controller\FrontendModule\AcmeBranchReaderController:
        arguments:
            - '@acme_branch.repository.branch'
```

## Mistakes

- An unknown record with status 200 and an error text. Search engines index it. Throw `PageNotFoundException`.
- Reading `auto_item` in a module that is on every page. Wrong URLs then no longer give a 404; pass `true` as the third
  argument of `Input::get()` there.
- A form with its own token. Contao checks `REQUEST_TOKEN` in every POST request of the front end, so output
  `{{ contao.request_token }}` in a hidden field of that name.

## Security

Only query published records, also in the detail view. An alias from the URL is a parameter, never part of the SQL.

## Tests

In a real Contao: known alias, unknown alias (404), unpublished branch (404), no alias (empty). The first three depend on
the page, so call them through its URL.

## Versions

`Input::get()` is deprecated from 6.0 on, except for `auto_item`. Read other parameters from `$request->query`.

## Sources

- <https://docs.contao.org/5.x/dev/framework/front-end-modules/>, <https://docs.contao.org/5.x/dev/framework/routing/>
- In the core: `src/Controller/FrontendModule/`
