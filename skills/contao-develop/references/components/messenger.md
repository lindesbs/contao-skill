# Messages: work in the background

For everything that takes longer than a visitor or editor should wait: imports, requests to other servers, many emails.

| What | Where |
|---|---|
| Message, a DTO | `src/Messenger/Message/ImportBranchesMessage.php` |
| Handler | `src/Messenger/MessageHandler/ImportBranchesMessageHandler.php` |
| Service ID of the handler | `acme_branch.messenger.message_handler.import_branches` |

Contao brings three queues in the database: `contao_prio_high`, `contao_prio_normal` and `contao_prio_low`. Its cron job
starts the workers.

## Minimal

```bash
composer require "symfony/messenger:^7.4 || ^8.0"
```

`src/Messenger/Message/ImportBranchesMessage.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Messenger\Message;

use Symfony\Component\Messenger\Attribute\AsMessage;

/**
 * Asks for the import of a file, which is deleted afterwards.
 */
#[AsMessage('contao_prio_low')]
final readonly class ImportBranchesMessage
{
    public function __construct(public string $file)
    {
    }
}
```

Sending it, with `Symfony\Component\Messenger\MessageBusInterface` (`@messenger.bus.default`):

```php
$this->messageBus->dispatch(new ImportBranchesMessage($file));
```

## Complete

`src/Messenger/MessageHandler/ImportBranchesMessageHandler.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Messenger\MessageHandler;

use Acme\BranchBundle\Exception\InvalidBranchException;
use Acme\BranchBundle\Messenger\Message\ImportBranchesMessage;
use Acme\BranchBundle\Service\BranchImporter;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/**
 * @internal
 */
#[AsMessageHandler]
class ImportBranchesMessageHandler
{
    public function __construct(private readonly BranchImporter $branchImporter)
    {
    }

    public function __invoke(ImportBranchesMessage $message): void
    {
        try {
            $this->branchImporter->import($message->file);
        } catch (InvalidBranchException $exception) {
            // The file does not get better by trying again. Other errors, such as a lost
            // connection, are thrown and repeated.
            throw new UnrecoverableMessageHandlingException($exception->getMessage(), 0, $exception);
        }

        unlink($message->file);
    }
}
```

`config/services.yaml`:

```yaml
    acme_branch.messenger.message_handler.import_branches:
        class: Acme\BranchBundle\Messenger\MessageHandler\ImportBranchesMessageHandler
        arguments:
            - '@acme_branch.branch_importer'
```

## Mistakes

- A handler that must not run twice. A message can arrive again after an error, so repeating it has to be harmless. The
  importer skips known branches.
- Models, entities or uploads in the message. It is serialized and handled later: send IDs and paths.
- Relying on the request, the session or the logged-in user. The worker has none of them.
- Changing the class name or properties of a published message. Messages in the queue can then no longer be read.
- No queue in `#[AsMessage]`: the message is handled at once, and the visitor waits after all.

## Security

Check input before you send the message, there is nobody left to show an error to. Messages are stored in the database, so
do not put passwords into them.

## Tests

`tests/Messenger/MessageHandler/ImportBranchesMessageHandlerTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Tests\Messenger\MessageHandler;

use Acme\BranchBundle\Exception\InvalidBranchException;
use Acme\BranchBundle\Messenger\Message\ImportBranchesMessage;
use Acme\BranchBundle\Messenger\MessageHandler\ImportBranchesMessageHandler;
use Acme\BranchBundle\Service\BranchImporter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

class ImportBranchesMessageHandlerTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'branches') ?: throw new \RuntimeException('No temporary file.');
    }

    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    public function testDeletesAnImportedFile(): void
    {
        (new ImportBranchesMessageHandler($this->createStub(BranchImporter::class)))(new ImportBranchesMessage($this->file));

        $this->assertFileDoesNotExist($this->file);
    }

    public function testKeepsAnInvalidFile(): void
    {
        $importer = $this->createStub(BranchImporter::class);
        $importer
            ->method('import')
            ->willThrowException(new InvalidBranchException('Line 1'))
        ;

        try {
            (new ImportBranchesMessageHandler($importer))(new ImportBranchesMessage($this->file));
            $this->fail('An exception was expected.');
        } catch (UnrecoverableMessageHandlingException) {
            $this->assertFileExists($this->file);
        }
    }
}
```

In a real Contao send the message and run `messenger:consume contao_prio_low --limit=1 -vv`. `messenger:failed:show` lists
what went wrong.

## Versions

The interfaces `LowPriorityMessageInterface`, `NormalPriorityMessageInterface` and `HighPriorityMessageInterface` are
deprecated in 5.7 and gone in 6.0. `#[AsMessage]` works in both.

## Sources

- <https://docs.contao.org/5.x/dev/framework/async-messaging/>, <https://symfony.com/doc/current/messenger.html>
- In the core: `src/Messenger/`
