# Architecture: services, repositories, DTOs

Mandatory, not a suggestion. The yardstick is the code in `src/` of `contao/core-bundle` and Symfony's
[best practices for reusable bundles](https://symfony.com/doc/current/bundles/best_practices.html) and
[coding standards](https://symfony.com/doc/current/contributing/code/standards.html). The core has
repositories but no convention for DTOs; that part is a rule of this skill.

Checked against 5.7.20 and 6.0.10 (2026-12-30): the examples pass ECS, Rector and PHPStan with the configs
from `assets/`, and their services compile.

## What it applies to

- **Every class you write or migrate**, for example a hook that becomes an attribute listener or a module
  that becomes a controller. Convert it completely, including its database access.
- **Not** to code that works in every target version, nor to one-line fixes such as a renamed constant in a
  legacy class. List what you leave behind in the report. Convert it only if the user asks for it.

## Who does what

| Part | Does | Does not |
|---|---|---|
| Controller, listener, callback, insert tag, command, cron job | Takes the input, calls a service, returns the result | Query the database, hold business logic |
| Service | Business logic, works with DTOs | Query the database, read globals |
| Repository | All database access, reading and writing. Turns rows and models into DTOs | Business logic, formatting, decoding |
| DTO | Carries typed data | Anything else |

A controller may call a repository directly. Do not add a service that only passes the call on.

## Services

As much as possible is a service: everything that has behaviour. That includes what used to be a static
helper class, a function in a DCA file, a closure in `config.php` or logic in a model.

- **Dependencies come through the constructor**, as `private readonly`. That goes for parameters too:
  `'%contao.web_dir%'` as an argument instead of `getParameter()`.
- **Use the core's services** instead of its static classes where both exist.
  [breaking-changes.md](breaking-changes.md) names many, `bin/console debug:container contao.` lists them all.
  For legacy classes without a service, inject `ContaoFramework` and use `getAdapter()`.
- **Stateless.** Contao handles messages in long-running workers, so a value kept in a property survives into
  the next message. If a service has to remember something, implement Symfony's `ResetInterface`.
- **Private.** Only a service that a legacy class has to fetch is `public: true`.
- **Defined explicitly**, as in the core: `autoconfigure` for the attributes, no autowiring, IDs with the bundle's
  prefix. Only controllers use the class name as ID.

```yaml
services:
    _defaults:
        autoconfigure: true

    acme_foo.repository.member:
        class: Acme\FooBundle\Repository\MemberRepository
        arguments:
            - '@contao.framework'

    acme_foo.insert_tag.member_name:
        class: Acme\FooBundle\InsertTag\MemberNameInsertTag
        arguments:
            - '@acme_foo.repository.member'

    Acme\FooBundle\Controller\ContentElement\AcmeMemberController:
        arguments:
            - '@acme_foo.repository.member'
```

If the bundle already loads `src/` with `resource:` and autowiring, as the Contao docs show, keep that. Do **not**
define the same classes explicitly as well: their hooks then run twice.

A controller with a route that extends `AbstractController` needs
`calls: [[setContainer, ['@Psr\Container\ContainerInterface']]]` without autowiring. For content elements and
front end modules Contao does this itself.

**Where injection is impossible:** Contao creates old modules and elements, widgets and models itself. If such
a class has to stay, it only fetches one service with `System::getContainer()->get()`, and that service is
public. A private one ends in "has been removed or inlined when the container was compiled".

**Not services:** DTOs, models, entities, events, exceptions, the bundle class and the manager plugin.

## Repositories

One class per table in `src/Repository`. It is the only place with SQL, `Connection`, `Database`,
`Model::find…()` or `$model->save()`.

```php
/**
 * @internal
 */
class MemberRepository
{
    public function __construct(private readonly ContaoFramework $framework)
    {
    }

    public function find(int $id): Member|null
    {
        $this->framework->initialize();

        $model = $this->framework->getAdapter(MemberModel::class)->findById($id);

        return $model ? $this->createDto($model) : null;
    }

    private function createDto(MemberModel $model): Member
    {
        return new Member(
            (int) $model->id,
            (string) $model->firstname,
            (string) $model->lastname,
            (bool) $model->disable,
        );
    }
}
```

- **Through the model** for the core's tables and for every table with virtual fields. From 5.7 on, an editable
  DCA field without an `sql` key ends up in the JSON column `jsonData`. The model unpacks it, a DBAL row does not
  have the field. In 6.0 this also applies to the `player*` fields of `tl_content`, real columns in 5.7.
- **Through `Doctrine\DBAL\Connection`** for your own tables without virtual fields, for joins, aggregates and
  mass updates. Always with parameters. Add `doctrine/dbal` to `require`.
- `initialize()` is needed because commands, cron jobs and messages start without the framework. Calling it
  again does nothing.
- **Cast in one place**, where the DTO is created. Models return other types than DBAL rows and other types in
  6.0 than in 5.7; behind the repository there are only `int`, `string` and `bool`.
- From PHPStan level 9 on, casting a value from a row or from a field of your own in a model is an error, because
  its type is `mixed`. Describe the source instead of silencing it:
  `/** @var list<array{id: int|string, stars: int|string}> $rows */` above the query.
- Return a DTO, `null`, `list<Foo>` or a single value such as a count. Never a model, a `Collection`, a
  `Result` or a row.
- Write the values as they are stored and read them the same way. Decoding belongs to the output, see step 8 in
  [SKILL.md](../SKILL.md).
- No base repository and no interface with a single implementation.

**Exception: migrations.** They use `Connection` directly, as in the core. A migration must keep working when
the repository has long since moved on to another table structure.

## DTOs

Everything that passes from one of your classes to another, or into a new template, and has more than one value:
records, form input, responses of an API.

```php
final readonly class Member
{
    public function __construct(
        public int $id,
        public string $firstname,
        public string $lastname,
        public bool $disabled,
    ) {
    }
}
```

- In `src/Dto`, named after the thing: `Dto\Member`, not `MemberDto`. Symfony does not use such suffixes.
- Only the fields somebody reads. A DTO is not a copy of the table.
- No Contao classes inside, no `array $data`, no database access. `readonly class` needs PHP 8.2; for Contao 5.3
  on PHP 8.1 write `readonly` in front of each property.
- Twig reads the properties directly: `{{ member.firstname }}`.

**Where Contao dictates the signature**, its types stay: the row array of a callback, `ContentModel $model` in
`getResponse()`, `ResolvedInsertTag`. Read what you need there and pass on DTOs or single values. The settings of
the element itself come from this model, not from a repository.

**Two things get lost easily when a DTO replaces a model:**

- Variables of a published template. Overrides on the users' side rely on them, so keep each one and fill it from
  the DTO: `$template->firstname = $member->firstname`.
- Cache tags. If the old code tagged the response with a model, tag it by name:
  `$this->tagResponse('contao.db.tl_member.'.$member->id)`.

## Names

New classes and templates are named as in the core:

| What | Class | Name derived from it |
|---|---|---|
| Content element | `Controller\ContentElement\FooBarController` | Type `foo_bar`, template `content_element/foo_bar` |
| Front end module | `Controller\FrontendModule\FooBarController` | Type `foo_bar`, template `frontend_module/foo_bar` |
| DCA callback | `EventListener\DataContainer\FooBarListener` | – |
| Hook or event | `EventListener\FooBarListener` | – |
| Migration | `Migration\FooBarMigration` | – |
| Model of `tl_foo_bar` | `Model\FooBarModel`, registered in `TL_MODELS` | – |
| Repository of `tl_foo_bar` | `Repository\FooBarRepository` | Service `vendor_bundle.repository.foo_bar` |
| DTO | `Dto\FooBar`, without a suffix | – |

## Quality

ECS and Rector take care of formatting and types. They do not see this:

- **Compatibility.** Class names, service IDs, constructors and public methods that others may use stay. If one
  has to go, keep the old one working until the next major version: `trigger_deprecation('acme/foo-bundle',
  '2.1', '…')` in PHP (`symfony/deprecation-contracts` in `require`), `deprecated:` on the service or alias.
- **`@internal`** on new classes that nobody is meant to extend or call, so that they may change later. Do not
  make services `final`, or tests cannot stub them. DTOs are `final`.
- **Names:** `snake_case` with the bundle's prefix for service IDs, parameters and routes, `snake_case` for new
  Twig variables. `Interface`, `Trait` and `Exception` as suffix, `Abstract` as prefix, no other suffixes for the
  kind of type.
- **PHPDoc** only where it says more than the signature, e.g. `@return list<Rating>`.
- **Exceptions** as specific as possible. The message is a sentence with a capital letter and a full stop, names in
  double quotes.
- **`require`** lists every package whose classes `src/` uses, even if the core bundle brings it along.
- **No more than needed.** "Do not over-engineer!", says the core's own `AGENTS.md`: no factories, mappers,
  interfaces or options for a case that does not exist.
