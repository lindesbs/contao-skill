# Twig: filters, functions, templates

Formatting belongs into a Twig filter or function, so that users can use it in their own templates as well.

| What | Where |
|---|---|
| Class | `src/Twig/<Subject>Extension.php`, or the attribute directly at a method of an existing service |
| Name in Twig | With prefix: `acme_branch_phone_uri` |
| Template | `contao/templates/`, in Twig `@Contao/…` |

## Minimal

`src/Twig/PhoneExtension.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Twig;

use Contao\StringUtil;
use Twig\Attribute\AsTwigFilter;

/**
 * @internal
 */
class PhoneExtension
{
    #[AsTwigFilter('acme_branch_phone_uri')]
    public function getUri(string $phone): string
    {
        // 5.7 stores brackets encoded
        $phone = trim(StringUtil::revertInputEncoding($phone));

        // The zero in "+49 (0)30" is only for calls within the country
        if (str_starts_with($phone, '+')) {
            $phone = str_replace('(0)', '', $phone);
        }

        return 'tel:'.preg_replace('/(?!^\+)\D/', '', $phone);
    }
}
```

`config/services.yaml`:

```yaml
    acme_branch.twig.phone_extension:
        class: Acme\BranchBundle\Twig\PhoneExtension
```

It needs no `extends AbstractExtension` and no tag, `autoconfigure: true` finds the attribute.

## Complete

A function that needs a service:

`src/Twig/BranchExtension.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Twig;

use Acme\BranchBundle\Dto\Branch;
use Acme\BranchBundle\Repository\BranchRepository;
use Twig\Attribute\AsTwigFunction;

/**
 * @internal
 */
class BranchExtension
{
    public function __construct(private readonly BranchRepository $branchRepository)
    {
    }

    #[AsTwigFunction('acme_branch')]
    public function getBranch(int $id): Branch|null
    {
        return $this->branchRepository->findPublishedById($id);
    }
}
```

`config/services.yaml`:

```yaml
    acme_branch.twig.branch_extension:
        class: Acme\BranchBundle\Twig\BranchExtension
        arguments:
            - '@acme_branch.repository.branch'
```

```twig
{% set branch = acme_branch(3) %}
{% if branch %}<a href="{{ branch.phone|acme_branch_phone_uri }}">{{ branch.name }}</a>{% endif %}
```

Templates extend `@Contao/…`, never `@Contao_AcmeBranchBundle/…`, otherwise overrides of the user are skipped. Put what
users will want to change into blocks and attributes, as in [content-elements.md](content-elements.md).

## Mistakes

- `is_safe: ['html']` on a filter that puts input into HTML without escaping it.
- A filter without prefix. The second extension with the same name wins without notice.
- Database queries in a function that is called in a loop. Get the list in the controller.
- Constants, `$GLOBALS` or static calls in a template. That is what the function is for.

## Security

The output of filters and functions is escaped. Leave it that way: return text, not HTML. A URL from user input needs a
check of its scheme, escaping does not stop `javascript:`.

## Tests

`tests/Twig/PhoneExtensionTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Tests\Twig;

use Acme\BranchBundle\Twig\PhoneExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneExtensionTest extends TestCase
{
    #[DataProvider('phoneNumbers')]
    public function testGetsTheUri(string $phone, string $uri): void
    {
        $this->assertSame($uri, (new PhoneExtension())->getUri($phone));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function phoneNumbers(): iterable
    {
        yield 'international' => ['+49 (0)30 / 12-34', 'tel:+49301234'];
        yield 'encoded as in 5.7' => ['+49 &#40;0&#41;30 1234', 'tel:+49301234'];
        yield 'national' => ['(0)30 1234', 'tel:0301234'];
        yield 'no number' => ['javascript:alert()', 'tel:'];
    }
}
```

## Versions

The attributes need Twig 3.21, which both versions have. Templates ending in `.html5` are gone in 6.0.

## Sources

- <https://docs.contao.org/5.x/dev/framework/templates/>,
  <https://docs.contao.org/5.x/dev/framework/templates/creating-templates/>, <https://symfony.com/doc/current/templates.html>
- In the core: `src/Twig/`, `contao/templates/`
