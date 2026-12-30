# Cron jobs

| What | Name |
|---|---|
| Class | `src/Cron/ImportBranchesCron.php` |
| Service ID | `acme_branch.cron.import_branches` |
| Interval | `minutely`, `hourly`, `daily`, `weekly`, `monthly`, `yearly` or a cron expression such as `0 */2 * * *` |

## Minimal

`src/Cron/UnpublishedBranchesCron.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Cron;

use Acme\BranchBundle\Repository\BranchRepository;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCronJob;
use Psr\Log\LoggerInterface;

/**
 * @internal
 */
#[AsCronJob('weekly')]
class UnpublishedBranchesCron
{
    public function __construct(
        private readonly BranchRepository $branchRepository,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(): void
    {
        if ($count = $this->branchRepository->countUnpublished()) {
            $this->logger->info(\sprintf('%d branches are waiting to be published', $count));
        }
    }
}
```

## Complete

Without a real cron job on the server, Contao runs the jobs after the request of a visitor. So a job only starts the work
and leaves it to a [message](messenger.md):

`src/Cron/ImportBranchesCron.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Cron;

use Acme\BranchBundle\Messenger\Message\ImportBranchesMessage;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCronJob;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Imports var/acme_branch/import.csv, which another system puts there.
 *
 * @internal
 */
#[AsCronJob('hourly')]
class ImportBranchesCron
{
    public function __construct(
        private readonly MessageBusInterface $messageBus,
        private readonly string $directory,
    ) {
    }

    public function __invoke(): void
    {
        $file = $this->directory.'/import.csv';

        if (!is_file($file)) {
            return;
        }

        // Rename it, so that the next run does not import the same file again
        $claimed = $this->directory.'/import-'.bin2hex(random_bytes(8)).'.csv';

        if (!rename($file, $claimed)) {
            throw new \RuntimeException(\sprintf('The file "%s" cannot be renamed.', $file));
        }

        $this->messageBus->dispatch(new ImportBranchesMessage($claimed));
    }
}
```

`config/services.yaml`:

```yaml
    acme_branch.cron.unpublished_branches:
        class: Acme\BranchBundle\Cron\UnpublishedBranchesCron
        arguments:
            - '@acme_branch.repository.branch'
            - '@monolog.logger.contao.cron'

    acme_branch.cron.import_branches:
        class: Acme\BranchBundle\Cron\ImportBranchesCron
        arguments:
            - '@messenger.bus.default'
            - '%kernel.project_dir%/var/acme_branch'
```

If a job must only run on the command line, let Contao know that it was skipped. Then it is tried again:

```php
public function __invoke(string $scope): void
{
    if (Cron::SCOPE_CLI !== $scope) {
        throw new CronExecutionSkippedException();
    }
```

## Mistakes

- Relying on the time. The web cron runs when somebody visits the website, `daily` is not midnight.
- Relying on being alone. Two runs can overlap if one takes longer than its interval.
- `$GLOBALS['TL_CRON']`. Use the attribute.
- `return` instead of the exception if a job has to wait. Contao then thinks it is done.

## Security

The web cron runs with the rights of the web server and without a user. Do not start anything a visitor can control, such
as a file name from the request.

## Tests

`tests/Cron/ImportBranchesCronTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Tests\Cron;

use Acme\BranchBundle\Cron\ImportBranchesCron;
use Acme\BranchBundle\Messenger\Message\ImportBranchesMessage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

class ImportBranchesCronTest extends TestCase
{
    public function testSendsEachFileOnce(): void
    {
        $directory = sys_get_temp_dir().'/'.uniqid('acme_branch_', true);
        mkdir($directory);
        file_put_contents($directory.'/import.csv', 'Altona;Hamburg');

        $files = [];

        $messageBus = $this->createStub(MessageBusInterface::class);
        $messageBus
            ->method('dispatch')
            ->willReturnCallback(
                static function (ImportBranchesMessage $message) use (&$files): Envelope {
                    $files[] = $message->file;

                    return new Envelope($message);
                },
            )
        ;

        $cron = new ImportBranchesCron($messageBus, $directory);
        $cron();
        $cron();

        $this->assertCount(1, $files);
        $this->assertStringEqualsFile($files[0], 'Altona;Hamburg');

        unlink($files[0]);
        rmdir($directory);
    }
}
```

In a real Contao, `contao:cron:list` shows the job and this runs it now:

```bash
vendor/bin/contao-console contao:cron --force 'Acme\BranchBundle\Cron\ImportBranchesCron'
```

The name is the class, plus `::method` if the attribute is at a method.

## Versions

No differences between 5.7 and 6.0.

## Sources

- <https://docs.contao.org/5.x/dev/framework/cron/>
- In the core: `src/Cron/`
