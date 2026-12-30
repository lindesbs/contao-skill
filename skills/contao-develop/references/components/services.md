# Services, repositories, DTOs, models

Everything with behaviour is a service. The rules are in [architecture.md](../architecture.md), this is how it looks.
The other pages in this directory use the classes below.

| What | Where | Service ID |
|---|---|---|
| Service | `src/Service/CityNormalizer.php` | `acme_branch.city_normalizer` |
| Repository, one per table | `src/Repository/BranchRepository.php` | `acme_branch.repository.branch` |
| DTO | `src/Dto/Branch.php` | none |
| Model, only if needed | `src/Model/BranchModel.php` | none |

## Minimal

`src/Service/CityNormalizer.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Service;

class CityNormalizer
{
    public function normalize(string $city): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_scrub($city)));
    }
}
```

`config/services.yaml`:

```yaml
    acme_branch.city_normalizer:
        class: Acme\BranchBundle\Service\CityNormalizer
```

## Complete

One DTO for reading, one for writing. They differ, because a new record has no ID yet.

`src/Dto/Branch.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Dto;

final readonly class Branch
{
    public function __construct(
        public int $id,
        public string $name,
        public string $alias,
        public string $city,
        public string $phone,
    ) {
    }
}
```

`src/Dto/NewBranch.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Dto;

final readonly class NewBranch
{
    public function __construct(
        public string $name,
        public string $city,
        public string $phone = '',
    ) {
    }
}
```

`src/Dto/CityCount.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Dto;

final readonly class CityCount
{
    public function __construct(
        public string $city,
        public int $count,
    ) {
    }
}
```

`src/Repository/BranchRepository.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Repository;

use Acme\BranchBundle\Dto\Branch;
use Acme\BranchBundle\Dto\CityCount;
use Acme\BranchBundle\Dto\NewBranch;
use Contao\CoreBundle\DataContainer\RecordLabel;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\Input;
use Contao\InputEncodingMode;
use Doctrine\DBAL\Connection;

/**
 * @internal
 */
class BranchRepository
{
    private const COLUMNS = 'id, name, alias, city, phone';

    public function __construct(
        private readonly Connection $connection,
        private readonly ContaoFramework $framework,
    ) {
    }

    /**
     * @return list<Branch>
     */
    public function findPublished(string $city = ''): array
    {
        return $this->fetch('published = 1 AND (:city = \'\' OR city = :city) ORDER BY city, name', ['city' => $city]);
    }

    public function findPublishedById(int $id): Branch|null
    {
        return $this->fetch('published = 1 AND id = :id', ['id' => $id])[0] ?? null;
    }

    public function findPublishedByAlias(string $alias): Branch|null
    {
        return $this->fetch('published = 1 AND alias = :alias', ['alias' => $alias])[0] ?? null;
    }

    /**
     * @return list<string>
     */
    public function findCities(): array
    {
        /** @var list<string> */
        return $this->connection->fetchFirstColumn('SELECT DISTINCT city FROM tl_acme_branch ORDER BY city');
    }

    /**
     * @return list<CityCount>
     */
    public function countByCity(): array
    {
        /** @var list<array{city: string, amount: int|string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT city, COUNT(*) AS amount FROM tl_acme_branch WHERE published = 1 GROUP BY city ORDER BY city',
        );

        return array_map(static fn (array $row) => new CityCount($row['city'], (int) $row['amount']), $rows);
    }

    public function countUnpublished(): int
    {
        /** @var int|string $count */
        $count = $this->connection->fetchOne('SELECT COUNT(*) FROM tl_acme_branch WHERE published = 0');

        return (int) $count;
    }

    public function aliasExists(string $alias, int $exceptId = 0): bool
    {
        return false !== $this->connection->fetchOne(
            'SELECT id FROM tl_acme_branch WHERE alias = ? AND id != ?',
            [$alias, $exceptId],
        );
    }

    public function exists(NewBranch $branch): bool
    {
        return false !== $this->connection->fetchOne(
            'SELECT id FROM tl_acme_branch WHERE name = ? AND city = ?',
            [$this->encode($branch->name), $this->encode($branch->city)],
        );
    }

    public function add(NewBranch $branch, string $alias): int
    {
        $this->connection->insert('tl_acme_branch', [
            'tstamp' => time(),
            'name' => $this->encode($branch->name),
            'alias' => $alias,
            'city' => $this->encode($branch->city),
            'phone' => $this->encode($branch->phone),
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param array<string, int|string> $parameters
     *
     * @return list<Branch>
     */
    private function fetch(string $condition, array $parameters): array
    {
        /** @var list<array{id: int|string, name: string, alias: string, city: string, phone: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM tl_acme_branch WHERE '.$condition,
            $parameters,
        );

        return array_map(
            static fn (array $row) => new Branch((int) $row['id'], $row['name'], $row['alias'], $row['city'], $row['phone']),
            $rows,
        );
    }

    /**
     * Up to 5.7 Contao expects encoded values in the database, from 6.0 on raw ones.
     * RecordLabel only exists from 6.0 on.
     */
    private function encode(string $value): string
    {
        if (class_exists(RecordLabel::class)) {
            return $value;
        }

        $this->framework->initialize();

        return $this->framework->getAdapter(Input::class)->encodeInput($value, InputEncodingMode::encodeAll);
    }
}
```

