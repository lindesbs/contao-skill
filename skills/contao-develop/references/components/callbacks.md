# DCA callbacks

Logic for a table goes into listeners, one class per task.

| What | Where |
|---|---|
| Class | `src/EventListener/DataContainer/<Subject><Task>Listener.php` |
| Service ID | `acme_branch.listener.data_container.<subject>_<task>` |
| Registration | `#[AsCallback(table: …, target: …)]` with `autoconfigure: true` |

`target` is the path in the DCA without `_callback`. What Contao passes and expects back:

| Target | Arguments | Returns |
|---|---|---|
| `config.onload`, `config.onsubmit` | `DataContainer $dc` | – |
| `config.ondelete` | `DataContainer $dc, int $undoId` | – |
| `config.oncopy` | `int $insertId, DataContainer $dc` | – |
| `config.oncreate` | `string $table, int $insertId, array $set, DataContainer $dc` | – |
| `config.oninvalidate_cache_tags` | `DataContainer $dc, array $tags` | `array` |
| `list.label.label` | `array $row, string $label, DataContainer $dc, array $labels` | `string` or `array`, see Versions |
| `list.sorting.header` | `array $labels, DataContainer $dc` | `array` |
| `list.operations.<name>.button` | `DataContainerOperation $operation` | – |
| `fields.<name>.options` | `DataContainer $dc` | `array` |
| `fields.<name>.load`, `fields.<name>.save` | `mixed $value, DataContainer $dc` | the value |

## Minimal

`src/EventListener/DataContainer/BranchCityListener.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\EventListener\DataContainer;

use Acme\BranchBundle\Service\CityNormalizer;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;

/**
 * @internal
 */
#[AsCallback(table: 'tl_acme_branch', target: 'fields.city.save')]
class BranchCityListener
{
    public function __construct(private readonly CityNormalizer $cityNormalizer)
    {
    }

    public function __invoke(mixed $value): mixed
    {
        return \is_string($value) ? $this->cityNormalizer->normalize($value) : $value;
    }
}
```

`config/services.yaml`:

```yaml
    acme_branch.listener.data_container.branch_city:
        class: Acme\BranchBundle\EventListener\DataContainer\BranchCityListener
        arguments:
            - '@acme_branch.city_normalizer'
```

## Complete

An alias that is generated and checked:

`src/EventListener/DataContainer/BranchAliasListener.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\EventListener\DataContainer;

use Acme\BranchBundle\Repository\BranchRepository;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\CoreBundle\Slug\Slug;
use Contao\DataContainer;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @internal
 */
#[AsCallback(table: 'tl_acme_branch', target: 'fields.alias.save')]
class BranchAliasListener
{
    public function __construct(
        private readonly BranchRepository $branchRepository,
        private readonly Slug $slug,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(mixed $value, DataContainer $dc): string
    {
        $id = (int) $dc->id;
        $alias = \is_string($value) ? $value : '';
        $aliasExists = fn (string $alias): bool => $this->branchRepository->aliasExists($alias, $id);

        if ('' === $alias) {
            $name = $dc->getCurrentRecord()['name'] ?? null;

            return $this->slug->generate(\is_string($name) ? $name : '', [], $aliasExists);
        }

        // Contao shows the message of an exception next to the field
        if ($aliasExists($alias)) {
            throw new \RuntimeException($this->translator->trans('ERR.aliasExists', [$alias], 'contao_default'));
        }

        return $alias;
    }
}
```

When an editor saves, Contao only invalidates the cache tag of this one record. A cached list would not show a new
branch, so add the tag of the table:

`src/EventListener/DataContainer/BranchCacheTagListener.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\EventListener\DataContainer;

use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\DataContainer;

/**
 * @internal
 */
#[AsCallback(table: 'tl_acme_branch', target: 'config.oninvalidate_cache_tags')]
class BranchCacheTagListener
{
    /**
     * @param list<string> $tags
     *
     * @return list<string>
     */
    public function __invoke(DataContainer $dc, array $tags): array
    {
        return [...$tags, 'contao.db.tl_acme_branch'];
    }
}
```

