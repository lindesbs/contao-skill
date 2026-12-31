# Permissions and voters

A voter decides who may do what with a record. Contao asks it in every list, form and for every button.

| What | Where |
|---|---|
| Voter | `src/Security/Voter/BranchAccessVoter.php` |
| Service ID | `acme_branch.security.<what>_voter` |
| Field for a permission | `tl_user_group` and `tl_user`, with prefix, and in `$GLOBALS['TL_PERMISSIONS']` |

Contao itself already checks access to the module, the allowed fields and what a group may create, edit and delete. A voter
is only needed for rules beyond that.

## Minimal

```bash
composer require "symfony/security-core:^7.4 || ^8.0"
```

Only administrators may delete a published branch:

`src/Security/Voter/PublishedBranchVoter.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Security\Voter;

use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\DeleteAction;
use Contao\CoreBundle\Security\DataContainer\ReadAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use Contao\CoreBundle\Security\Voter\DataContainer\AbstractDataContainerVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;

/**
 * @internal
 */
class PublishedBranchVoter extends AbstractDataContainerVoter
{
    public function __construct(private readonly AccessDecisionManagerInterface $accessDecisionManager)
    {
    }

    protected function getTable(): string
    {
        return 'tl_acme_branch';
    }

    protected function hasAccess(TokenInterface $token, CreateAction|DeleteAction|ReadAction|UpdateAction $action): bool
    {
        return !$action instanceof DeleteAction
            || !($action->getCurrent()['published'] ?? false)
            || $this->accessDecisionManager->decide($token, ['ROLE_ADMIN']);
    }
}
```

`true` does not grant anything, it only means "no objection". Other voters still have their say.

## Complete

Groups may only edit branches in certain cities. That takes a field in the group:

`contao/dca/tl_user_group.php`:

```php
<?php

use Contao\CoreBundle\DataContainer\PaletteManipulator;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;

$GLOBALS['TL_DCA']['tl_user_group']['fields']['acme_branch_cities'] = array
(
	'inputType'               => 'checkbox',
	'eval'                    => array('multiple'=>true),
	'sql'                     => array('type'=>'blob', 'length'=>AbstractMySQLPlatform::LENGTH_LIMIT_BLOB, 'notnull'=>false)
);

PaletteManipulator::create()
	->addLegend('acme_branch_legend', 'forms_legend', PaletteManipulator::POSITION_AFTER)
	->addField('acme_branch_cities', 'acme_branch_legend', PaletteManipulator::POSITION_APPEND)
	->applyToPalette('default', 'tl_user_group')
;
```

`contao/dca/tl_user.php`:

```php
<?php

use Contao\CoreBundle\DataContainer\PaletteManipulator;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;

$GLOBALS['TL_DCA']['tl_user']['fields']['acme_branch_cities'] = array
(
	'inputType'               => 'checkbox',
	'eval'                    => array('multiple'=>true),
	'sql'                     => array('type'=>'blob', 'length'=>AbstractMySQLPlatform::LENGTH_LIMIT_BLOB, 'notnull'=>false)
);

PaletteManipulator::create()
	->addLegend('acme_branch_legend', 'forms_legend', PaletteManipulator::POSITION_AFTER)
	->addField('acme_branch_cities', 'acme_branch_legend', PaletteManipulator::POSITION_APPEND)
	->applyToPalette('extend', 'tl_user')
	->applyToPalette('custom', 'tl_user')
;
```

`contao/config/config.php`:

```php
$GLOBALS['TL_PERMISSIONS'][] = 'acme_branch_cities';
```

`contao/languages/en/tl_user_group.php`:

```php
<?php

$GLOBALS['TL_LANG']['tl_user_group']['acme_branch_legend'] = 'Branches';
$GLOBALS['TL_LANG']['tl_user_group']['acme_branch_cities'] = array('Cities', 'The group may edit and delete branches in these cities.');
```

`contao/languages/de/tl_user_group.php`:

```php
<?php

$GLOBALS['TL_LANG']['tl_user_group']['acme_branch_legend'] = 'Filialen';
$GLOBALS['TL_LANG']['tl_user_group']['acme_branch_cities'] = array('Orte', 'Die Gruppe darf Filialen in diesen Orten bearbeiten und löschen.');
```