`config/services.yaml`:

```yaml
    acme_branch.repository.branch:
        class: Acme\BranchBundle\Repository\BranchRepository
        arguments:
            - '@database_connection'
            - '@contao.framework'
```

A service for the task, which every entry point uses: form, API, command, message. That is why the checks are here.

`src/Exception/InvalidBranchException.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Exception;

class InvalidBranchException extends \InvalidArgumentException
{
}
```

`src/Service/BranchCreator.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Service;

use Acme\BranchBundle\Dto\NewBranch;
use Acme\BranchBundle\Exception\InvalidBranchException;
use Acme\BranchBundle\Repository\BranchRepository;
use Contao\CoreBundle\Slug\Slug;

class BranchCreator
{
    public function __construct(
        private readonly BranchRepository $branchRepository,
        private readonly CityNormalizer $cityNormalizer,
        private readonly Slug $slug,
    ) {
    }

    /**
     * Expects plain text and creates an unpublished branch.
     *
     * @return int|null the ID, or null if the branch already exists
     *
     * @throws InvalidBranchException
     */
    public function create(NewBranch $branch): int|null
    {
        $branch = new NewBranch(trim($branch->name), $this->cityNormalizer->normalize($branch->city), trim($branch->phone));

        // The limits are those of the DCA
        foreach (['name' => [$branch->name, 1, 255], 'city' => [$branch->city, 1, 255], 'phone' => [$branch->phone, 0, 64]] as $field => [$value, $min, $max]) {
            if (!mb_check_encoding($value, 'UTF-8') || mb_strlen($value) < $min || mb_strlen($value) > $max) {
                throw new InvalidBranchException(\sprintf('The field "%s" must have %d to %d characters in UTF-8.', $field, $min, $max));
            }
        }

        if ($this->branchRepository->exists($branch)) {
            return null;
        }

        return $this->branchRepository->add(
            $branch,
            $this->slug->generate($branch->name, [], fn (string $alias): bool => $this->branchRepository->aliasExists($alias)),
        );
    }
}
```

`config/services.yaml`:

```yaml
    acme_branch.branch_creator:
        class: Acme\BranchBundle\Service\BranchCreator
        arguments:
            - '@acme_branch.repository.branch'
            - '@acme_branch.city_normalizer'
            - '@contao.slug'
```

**A model** is only needed if code of the core works with your records, for example `ContentUrlResolverInterface`, or if
the table has virtual fields. Then it stays inside the repository:

`src/Model/BranchModel.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Model;

use Contao\Model;

/**
 * @property int    $id
 * @property string $name
 */
class BranchModel extends Model
{
    protected static $strTable = 'tl_acme_branch';
}
```

`contao/config/config.php`:

```php
$GLOBALS['TL_MODELS']['tl_acme_branch'] = Acme\BranchBundle\Model\BranchModel::class;
```

## Mistakes

- Keeping a result in a property. In a long-running worker it is still there for the next message. Implement
  `ResetInterface` if you cannot do without.
- Services that nobody uses. Symfony removes private ones from the container, so you do not notice a typo in them.
- `published` compared with `'1'` in PHP: the type depends on version and driver. Compare it in SQL.

## Security

Values only as parameters. `$condition` above is written in the class and never comes from outside; keep that `private`.

## Tests

Repositories against SQLite in memory: fast, and the SQL is really executed.