`config/services.yaml`:

```yaml
    acme_branch.listener.data_container.branch_alias:
        class: Acme\BranchBundle\EventListener\DataContainer\BranchAliasListener
        arguments:
            - '@acme_branch.repository.branch'
            - '@contao.slug'
            - '@translator'

    acme_branch.listener.data_container.branch_cache_tag:
        class: Acme\BranchBundle\EventListener\DataContainer\BranchCacheTagListener
```

## Mistakes

- A `save` callback without `return`: the field is emptied.
- `$dc->activeRecord` instead of `$dc->getCurrentRecord()`.
- A closure or function in the DCA file, or an additional entry in `$GLOBALS['TL_DCA']`: the callback runs twice.
- Expecting `save` when a record is created by code. Callbacks only run in the back end, so an importer has to call the
  service itself.

## Security

- `onload` also runs for users without access. Check permissions in a [voter](security.md), not by hiding buttons.
- Text in `label` ends up in HTML. Escape what an editor typed as described under Versions.

## Tests

`tests/EventListener/DataContainer/BranchListenersTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Tests\EventListener\DataContainer;

use Acme\BranchBundle\EventListener\DataContainer\BranchAliasListener;
use Acme\BranchBundle\EventListener\DataContainer\BranchCacheTagListener;
use Acme\BranchBundle\EventListener\DataContainer\BranchCityListener;
use Acme\BranchBundle\Repository\BranchRepository;
use Acme\BranchBundle\Service\CityNormalizer;
use Contao\CoreBundle\Slug\Slug;
use Contao\DataContainer;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

class BranchListenersTest extends TestCase
{
    public function testNormalizesTheCity(): void
    {
        $listener = new BranchCityListener(new CityNormalizer());

        $this->assertSame('Bad Homburg', $listener(' Bad  Homburg'));
        $this->assertNull($listener(null));
    }

    public function testGeneratesTheAliasFromTheName(): void
    {
        $this->assertSame('slug-of-Altona', $this->createAliasListener(false)('', $this->createDataContainer()));
        $this->assertSame('own', $this->createAliasListener(false)('own', $this->createDataContainer()));
    }

    public function testRefusesAnAliasThatIsTaken(): void
    {
        $this->expectExceptionObject(new \RuntimeException('ERR.aliasExists'));

        $this->createAliasListener(true)('own', $this->createDataContainer());
    }

    public function testInvalidatesTheListsAsWell(): void
    {
        $tags = (new BranchCacheTagListener())($this->createDataContainer(), ['contao.db.tl_acme_branch.1']);

        $this->assertSame(['contao.db.tl_acme_branch.1', 'contao.db.tl_acme_branch'], $tags);
    }

    private function createAliasListener(bool $aliasExists): BranchAliasListener
    {
        $repository = $this->createStub(BranchRepository::class);
        $repository
            ->method('aliasExists')
            ->willReturn($aliasExists)
        ;

        $slug = $this->createStub(Slug::class);
        $slug
            ->method('generate')
            ->willReturnCallback(static fn (string $text): string => 'slug-of-'.$text)
        ;

        $translator = $this->createStub(TranslatorInterface::class);
        $translator
            ->method('trans')
            ->willReturnArgument(0)
        ;

        return new BranchAliasListener($repository, $slug, $translator);
    }

    private function createDataContainer(): DataContainer
    {
        $dc = $this->createStub(DataContainer::class);
        $dc
            ->method('getCurrentRecord')
            ->willReturn(['name' => 'Altona'])
        ;

        return $dc;
    }
}
```

## Versions

- HTML from `list.label.label`: 6.0 encodes a string and wants a `RecordLabel`, which does not exist in 5.7. The solution
  for both is in [version-traps.md](../version-traps.md).
- `child_record_callback` is gone in 6.0, use `list.label.label`.

## Sources

- <https://docs.contao.org/5.x/dev/reference/dca/callbacks/>
- In the core: `contao/drivers/DC_Table.php` and `contao/classes/DataContainer.php` show how each callback is called
