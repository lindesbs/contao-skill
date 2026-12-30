# Stimulus controllers

Contao does not load Stimulus in the front end, and the one in the back end cannot be used by others. So a bundle builds
its own file. For a few lines, plain JavaScript in a file of `public/` is enough.

| What | Where |
|---|---|
| Source | `assets/branch-filter.js` |
| Built file, committed | `public/branch-filter.js` |
| Identifier in HTML | With prefix: `acme-branch--filter` |
| URL | `asset('branch-filter.js', 'acme_branch')`, the package is the bundle's prefix |

## Minimal

`package.json`:

```json
{
    "private": true,
    "type": "module",
    "scripts": {
        "build": "esbuild assets/branch-filter.js --bundle --minify --legal-comments=inline --outfile=public/branch-filter.js"
    },
    "devDependencies": {
        "@hotwired/stimulus": "^3.2",
        "esbuild": "^0.28"
    }
}
```

`assets/branch-filter.js`:

```js
import { Application, Controller } from '@hotwired/stimulus';

// Hides the items that do not contain the text of the search field
class BranchFilterController extends Controller {
    static targets = ['query', 'item'];

    filter() {
        const query = this.queryTarget.value.trim().toLowerCase();

        for (const item of this.itemTargets) {
            item.hidden = !item.textContent.toLowerCase().includes(query);
        }
    }
}

Application.start().register('acme-branch--filter', BranchFilterController);
```

```bash
npm install && npm run build
```

Commit `package.json`, `package-lock.json` and `public/branch-filter.js`. Users install the bundle with Composer and do not
run npm. Put `node_modules/` into `.gitignore`.

## Complete

A second template for the [content element](content-elements.md), which editors choose in the field "Template":

`contao/templates/content_element/acme_branch_list/filter.html.twig`:

```twig
{% trans_default_domain 'contao_default' %}
{% extends '@Contao/content_element/acme_branch_list.html.twig' %}

{% set attributes = attrs(attributes|default).set('data-controller', 'acme-branch--filter') %}
{% set branch_attributes = attrs(branch_attributes|default).set('data-acme-branch--filter-target', 'item') %}

{% block content %}
    <label>
        {{ 'MSC.acme_branch_filter'|trans }}
        <input type="search" data-acme-branch--filter-target="query" data-action="acme-branch--filter#filter">
    </label>
    {{ parent() }}
{% endblock %}

{% block script %}
    {% add 'acme_branch_filter' to body %}
        <script src="{{ asset('branch-filter.js', 'acme_branch') }}"></script>
    {% endadd %}
{% endblock %}
```

`contao/languages/en/default.php`:

```php
$GLOBALS['TL_LANG']['MSC']['acme_branch_filter'] = 'Filter branches';
```

`contao/languages/de/default.php`:

```php
$GLOBALS['TL_LANG']['MSC']['acme_branch_filter'] = 'Filialen filtern';
```

The name after `add` makes sure that the file is only loaded once, no matter how many elements there are.

## Mistakes

- Content that only exists with JavaScript. Send complete HTML and let the controller improve it.
- Listeners on `document` or timers without cleaning up in `disconnect()`.
- Texts in the JavaScript file. Pass them as values: `data-acme-branch--filter-empty-value="…"`.
- An outdated file in `public/`, because nobody ran the build. Let CI build it and fail on `git diff --exit-code public`.
- Loading libraries from a CDN. It breaks the content security policy and sends visitors' addresses to others.

## Security

`textContent` instead of `innerHTML`. No inline JavaScript such as `onclick`; Contao can enforce a content security policy.
What is checked in the browser has to be checked on the server again.

## Tests

Try it in the browser with the keyboard, with two elements on one page and with JavaScript switched off. If a controller has
real logic, move it into a function of its own file and test that with `node --test`.

## Versions

The front end is the same in both. The back end replaces parts of the page with Turbo, so use `connect()` there instead of
`DOMContentLoaded`.

## Sources

- <https://stimulus.hotwired.dev/reference/controllers>, <https://docs.contao.org/5.x/dev/framework/asset-management/>
- In the core: `assets/controllers/`