`tests/Repository/BranchRepositoryTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Tests\Repository;

use Acme\BranchBundle\Dto\NewBranch;
use Acme\BranchBundle\Repository\BranchRepository;
use Contao\CoreBundle\Framework\Adapter;
use Contao\CoreBundle\Framework\ContaoFramework;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class BranchRepositoryTest extends TestCase
{
    private Connection $connection;

    private BranchRepository $repository;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement("CREATE TABLE tl_acme_branch (id INTEGER PRIMARY KEY, tstamp INTEGER, name TEXT, alias TEXT, city TEXT, phone TEXT DEFAULT '', published INTEGER DEFAULT 0)");

        foreach ([[1, 'Mitte', 'Berlin', 1], [2, 'Altona', 'Hamburg', 1], [3, 'Closed', 'Berlin', 0]] as [$id, $name, $city, $published]) {
            $this->connection->insert('tl_acme_branch', ['id' => $id, 'name' => $name, 'alias' => strtolower($name), 'city' => $city, 'published' => $published]);
        }

        $input = $this->createStub(Adapter::class);
        $input
            ->method('__call')
            ->willReturnCallback(static fn (string $method, array $arguments): mixed => $arguments[0])
        ;

        $framework = $this->createStub(ContaoFramework::class);
        $framework
            ->method('getAdapter')
            ->willReturn($input)
        ;

        $this->repository = new BranchRepository($this->connection, $framework);
    }

    public function testOnlyFindsPublishedBranches(): void
    {
        $getNames = static fn (array $branches): array => array_column($branches, 'name');

        $this->assertSame(['Mitte'], $getNames($this->repository->findPublished('Berlin')));
        $this->assertSame(['Mitte', 'Altona'], $getNames($this->repository->findPublished()));
        $this->assertSame('Mitte', $this->repository->findPublishedById(1)?->name);
        $this->assertSame(1, $this->repository->findPublishedByAlias('mitte')?->id);
        $this->assertNull($this->repository->findPublishedById(3));
        $this->assertNull($this->repository->findPublishedByAlias('closed'));
    }

    public function testCounts(): void
    {
        $this->assertSame(['Berlin' => 1, 'Hamburg' => 1], array_column($this->repository->countByCity(), 'count', 'city'));
        $this->assertSame(1, $this->repository->countUnpublished());
        $this->assertSame(['Berlin', 'Hamburg'], $this->repository->findCities());
    }

    public function testAddsAnUnpublishedBranch(): void
    {
        $branch = new NewBranch('Sued', 'Muenchen');

        $this->assertFalse($this->repository->exists($branch));
        $this->assertFalse($this->repository->aliasExists('sued'));

        $id = $this->repository->add($branch, 'sued');

        $this->assertTrue($this->repository->exists($branch));
        $this->assertTrue($this->repository->aliasExists('sued'));
        $this->assertFalse($this->repository->aliasExists('sued', $id));
        $this->assertNull($this->repository->findPublishedById($id));
    }
}
```

`tests/Service/CityNormalizerTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Tests\Service;

use Acme\BranchBundle\Service\CityNormalizer;
use PHPUnit\Framework\TestCase;

class CityNormalizerTest extends TestCase
{
    public function testRemovesSuperfluousSpaces(): void
    {
        $this->assertSame('Bad Köln', (new CityNormalizer())->normalize("  Bad \n Köln "));
        $this->assertSame('', (new CityNormalizer())->normalize(' '));
    }
}
```

`tests/Service/BranchCreatorTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Tests\Service;

use Acme\BranchBundle\Dto\NewBranch;
use Acme\BranchBundle\Exception\InvalidBranchException;
use Acme\BranchBundle\Repository\BranchRepository;
use Acme\BranchBundle\Service\BranchCreator;
use Acme\BranchBundle\Service\CityNormalizer;
use Contao\CoreBundle\Slug\Slug;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BranchCreatorTest extends TestCase
{
    public function testCreatesACleanBranch(): void
    {
        $slug = $this->createStub(Slug::class);
        $slug
            ->method('generate')
            ->willReturn('altona')
        ;

        $repository = $this->createMock(BranchRepository::class);
        $repository
            ->expects($this->once())
            ->method('add')
            ->with(new NewBranch('Altona', 'Hamburg', '040'), 'altona')
            ->willReturn(7)
        ;

        $this->assertSame(7, (new BranchCreator($repository, new CityNormalizer(), $slug))->create(new NewBranch(' Altona', 'Hamburg ', '040 ')));
    }

    public function testSkipsAKnownBranch(): void
    {
        $repository = $this->createMock(BranchRepository::class);
        $repository
            ->method('exists')
            ->willReturn(true)
        ;
        $repository
            ->expects($this->never())
            ->method('add')
        ;

        $this->assertNull((new BranchCreator($repository, new CityNormalizer(), $this->createStub(Slug::class)))->create(new NewBranch('Altona', 'Hamburg')));
    }

    #[DataProvider('invalidBranches')]
    public function testRefusesInvalidBranches(NewBranch $branch): void
    {
        $creator = new BranchCreator($this->createStub(BranchRepository::class), new CityNormalizer(), $this->createStub(Slug::class));

        $this->expectException(InvalidBranchException::class);

        $creator->create($branch);
    }

    /**
     * @return iterable<string, array{NewBranch}>
     */
    public static function invalidBranches(): iterable
    {
        yield 'no name' => [new NewBranch(' ', 'Hamburg')];
        yield 'no city' => [new NewBranch('Altona', '')];
        yield 'long phone number' => [new NewBranch('Altona', 'Hamburg', str_repeat('1', 65))];
        yield 'not UTF-8' => [new NewBranch("K\xF6ln", 'Hamburg')];
    }
}
```

## Versions

- 5.7 stores input HTML-encoded, 6.0 raw. `encode()` above takes care of it, see [encoding.md](../encoding.md).
  Encoded text is longer, so in 5.7 a text just below the limit may not fit. MySQL then reports an error.
- Contao 5.7 allows DBAL 3 and 4, 6.0 only 4. The methods used here exist in both.

## Sources

- <https://docs.contao.org/5.x/dev/framework/services/>, <https://docs.contao.org/5.x/dev/framework/models/>
- <https://symfony.com/doc/current/bundles/best_practices.html>
- In the core: `src/Repository/`, `config/services.yaml`
