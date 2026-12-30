# Insert tags

For editors, to put a value into any text. Not a replacement for a content element.

| What | Name |
|---|---|
| Class | `src/InsertTag/BranchInsertTag.php` |
| Tag | With prefix: `{{acme_branch::3::name}}` |
| Service ID | `acme_branch.insert_tag.branch` |

## Minimal

`src/InsertTag/BranchCountInsertTag.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\InsertTag;

use Acme\BranchBundle\Repository\BranchRepository;
use Contao\CoreBundle\DependencyInjection\Attribute\AsInsertTag;
use Contao\CoreBundle\InsertTag\InsertTagResult;
use Contao\CoreBundle\InsertTag\OutputType;
use Contao\CoreBundle\InsertTag\ResolvedInsertTag;
use Contao\CoreBundle\InsertTag\Resolver\InsertTagResolverNestedResolvedInterface;

/**
 * @internal
 */
#[AsInsertTag('acme_branch_count')]
class BranchCountInsertTag implements InsertTagResolverNestedResolvedInterface
{
    public function __construct(private readonly BranchRepository $branchRepository)
    {
    }

    public function __invoke(ResolvedInsertTag $insertTag): InsertTagResult
    {
        $count = \count($this->branchRepository->findPublished());

        return new InsertTagResult((string) $count, OutputType::text, cacheTags: ['contao.db.tl_acme_branch']);
    }
}
```

## Complete

With parameters, all of which come from the editor:

`src/InsertTag/BranchInsertTag.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\InsertTag;

use Acme\BranchBundle\Repository\BranchRepository;
use Contao\CoreBundle\DependencyInjection\Attribute\AsInsertTag;
use Contao\CoreBundle\InsertTag\InsertTagResult;
use Contao\CoreBundle\InsertTag\OutputType;
use Contao\CoreBundle\InsertTag\ResolvedInsertTag;
use Contao\CoreBundle\InsertTag\Resolver\InsertTagResolverNestedResolvedInterface;

/**
 * Handles {{acme_branch::<id>}} and {{acme_branch::<id>::name|city|phone}}.
 *
 * @internal
 */
#[AsInsertTag('acme_branch')]
class BranchInsertTag implements InsertTagResolverNestedResolvedInterface
{
    public function __construct(private readonly BranchRepository $branchRepository)
    {
    }

    public function __invoke(ResolvedInsertTag $insertTag): InsertTagResult
    {
        $id = (int) $insertTag->getParameters()->get(0);
        $branch = $this->branchRepository->findPublishedById($id);

        $value = match ($insertTag->getParameters()->get(1) ?? 'name') {
            'name' => $branch?->name,
            'city' => $branch?->city,
            'phone' => $branch?->phone,
            default => null,
        };

        // Tag it even if there is no result, the branch may be published later
        return new InsertTagResult($value ?? '', OutputType::text, cacheTags: ['contao.db.tl_acme_branch.'.$id]);
    }
}
```

`config/services.yaml`:

```yaml
    acme_branch.insert_tag.branch_count:
        class: Acme\BranchBundle\InsertTag\BranchCountInsertTag
        arguments:
            - '@acme_branch.repository.branch'

    acme_branch.insert_tag.branch:
        class: Acme\BranchBundle\InsertTag\BranchInsertTag
        arguments:
            - '@acme_branch.repository.branch'
```

For a pair of tags with text in between there is `#[AsBlockInsertTag]`, for flags such as `{{…|my_flag}}`
`#[AsInsertTagFlag]`. Set `asFragment: true` if the value must not be cached with the page.

## Mistakes

- The hook `replaceInsertTags`. It is the old way.
- An exception for a wrong parameter. One typo of an editor then breaks the whole page. Return an empty result.
- `OutputType::html` for text. It switches off escaping.
- Reading a column whose name is the parameter. `{{acme_branch::3::secret}}` then shows everything.

## Security

Visitors can cause insert tags as well, if their input ends up in a text that Contao parses. So only return what everybody
may see, only published records, and only fields from a fixed list.

## Tests

`tests/InsertTag/BranchInsertTagTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Tests\InsertTag;

use Acme\BranchBundle\Dto\Branch;
use Acme\BranchBundle\InsertTag\BranchInsertTag;
use Acme\BranchBundle\Repository\BranchRepository;
use Contao\CoreBundle\InsertTag\ResolvedInsertTag;
use Contao\CoreBundle\InsertTag\ResolvedParameters;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BranchInsertTagTest extends TestCase
{
    /**
     * @param list<string> $parameters
     */
    #[DataProvider('parameters')]
    public function testReplacesTheTag(array $parameters, string $value, string $cacheTag): void
    {
        $repository = $this->createStub(BranchRepository::class);
        $repository
            ->method('findPublishedById')
            ->willReturnCallback(static fn (int $id): Branch|null => 3 === $id ? new Branch(3, 'Altona', 'altona', 'Hamburg', '040') : null)
        ;

        $result = (new BranchInsertTag($repository))(new ResolvedInsertTag('acme_branch', new ResolvedParameters($parameters), []));

        $this->assertSame($value, $result->getValue());
        $this->assertSame([$cacheTag], $result->getCacheTags());
    }

    /**
     * @return iterable<string, array{list<string>, string, string}>
     */
    public static function parameters(): iterable
    {
        yield 'name' => [['3'], 'Altona', 'contao.db.tl_acme_branch.3'];
        yield 'city' => [['3', 'city'], 'Hamburg', 'contao.db.tl_acme_branch.3'];
        yield 'unknown field' => [['3', 'secret'], '', 'contao.db.tl_acme_branch.3'];
        yield 'unknown branch' => [['4'], '', 'contao.db.tl_acme_branch.4'];
        yield 'no parameter' => [[], '', 'contao.db.tl_acme_branch.0'];
    }
}
```

In a real Contao with `probe.php`: `$container->get('contao.insert_tag.parser')->replaceInline('{{acme_branch::3}}')`.

## Versions

The classes are the same in both. `OutputType::text` is escaped without encoding twice in 5.7, so it also fits the encoded
values there.

## Sources

- <https://docs.contao.org/5.x/dev/framework/insert-tags/>
- In the core: `src/InsertTag/Resolver/`
