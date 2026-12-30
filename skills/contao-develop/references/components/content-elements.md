# Content elements

A fragment controller, a palette, a template and a label.

| What | Name |
|---|---|
| Class | `src/Controller/ContentElement/AcmeBranchListController.php` |
| Type, derived from the class | `acme_branch_list` |
| Template | `contao/templates/content_element/acme_branch_list.html.twig` |
| Palette | `contao/dca/tl_content.php` |
| Label | `$GLOBALS['TL_LANG']['CTE']['acme_branch_list']` |

The type is stored in the database. Once published, it stays, even if the class gets another name:
`#[AsContentElement('acme_branch_list')]`.

## Minimal

An element without settings of its own:

`src/Controller/ContentElement/AcmeBranchCitiesController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Controller\ContentElement;

use Acme\BranchBundle\Repository\BranchRepository;
use Contao\ContentModel;
use Contao\CoreBundle\Controller\ContentElement\AbstractContentElementController;
use Contao\CoreBundle\DependencyInjection\Attribute\AsContentElement;
use Contao\CoreBundle\Twig\FragmentTemplate;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @internal
 */
#[AsContentElement(category: 'includes')]
class AcmeBranchCitiesController extends AbstractContentElementController
{
    public function __construct(private readonly BranchRepository $branchRepository)
    {
    }

    protected function getResponse(FragmentTemplate $template, ContentModel $model, Request $request): Response
    {
        $this->tagResponse('contao.db.tl_acme_branch');

        $template->set('cities', $this->branchRepository->countByCity());

        return $template->getResponse();
    }
}
```

`contao/templates/content_element/acme_branch_cities.html.twig`:

```twig
{% extends '@Contao/content_element/_base.html.twig' %}

{% block content %}
    <ul>
        {% for city in cities %}
            <li>{{ city.city }} ({{ city.count }})</li>
        {% endfor %}
    </ul>
{% endblock %}
```

`contao/dca/tl_content.php`:

```php
$GLOBALS['TL_DCA']['tl_content']['palettes']['acme_branch_cities'] = '{type_legend},type,headline,title;{template_legend:hide},customTpl;{protected_legend:hide},protected;{expert_legend:hide},cssID;{invisible_legend:hide},invisible,start,stop';
```

`config/services.yaml`:

```yaml
    Acme\BranchBundle\Controller\ContentElement\AcmeBranchCitiesController:
        arguments:
            - '@acme_branch.repository.branch'
```

## Complete

With a setting, whose options come from the repository:

`src/Controller/ContentElement/AcmeBranchListController.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Controller\ContentElement;

use Acme\BranchBundle\Repository\BranchRepository;
use Contao\ContentModel;
use Contao\CoreBundle\Controller\ContentElement\AbstractContentElementController;
use Contao\CoreBundle\DependencyInjection\Attribute\AsContentElement;
use Contao\CoreBundle\Twig\FragmentTemplate;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @internal
 */
#[AsContentElement(category: 'includes')]
class AcmeBranchListController extends AbstractContentElementController
{
    public function __construct(private readonly BranchRepository $branchRepository)
    {
    }

    protected function getResponse(FragmentTemplate $template, ContentModel $model, Request $request): Response
    {
        $city = \is_string($model->acme_branch_city) ? $model->acme_branch_city : '';

        // A new branch has to appear in the list, so tag it with the table
        $this->tagResponse('contao.db.tl_acme_branch');

        $template->set('city', $city);
        $template->set('branches', $this->branchRepository->findPublished($city));

        return $template->getResponse();
    }
}
```

`src/EventListener/DataContainer/ContentBranchCityListener.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\EventListener\DataContainer;

use Acme\BranchBundle\Dto\CityCount;
use Acme\BranchBundle\Repository\BranchRepository;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;

/**
 * @internal
 */
#[AsCallback(table: 'tl_content', target: 'fields.acme_branch_city.options')]
class ContentBranchCityListener
{
    public function __construct(private readonly BranchRepository $branchRepository)
    {
    }

    /**
     * @return list<string>
     */
    public function __invoke(): array
    {
        return array_map(static fn (CityCount $city) => $city->city, $this->branchRepository->countByCity());
    }
}
```

`contao/templates/content_element/acme_branch_list.html.twig`:

