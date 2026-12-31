# Database migrations

New columns need none: `contao:migrate` creates them from the [DCA](dca.md). A migration is needed if **data** has to move:
a column gets another name or type, a value another meaning, a content element another type.

| What | Where |
|---|---|
| Class | `src/Migration/<What it does>Migration.php` |
| Service ID | `acme_branch.migration.<what_it_does>` |

Contao runs migrations first and changes the tables afterwards. So the old column still exists, a new one does not yet.
Read [data-migration.md](../data-migration.md) first: when a migration is needed, and the way back.

## Minimal

Version 1 called the column `town`. The old column stays, so nothing is lost if something goes wrong:

`src/Migration/RenameTownMigration.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Migration;

use Contao\CoreBundle\Migration\AbstractMigration;
use Contao\CoreBundle\Migration\MigrationResult;
use Doctrine\DBAL\Connection;

/**
 * @internal
 */
class RenameTownMigration extends AbstractMigration
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function shouldRun(): bool
    {
        $schemaManager = $this->connection->createSchemaManager();

        if (!$schemaManager->tablesExist(['tl_acme_branch'])) {
            return false;
        }

        $columns = $schemaManager->listTableColumns('tl_acme_branch');

        if (!isset($columns['town'])) {
            return false;
        }

        // The city is mandatory, so an empty one has not been copied yet
        return !isset($columns['city']) || false !== $this->connection->fetchOne("SELECT id FROM tl_acme_branch WHERE city = '' AND town != '' LIMIT 1");
    }

    public function run(): MigrationResult
    {
        if (!isset($this->connection->createSchemaManager()->listTableColumns('tl_acme_branch')['city'])) {
            $this->connection->executeStatement("ALTER TABLE tl_acme_branch ADD city VARCHAR(255) DEFAULT '' NOT NULL");
        }

        $this->connection->executeStatement("UPDATE tl_acme_branch SET city = town WHERE city = ''");

        return $this->createResult(true);
    }
}
```

## Complete

Fills a column with values that need PHP:

`src/Migration/GenerateAliasMigration.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Migration;

use Acme\BranchBundle\Repository\BranchRepository;
use Contao\CoreBundle\Migration\AbstractMigration;
use Contao\CoreBundle\Migration\MigrationResult;
use Contao\CoreBundle\Slug\Slug;
use Contao\StringUtil;
use Doctrine\DBAL\Connection;

/**
 * @internal
 */
class GenerateAliasMigration extends AbstractMigration
{
    public function __construct(
        private readonly Connection $connection,
        private readonly BranchRepository $branchRepository,
        private readonly Slug $slug,
    ) {
    }

    public function shouldRun(): bool
    {
        $schemaManager = $this->connection->createSchemaManager();

        if (!$schemaManager->tablesExist(['tl_acme_branch'])) {
            return false;
        }

        $columns = $schemaManager->listTableColumns('tl_acme_branch');

        // Without the column, Contao creates it first and then asks again
        return isset($columns['alias']) && false !== $this->connection->fetchOne("SELECT id FROM tl_acme_branch WHERE alias = '' LIMIT 1");
    }

    public function run(): MigrationResult
    {
        /** @var list<array{id: int|string, name: string}> $rows */
        $rows = $this->connection->fetchAllAssociative("SELECT id, name FROM tl_acme_branch WHERE alias = ''");

        foreach ($rows as $row) {
            $alias = $this->slug->generate(
                StringUtil::revertInputEncoding($row['name']),
                [],
                fn (string $alias): bool => $this->branchRepository->aliasExists($alias, (int) $row['id']),
            );

            $this->connection->update('tl_acme_branch', ['alias' => $alias], ['id' => $row['id']]);
        }

        return $this->createResult(true, \sprintf('Generated %d aliases for branches.', \count($rows)));
    }
}
```

`config/services.yaml`:

```yaml
    acme_branch.migration.rename_town:
        class: Acme\BranchBundle\Migration\RenameTownMigration
        arguments:
            - '@database_connection'

    acme_branch.migration.generate_alias:
        class: Acme\BranchBundle\Migration\GenerateAliasMigration
        arguments:
            - '@database_connection'
            - '@acme_branch.repository.branch'
            - '@contao.slug'
```