`contao/languages/en/tl_user.php`:

```php
<?php

$GLOBALS['TL_LANG']['tl_user']['acme_branch_legend'] = 'Branches';
$GLOBALS['TL_LANG']['tl_user']['acme_branch_cities'] = array('Cities', 'The user may edit and delete branches in these cities.');
```

`contao/languages/de/tl_user.php`:

```php
<?php

$GLOBALS['TL_LANG']['tl_user']['acme_branch_legend'] = 'Filialen';
$GLOBALS['TL_LANG']['tl_user']['acme_branch_cities'] = array('Orte', 'Der Benutzer darf Filialen in diesen Orten bearbeiten und löschen.');
```

`src/EventListener/DataContainer/PermissionCitiesListener.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\EventListener\DataContainer;

use Acme\BranchBundle\Repository\BranchRepository;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;

/**
 * @internal
 */
#[AsCallback(table: 'tl_user', target: 'fields.acme_branch_cities.options')]
#[AsCallback(table: 'tl_user_group', target: 'fields.acme_branch_cities.options')]
class PermissionCitiesListener
{
    public function __construct(private readonly BranchRepository $branchRepository)
    {
    }

    /**
     * @return list<string>
     */
    public function __invoke(): array
    {
        return $this->branchRepository->findCities();
    }
}
```

`src/Security/Voter/BranchCityVoter.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Security\Voter;

use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\DeleteAction;
use Contao\CoreBundle\Security\DataContainer\ReadAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use Contao\CoreBundle\Security\Voter\DataContainer\AbstractDataContainerVoter;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;

/**
 * @internal
 */
class BranchCityVoter extends AbstractDataContainerVoter
{
    public function __construct(private readonly AccessDecisionManagerInterface $accessDecisionManager)
    {
    }

    protected function getTable(): string
    {
        return 'tl_acme_branch';
    }

    protected function hasAccess(TokenInterface $token, CreateAction|DeleteAction|ReadAction|UpdateAction $action): bool
    {
        // Contao shows an error instead of the list if one of its records is denied
        if ($action instanceof ReadAction) {
            return true;
        }

        // Both the city a branch is in and the one it is moved to
        $cities = [
            $action instanceof CreateAction ? null : $action->getCurrent()['city'] ?? null,
            $action instanceof DeleteAction ? null : $action->getNew()['city'] ?? null,
        ];

        foreach ($cities as $city) {
            // A new branch has no city yet
            if (null !== $city && '' !== $city && !$this->accessDecisionManager->decide($token, ['contao_user.acme_branch_cities'], $city)) {
                return false;
            }
        }

        return true;
    }
}
```

`config/services.yaml`:

```yaml
    acme_branch.security.published_branch_voter:
        class: Acme\BranchBundle\Security\Voter\PublishedBranchVoter
        arguments:
            - '@security.access.decision_manager'

    acme_branch.security.branch_city_voter:
        class: Acme\BranchBundle\Security\Voter\BranchCityVoter
        arguments:
            - '@security.access.decision_manager'

    acme_branch.listener.data_container.permission_cities:
        class: Acme\BranchBundle\EventListener\DataContainer\PermissionCitiesListener
        arguments:
            - '@acme_branch.repository.branch'
```

`contao_user.<field>` asks whether the user or one of their groups has a value. Administrators always do.

## Mistakes

- `onload_callback` with `$user->isAdmin` and `act` from the URL. It is easy to forget one of the actions there.
- Injecting `Security` into a voter. Both need each other; use `@security.access.decision_manager`.
- Denying `ReadAction` without filtering the list. The user gets "access denied" instead of the remaining records. Add a
  condition to `list.sorting.filter` in a `config.onload` callback as well.
- Changing the field in `tl_user_group` only. Users can have permissions of their own.
- Adding a rule to a published bundle without telling the users. After the update, editors cannot do what they could before.

## Security

Everything else follows the same line: check on the server, deny by default, and write a test for the denied case. Hiding a
button protects nothing.

## Tests

`tests/Security/Voter/BranchVotersTest.php`:

