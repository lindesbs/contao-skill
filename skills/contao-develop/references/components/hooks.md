# Hooks and event listeners

Hooks are Contao's own events. If Contao or Symfony offers an event for the same thing, use the event.

| What | Where |
|---|---|
| Hook | `src/EventListener/<Subject><Task>Listener.php` with `#[AsHook('<name>')]` |
| Symfony or Contao event | Same directory, with `#[AsEventListener]`, the type of the argument selects the event |
| Service ID | `acme_branch.listener.<subject>_<task>` |

## Minimal

A hint on the start page of the back end:

`src/EventListener/UnpublishedBranchesListener.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\EventListener;

use Acme\BranchBundle\Repository\BranchRepository;
use Contao\CoreBundle\DependencyInjection\Attribute\AsHook;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @internal
 */
#[AsHook('getSystemMessages')]
class UnpublishedBranchesListener
{
    public function __construct(
        private readonly BranchRepository $branchRepository,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(): string
    {
        if (0 === $count = $this->branchRepository->countUnpublished()) {
            return '';
        }

        return '<p class="tl_info">'.$this->translator->trans('MSC.acme_branch_unpublished', [$count], 'contao_default').'</p>';
    }
}
```

`config/services.yaml`:

```yaml
    acme_branch.listener.unpublished_branches:
        class: Acme\BranchBundle\EventListener\UnpublishedBranchesListener
        arguments:
            - '@acme_branch.repository.branch'
            - '@translator'
```

## Complete

A form of the form generator with the form ID `acme_branch` and the fields `name`, `city` and `phone` suggests a branch:

`src/EventListener/BranchFormListener.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\EventListener;

use Acme\BranchBundle\Dto\NewBranch;
use Acme\BranchBundle\Exception\InvalidBranchException;
use Acme\BranchBundle\Service\BranchCreator;
use Contao\CoreBundle\DependencyInjection\Attribute\AsHook;
use Contao\StringUtil;
use Psr\Log\LoggerInterface;

/**
 * @internal
 */
#[AsHook('processFormData')]
class BranchFormListener
{
    public function __construct(
        private readonly BranchCreator $branchCreator,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, mixed> $submittedData
     * @param array<string, mixed> $formData
     */
    public function __invoke(array $submittedData, array $formData): void
    {
        // The hook runs for every form of the website
        if ('acme_branch' !== ($formData['formID'] ?? null)) {
            return;
        }

        // 5.7 encodes what visitors send, the service expects plain text
        $get = static fn (string $field): string => \is_string($submittedData[$field] ?? null) ? StringUtil::revertInputEncoding($submittedData[$field]) : '';

        try {
            $this->branchCreator->create(new NewBranch($get('name'), $get('city'), $get('phone')));
        } catch (InvalidBranchException $exception) {
            // Mandatory fields and maximum lengths are up to the form, so this is a wrong setting
            $this->logger->error('The form "acme_branch" does not fit: '.$exception->getMessage());
        }
    }
}
```

`config/services.yaml`:

```yaml
    acme_branch.listener.branch_form:
        class: Acme\BranchBundle\EventListener\BranchFormListener
        arguments:
            - '@acme_branch.branch_creator'
            - '@monolog.logger.contao.error'
```

A listener for an event is in [backend-modules.md](backend-modules.md).

## Mistakes

- No check whether the hook is meant for you. `processFormData`, `parseTemplate` or `loadDataContainer` run for everything
  on the website.
- Forgetting the return value of a hook that expects one, such as `validateFormField` or `parseFrontendTemplate`.
- `$GLOBALS['TL_HOOKS'][…][]` in addition to the attribute: it runs twice.
- Slow work in a hook of the front end. Send a [message](messenger.md).
- `initializeSystem` for setting up something. Use a service or the DCA.

## Security

What a hook gets from a form is input of a visitor: check it in the service. What a hook returns is mostly HTML, so escape
values from the database with `StringUtil::specialchars()`.

## Tests

`tests/EventListener/BranchFormListenerTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Tests\EventListener;

use Acme\BranchBundle\Dto\NewBranch;
use Acme\BranchBundle\EventListener\BranchFormListener;
use Acme\BranchBundle\Exception\InvalidBranchException;
use Acme\BranchBundle\Service\BranchCreator;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

class BranchFormListenerTest extends TestCase
{
    public function testCreatesABranchFromPlainText(): void
    {
        $creator = $this->createMock(BranchCreator::class);
        $creator
            ->expects($this->once())
            ->method('create')
            ->with(new NewBranch('A & (B)', 'Hamburg'))
        ;

        (new BranchFormListener($creator, new NullLogger()))(['name' => 'A & &#40;B&#41;', 'city' => 'Hamburg', 'phone' => ['x']], ['formID' => 'acme_branch']);
    }

    public function testIgnoresOtherForms(): void
    {
        $creator = $this->createMock(BranchCreator::class);
        $creator
            ->expects($this->never())
            ->method('create')
        ;

        (new BranchFormListener($creator, new NullLogger()))(['name' => 'A', 'city' => 'B'], ['formID' => 'contact']);
    }

    public function testAnInvalidBranchDoesNotBreakTheForm(): void
    {
        $creator = $this->createStub(BranchCreator::class);
        $creator
            ->method('create')
            ->willThrowException(new InvalidBranchException('No name.'))
        ;

        $logger = $this->createMock(LoggerInterface::class);
        $logger
            ->expects($this->once())
            ->method('error')
        ;

        (new BranchFormListener($creator, $logger))([], ['formID' => 'acme_branch']);
    }
}
```

## Versions

5.7 and 6.0 have the same hooks. Whether a hook of 4.13 still exists is in [breaking-changes.md](../breaking-changes.md).

## Sources

- <https://docs.contao.org/5.x/dev/framework/hooks/>, <https://docs.contao.org/5.x/dev/reference/hooks/> (arguments and
  return values), <https://docs.contao.org/5.x/dev/reference/events/>
- <https://symfony.com/doc/current/event_dispatcher.html>