```twig
{% trans_default_domain 'contao_default' %}
{% extends '@Contao/content_element/_base.html.twig' %}

{% block content %}
    {% if branches %}
        <ul{% block list_attributes %}{{ attrs(list_attributes|default) }}{% endblock %}>
            {% for branch in branches %}
                {% block branch %}
                    <li{{ attrs(branch_attributes|default) }}>
                        <strong>{{ branch.name }}</strong> {{ branch.city }}
                        {% if branch.phone %}
                            {{ 'MSC.acme_branch_phone'|trans }}: <a href="{{ branch.phone|acme_branch_phone_uri }}">{{ branch.phone }}</a>
                        {% endif %}
                    </li>
                {% endblock %}
            {% endfor %}
        </ul>
    {% else %}
        <p>{{ 'MSC.acme_branch_empty'|trans([city]) }}</p>
    {% endif %}
{% endblock %}
```

The filter `acme_branch_phone_uri` comes from [twig.md](twig.md).

`contao/dca/tl_content.php`:

```php
$GLOBALS['TL_DCA']['tl_content']['palettes']['acme_branch_list'] = '{type_legend},type,headline,title;{include_legend},acme_branch_city;{template_legend:hide},customTpl;{protected_legend:hide},protected;{expert_legend:hide},cssID;{invisible_legend:hide},invisible,start,stop';

$GLOBALS['TL_DCA']['tl_content']['fields']['acme_branch_city'] = array
(
	'inputType'               => 'select',
	'eval'                    => array('includeBlankOption'=>true, 'chosen'=>true, 'tl_class'=>'w50'),
	'sql'                     => array('type'=>'string', 'length'=>255, 'default'=>'')
);
```

`contao/languages/en/tl_content.php`:

```php
<?php

$GLOBALS['TL_LANG']['tl_content']['acme_branch_city'] = array('City', 'Only show branches in this city.');
```

`contao/languages/de/tl_content.php`:

```php
<?php

$GLOBALS['TL_LANG']['tl_content']['acme_branch_city'] = array('Ort', 'Nur Filialen in diesem Ort anzeigen.');
```

`contao/languages/en/default.php`:

```php
$GLOBALS['TL_LANG']['CTE']['acme_branch_cities'] = array('Cities with branches', 'Lists the cities and the number of their branches.');
$GLOBALS['TL_LANG']['CTE']['acme_branch_list'] = array('Branches', 'Lists the published branches.');
```

`contao/languages/de/default.php`:

```php
$GLOBALS['TL_LANG']['CTE']['acme_branch_cities'] = array('Orte mit Filialen', 'Listet die Orte und die Zahl ihrer Filialen auf.');
$GLOBALS['TL_LANG']['CTE']['acme_branch_list'] = array('Filialen', 'Listet die veröffentlichten Filialen auf.');
```

`config/services.yaml`:

```yaml
    Acme\BranchBundle\Controller\ContentElement\AcmeBranchListController:
        arguments:
            - '@acme_branch.repository.branch'

    acme_branch.listener.data_container.content_branch_city:
        class: Acme\BranchBundle\EventListener\DataContainer\ContentBranchCityListener
        arguments:
            - '@acme_branch.repository.branch'
```

## Mistakes

- Palette without `customTpl`, `protected`, `cssID` and `invisible,start,stop`. Editors expect them in every element.
- No cache tag: the page shows the old list until its cache expires. A tag only for the records shown is not enough, new
  ones have none yet. See also `BranchCacheTagListener` in [callbacks.md](callbacks.md).
- Template in a subfolder without the file `contao/templates/.twig-root`: "Unable to find template".
- Changing variables or blocks of a published template. Users override them.

## Security

Twig escapes. Use `|sanitize_html('contao')` for HTML from the editor and never `|raw`.

## Tests

The controller only connects things, so test repository and services. Render the element in a real Contao with values that
contain `<`, `&` and umlauts, and look at the HTML. `smoke.php` renders every element once without settings.

## Versions

Controller and template are the same in 5.7 and 6.0. The field needs its `sql` key, otherwise the value ends up in `jsonData`.

## Sources

- <https://docs.contao.org/5.x/dev/framework/content-elements/>, <https://docs.contao.org/5.x/dev/framework/caching/>
- In the core: `src/Controller/ContentElement/`, `contao/templates/content_element/`
