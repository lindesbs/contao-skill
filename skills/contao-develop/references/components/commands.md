# Console commands

| What | Name |
|---|---|
| Class | `src/Command/ImportCommand.php` |
| Command | `acme-branch:import` |
| Service ID | `acme_branch.command.import` |

## Minimal

`src/Command/ListCommand.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Command;

use Acme\BranchBundle\Dto\CityCount;
use Acme\BranchBundle\Repository\BranchRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * @internal
 */
#[AsCommand('acme-branch:list', 'Lists the cities and the number of their branches.')]
class ListCommand extends Command
{
    public function __construct(private readonly BranchRepository $branchRepository)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $rows = array_map(static fn (CityCount $city) => [$city->city, $city->count], $this->branchRepository->countByCity());

        (new SymfonyStyle($input, $output))->table(['City', 'Branches'], $rows);

        return Command::SUCCESS;
    }
}
```

## Complete

The work is done by a service, so that a [message](messenger.md) can do the same.

`src/Service/BranchImporter.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Service;

use Acme\BranchBundle\Dto\NewBranch;
use Acme\BranchBundle\Exception\InvalidBranchException;

class BranchImporter
{
    public function __construct(private readonly BranchCreator $branchCreator)
    {
    }

    /**
     * Imports a CSV file with the columns name, city and phone, separated by
     * semicolons and without a header. Known branches are skipped, so it can be
     * repeated after an error.
     *
     * @return int the number of new branches
     *
     * @throws InvalidBranchException if a line is invalid; the lines above it are imported
     */
    public function import(string $file): int
    {
        if (!is_file($file) || !($handle = fopen($file, 'r'))) {
            throw new InvalidBranchException(\sprintf('The file "%s" cannot be read.', $file));
        }

        // Excel puts a byte order mark at the start
        if ("\xEF\xBB\xBF" !== fread($handle, 3)) {
            rewind($handle);
        }

        $count = 0;

        try {
            for ($line = 1; false !== ($row = fgetcsv($handle, null, ';', '"', '')); ++$line) {
                // An empty line
                if ([null] === $row) {
                    continue;
                }

                try {
                    $id = $this->branchCreator->create(new NewBranch($row[0] ?? '', $row[1] ?? '', $row[2] ?? ''));
                } catch (InvalidBranchException $exception) {
                    throw new InvalidBranchException(\sprintf('Line %d: %s', $line, $exception->getMessage()), 0, $exception);
                }

                $count += null === $id ? 0 : 1;
            }
        } finally {
            fclose($handle);
        }

        return $count;
    }
}
```

`src/Command/ImportCommand.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Command;

use Acme\BranchBundle\Exception\InvalidBranchException;
use Acme\BranchBundle\Service\BranchImporter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * @internal
 */
#[AsCommand('acme-branch:import', 'Imports branches from a CSV file as unpublished ones.')]
class ImportCommand extends Command
{
    public function __construct(private readonly BranchImporter $branchImporter)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('file', InputArgument::REQUIRED, 'CSV file with the columns name, city and phone');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        /** @var string $file */
        $file = $input->getArgument('file');

        try {
            $count = $this->branchImporter->import($file);
        } catch (InvalidBranchException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('%d new branches.', $count));

        return Command::SUCCESS;
    }
}
```

`config/services.yaml`:

```yaml
    acme_branch.command.list:
        class: Acme\BranchBundle\Command\ListCommand
        arguments:
            - '@acme_branch.repository.branch'

    acme_branch.branch_importer:
        class: Acme\BranchBundle\Service\BranchImporter
        arguments:
            - '@acme_branch.branch_creator'

    acme_branch.command.import:
        class: Acme\BranchBundle\Command\ImportCommand
        arguments:
            - '@acme_branch.branch_importer'
```

## Mistakes

- Logic in `execute()`. The next one who needs it is a cron job or a controller.
- `Command::SUCCESS` after an error. Scripts and cron then do not notice it.
- Questions without a default. With `--no-interaction` the command has to work as well.
- Using Contao classes without `$framework->initialize()`. In a command nobody else has done it.
- Changing a published command name or argument. It is in the cron tables of the users, so it is public.

## Security

Whoever runs a command has access to the server. What it reads, such as this file, still has to be checked. Do not accept
passwords as arguments, they are visible in the list of processes.

## Tests

`tests/Command/ImportCommandTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Tests\Command;

use Acme\BranchBundle\Command\ImportCommand;
use Acme\BranchBundle\Dto\NewBranch;
use Acme\BranchBundle\Exception\InvalidBranchException;
use Acme\BranchBundle\Service\BranchCreator;
use Acme\BranchBundle\Service\BranchImporter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class ImportCommandTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'branches') ?: throw new \RuntimeException('No temporary file.');
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    #[DataProvider('files')]
    public function testImports(string $content, int $status, string $output): void
    {
        file_put_contents($this->file, $content);

        $creator = $this->createStub(BranchCreator::class);
        $creator
            ->method('create')
            ->willReturnCallback(
                static fn (NewBranch $branch): int|null => match ($branch->name) {
                    'Köln; Süd' => 1,
                    'Known' => null,
                    default => throw new InvalidBranchException('No name.'),
                },
            )
        ;

        $tester = new CommandTester(new ImportCommand(new BranchImporter($creator)));

        $this->assertSame($status, $tester->execute(['file' => $this->file]));
        $this->assertStringContainsString($output, $tester->getDisplay());
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function files(): iterable
    {
        yield 'new and known' => ["\"Köln; Süd\";Köln;0221\n\nKnown;Berlin\n", Command::SUCCESS, '1 new branches.'];
        yield 'byte order mark' => ["\xEF\xBB\xBFKnown;Berlin", Command::SUCCESS, '0 new branches.'];
        yield 'empty file' => ['', Command::SUCCESS, '0 new branches.'];
        yield 'invalid line' => ["Known;Berlin\n;Berlin", Command::FAILURE, 'Line 2: No name.'];
    }

    public function testReportsAMissingFile(): void
    {
        $tester = new CommandTester(new ImportCommand(new BranchImporter($this->createStub(BranchCreator::class))));

        $this->assertSame(Command::FAILURE, $tester->execute(['file' => __DIR__.'/missing.csv']));
    }
}
```

## Versions

Symfony 7.4 and 8 also allow commands without a base class, with `#[Argument]` and `#[Option]` in `__invoke()`. Stay with
what the bundle already does.

## Sources

- <https://symfony.com/doc/current/console.html>
- In the core: `src/Command/`