```php
<?php

declare(strict_types=1);

namespace Acme\BranchBundle\Tests\Security\Voter;

use Acme\BranchBundle\Security\Voter\BranchCityVoter;
use Acme\BranchBundle\Security\Voter\PublishedBranchVoter;
use Contao\CoreBundle\Security\DataContainer\CreateAction;
use Contao\CoreBundle\Security\DataContainer\DeleteAction;
use Contao\CoreBundle\Security\DataContainer\ReadAction;
use Contao\CoreBundle\Security\DataContainer\UpdateAction;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class BranchVotersTest extends TestCase
{
    private const TABLE = 'tl_acme_branch';

    #[DataProvider('cities')]
    public function testChecksTheCity(CreateAction|DeleteAction|ReadAction|UpdateAction $action, int $result): void
    {
        $this->assertSame($result, $this->vote(BranchCityVoter::class, $action, false));
    }

    /**
     * @return iterable<string, array{CreateAction|DeleteAction|ReadAction|UpdateAction, int}>
     */
    public static function cities(): iterable
    {
        yield 'create' => [new CreateAction(self::TABLE), VoterInterface::ACCESS_ABSTAIN];
        yield 'copy from another city' => [new CreateAction(self::TABLE, ['city' => 'Hamburg']), VoterInterface::ACCESS_DENIED];
        yield 'read' => [new ReadAction(self::TABLE, ['city' => 'Hamburg']), VoterInterface::ACCESS_ABSTAIN];
        yield 'new branch' => [new UpdateAction(self::TABLE, ['city' => ''], ['city' => 'Berlin']), VoterInterface::ACCESS_ABSTAIN];
        yield 'own city' => [new UpdateAction(self::TABLE, ['city' => 'Berlin'], ['name' => 'Mitte']), VoterInterface::ACCESS_ABSTAIN];
        yield 'move to another city' => [new UpdateAction(self::TABLE, ['city' => 'Berlin'], ['city' => 'Hamburg']), VoterInterface::ACCESS_DENIED];
        yield 'move from another city' => [new UpdateAction(self::TABLE, ['city' => 'Hamburg'], ['city' => 'Berlin']), VoterInterface::ACCESS_DENIED];
        yield 'delete' => [new DeleteAction(self::TABLE, ['city' => 'Hamburg']), VoterInterface::ACCESS_DENIED];
    }

    #[DataProvider('deletions')]
    public function testProtectsPublishedBranches(int $published, bool $isAdmin, int $result): void
    {
        $this->assertSame($result, $this->vote(PublishedBranchVoter::class, new DeleteAction(self::TABLE, ['published' => $published]), $isAdmin));
    }

    /**
     * @return iterable<string, array{int, bool, int}>
     */
    public static function deletions(): iterable
    {
        yield 'editor' => [1, false, VoterInterface::ACCESS_DENIED];
        yield 'administrator' => [1, true, VoterInterface::ACCESS_ABSTAIN];
        yield 'not published' => [0, false, VoterInterface::ACCESS_ABSTAIN];
    }

    /**
     * @param class-string<BranchCityVoter>|class-string<PublishedBranchVoter> $voter
     */
    private function vote(string $voter, CreateAction|DeleteAction|ReadAction|UpdateAction $action, bool $isAdmin): int
    {
        // The user may edit branches in Berlin
        $decisionManager = $this->createStub(AccessDecisionManagerInterface::class);
        $decisionManager
            ->method('decide')
            ->willReturnCallback(static fn (TokenInterface $token, array $attributes, mixed $city = null): bool => ['ROLE_ADMIN'] === $attributes ? $isAdmin : 'Berlin' === $city)
        ;

        return (new $voter($decisionManager))->vote($this->createStub(TokenInterface::class), $action, ['contao_dc.'.self::TABLE]);
    }
}
```

Then log in as an editor and try it: the list, the buttons, and the URL of a record that is not allowed.

## Versions

No differences between 5.7 and 6.0.

## Sources

- <https://docs.contao.org/5.x/dev/framework/security/>, <https://symfony.com/doc/current/security/voters.html>
- In the core: `src/Security/Voter/DataContainer/`, `src/Security/ContaoCorePermissions.php`