## Mistakes

- `shouldRun()` is still true after `run()`. Contao then repeats it 19 times and gives up. Every row that `run()` handles must no longer
  match, also the odd ones: a slug is never empty, a copied value may be.
- Not checking table and column. On a new installation neither exists.
- Assuming the code of today. The migration will also run in years, when repositories have changed. If in doubt, write
  the SQL into the migration.
- Models. They need the complete DCA and the columns of the new version.
- Renaming or dropping the old column. Leave it, Contao offers to drop it with `contao:migrate --with-deletes`.

## Security

Data loss is the danger here. Tell the user to make a backup (`contao:backup:create`), never overwrite a value that is not
empty, and never delete what the bundle did not create.

## Tests

`tests/Migration/MigrationsTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Tests\Migration;

use Acme\BranchBundle\Migration\GenerateAliasMigration;
use Acme\BranchBundle\Migration\RenameTownMigration;
use Acme\BranchBundle\Repository\BranchRepository;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\CoreBundle\Slug\Slug;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
class MigrationsTest extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    }

    public function testCopiesTheOldColumn(): void
    {
        $migration = new RenameTownMigration($this->connection);
        $this->assertFalse($migration->shouldRun());

        $this->connection->executeStatement('CREATE TABLE tl_acme_branch (id INTEGER PRIMARY KEY, town TEXT)');
        $this->connection->insert('tl_acme_branch', ['id' => 1, 'town' => 'Berlin']);
        $this->connection->insert('tl_acme_branch', ['id' => 2, 'town' => '']);

        $this->assertTrue($migration->shouldRun());

        $migration->run();

        $this->assertFalse($migration->shouldRun());

        // As if it had been aborted before copying the second one
        $this->connection->update('tl_acme_branch', ['town' => 'Hamburg'], ['id' => 2]);
        $this->assertTrue($migration->shouldRun());

        $migration->run();

        $this->assertFalse($migration->shouldRun());
        $this->assertSame(['Berlin', 'Hamburg'], $this->connection->fetchFirstColumn('SELECT city FROM tl_acme_branch ORDER BY id'));
    }

    public function testGeneratesMissingAliases(): void
    {
        $slug = $this->createStub(Slug::class);
        $slug
            ->method('generate')
            ->willReturnCallback(
                static fn (string $text, array $options, callable $aliasExists): string => $aliasExists($text) ? $text.'-2' : $text,
            )
        ;

        $repository = new BranchRepository($this->connection, $this->createStub(ContaoFramework::class));
        $migration = new GenerateAliasMigration($this->connection, $repository, $slug);
        $this->assertFalse($migration->shouldRun());

        $this->connection->executeStatement("CREATE TABLE tl_acme_branch (id INTEGER PRIMARY KEY, name TEXT, alias TEXT DEFAULT '')");
        $this->assertFalse($migration->shouldRun());

        $this->connection->insert('tl_acme_branch', ['id' => 1, 'name' => 'Old', 'alias' => 'old']);
        $this->connection->insert('tl_acme_branch', ['id' => 2, 'name' => 'New &#40;1&#41;']);
        $this->connection->insert('tl_acme_branch', ['id' => 3, 'name' => 'New (1)']);

        $this->assertTrue($migration->shouldRun());

        $this->assertSame('Generated 2 aliases for branches.', $migration->run()->getMessage());
        $this->assertFalse($migration->shouldRun());
        $this->assertSame(['old', 'New (1)', 'New (1)-2'], $this->connection->fetchFirstColumn('SELECT alias FROM tl_acme_branch ORDER BY id'));
    }
}
```

Then with a copy of real data: `contao:migrate --dry-run`, `contao:migrate`, and once more without anything left to do.

## Versions

- Contao 5.7 also allows DBAL 3. `introspectTableByUnquotedName()` only exists in DBAL 4.
- 6.0 decodes stored values itself, but only in fields with an `inputType` in the DCA.

## Sources

- <https://docs.contao.org/5.x/dev/framework/migrations/>
- In the core: `src/Migration/Version507/`, from 6.0 on also `src/Migration/Version600/`
