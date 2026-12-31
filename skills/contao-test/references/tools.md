# Tools and their configuration

For PHPUnit 12.5, PHPStan 2, Rector 2, Deptrac 4.7, Composer 2.11, Contao 5.7 and 6.0 (2026-12-30).

## Composer scripts

The same names in every bundle, so that people, agents and CIs do not have to look them up. Do not rename scripts an existing
bundle already has. Leave out what it does not use.

```json
"scripts": {
    "analyse": "phpstan analyse --memory-limit=1G",
    "architecture": "deptrac analyse --no-cache --no-progress",
    "lint": ["@composer validate --strict", "ecs check", "twig-cs-fixer lint"],
    "qa": ["@lint", "@rector:check", "@analyse", "@architecture", "@test", "@composer audit"],
    "qa:fix": ["@rector:fix", "ecs check --fix", "twig-cs-fixer lint --fix"],
    "rector:check": "rector process --dry-run",
    "rector:fix": "rector process",
    "test": "phpunit",
    "test:coverage": ["@putenv XDEBUG_MODE=coverage", "phpunit --coverage-text --coverage-clover=var/coverage.xml"],
    "test:functional": "phpunit --group=functional --do-not-fail-on-empty-test-suite",
    "test:integration": "phpunit --group=integration --do-not-fail-on-empty-test-suite",
    "test:unit": "phpunit --exclude-group=integration,functional"
}
```

- `composer qa` runs everything that is mandatory and changes nothing. Only `qa:fix` and `rector:fix` change files.
- There is no script `audit`: `composer audit` is a command of Composer, and a script with that name would be ignored. With
  `"config": {"audit": {"abandoned": "report"}}` it lists abandoned packages without failing because of them.
- `audit` needs a network connection. A new vulnerability in a package of others turns the check red without a change in the bundle.
  That is intended: update the package, or wait for the fix and say so.

## PHPUnit

Copy [../assets/phpunit.dist.xml](../assets/phpunit.dist.xml). It fails on warnings, notices and deprecations, but only on
deprecations the bundle causes: `ignoreIndirectDeprecations` leaves out those between other packages, which are many with the lowest
dependencies. Three kinds of tests,
told apart by a group and not by a directory, so that a small bundle needs no empty ones:

| Kind | Needs | Marked with |
|---|---|---|
| Unit | Nothing. Contao is replaced with `contao/test-case` or stubs | – |
| Integration | A database, SQLite in memory is enough for simple queries | `#[Group('integration')]` |
| Functional | A booted Contao | `#[Group('functional')]` |

SQLite accepts more than MariaDB, such as a text in a number column. A query with functions of MariaDB belongs into
`scripts/probe.php` or a functional test.

**Symfony PHPUnit Bridge:** not needed by default, and Contao itself does not use it either. PHPUnit 12 reports deprecations on its
own. Add `symfony/phpunit-bridge` if tests need its mocks for time or DNS:

```xml
<extensions>
    <bootstrap class="Symfony\Bridge\PhpUnit\SymfonyExtension"/>
</extensions>
```

For the time alone, `Symfony\Component\Clock\MockClock` is enough if the class gets a `ClockInterface`.

**Coverage:** `composer test:coverage` needs Xdebug or PCOV, and fails with a warning without them. Use it to find code without tests,
not as a goal: a percentage says nothing about whether the tests check anything.

**Mutation tests** answer that question: Infection changes the code and expects the tests to fail. Worth it for calculations, prices
and permissions, optional otherwise. Run it for single classes, not in every CI run. This part was not tried out here:

```bash
composer require --dev infection/infection
vendor/bin/infection --filter=src/Service/PriceCalculator.php
```

## PHPStan

Copy the file of the profile as `phpstan.dist.neon`, and add `tests` to the paths if there are any:
[legacy](../assets/phpstan-legacy.dist.neon), [standard](../assets/phpstan-standard.dist.neon),
[strict](../assets/phpstan-strict.dist.neon).

**Doctrine:** a bundle that uses the connection, the query builder or Contao models does not need more. With entities of its own
(`doctrine/orm`), add `phpstan/phpstan-doctrine`; it checks repositories, DQL and column types:

```yaml
includes:
    - vendor/phpstan/phpstan-doctrine/extension.neon
    - vendor/phpstan/phpstan-doctrine/rules.neon
```

**Instead of ignoring:** an ignored pattern also hides the next error of its kind.

| Error | Solution |
|---|---|
| `missingType.iterableValue` | `@param list<int>`, `@return array<string, string>`, or a DTO |
| `Cannot access property … on Model\|null` | Handle `null`, do not use `assert()` for data that can be missing |
| Rows of `fetchAllAssociative()` are `mixed` | `/** @var list<array{id: int\|string, name: string}> $rows */` once in the repository, then a DTO |
| Magic properties of models and templates | `universalObjectCratesClasses` as in the assets |
| `Call to undefined method` that only exists in one version | `method_exists()`, PHPStan then understands it |
| An error in a class of others | `ignoreErrors` with `identifier`, `path` and `count`, and a comment why |

**Baseline:** only in the profile legacy, for errors that existed before. `vendor/bin/phpstan --generate-baseline` writes it once. New
errors never go in, and an entry whose error is fixed is removed; PHPStan reports it as unmatched.

**Raising the level:** one level at a time, and look at the number of errors before you begin.

## Deptrac

Copy [../assets/deptrac.yaml](../assets/deptrac.yaml). It checks the core of [the architecture](standards.md): only repositories and
migrations use the database, and DTOs know nothing of Contao. It only makes sense if the bundle has these directories. For an existing bundle,
`skip_violations` names the classes that do not follow yet, so that no new ones are added.

It sees which class uses which, not what a method does: `PageModel::findByPk()` in a controller passes, because the signatures of
Contao need the models there too. Look for that in a review.

Why Deptrac and not PHPArkitect: the rules here are about directories and packages, which is four lines of YAML in Deptrac and a PHP
file in PHPArkitect. If a bundle already uses PHPArkitect, keep it.

## Rector

`withPhpSets()` without arguments takes the version from `php` in
`require`, and from its **lowest** version. So with `^8.3` Rector does not write code that only runs with 8.4. Do not name a version,
or the two drift apart.

```php
return RectorConfig::configure()
    ->withSets([Contao\Rector\Set\SetList::CONTAO])
    ->withPhpSets()
    ->withPaths([__DIR__.'/src', __DIR__.'/tests'])
    ->withRootFiles()
;
```

## CI

One job per version of Contao, with the lowest and highest PHP, and one with the lowest dependencies:

```yaml
strategy:
  fail-fast: false
  matrix:
    include:
      - { contao: '5.7', php: '8.3' }
      - { contao: '5.7', php: '8.3', lowest: '--prefer-lowest --prefer-stable' }
      - { contao: '5.7', php: '8.5' }
      - { contao: '6.0', php: '8.4' }
      - { contao: '6.0', php: '8.5' }
steps:
  - run: composer update --no-interaction --no-progress --with "contao/core-bundle:~${{ matrix.contao }}.0" ${{ matrix.lowest }}
  - run: composer ${{ matrix.lowest && 'test' || 'qa' }}
```

With the lowest dependencies only the tests run: old versions of the tools report other errors, and nobody uses them.
