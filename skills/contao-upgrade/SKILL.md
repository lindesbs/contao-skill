---
name: contao-upgrade
description: Upgrades Contao CMS bundles and extensions to newer Contao versions (4.x to 5.x to 6.0) and sets up ECS, PHPStan and Rector with the official Contao rule sets. Use whenever a contao-bundle has to be updated, made compatible with Contao 5 or 6, or moved to a new PHP or Symfony version for Contao. Also use for single steps such as converting .html5 templates to Twig, replacing the replaceInsertTags hook, turning @Hook or @Callback annotations into attributes, fixing Contao deprecations, or adding ecs/phpstan/rector to a Contao bundle, even if the user does not say "upgrade".
license: MIT
compatibility: Needs PHP, Composer, curl, jq and network access to Packagist. The bundled scripts are Bash (macOS, Linux); matrix.sh also needs rsync, test-app.sh also needs a local MariaDB server.
---

# Upgrade a Contao bundle

Goal: the bundle demonstrably works in every target version, with the smallest possible diff.
"Demonstrably" means booted and used inside a real Contao installation. ECS, Rector and PHPStan
do not find missing templates, broken service containers or wrongly encoded output.

## Principle: the installed core decides

Remembered Contao knowledge is often off by one version, and the deprecation messages and the
documentation are not always accurate either. Verified examples:

- 5.7 says the `replaceInsertTags` hook will no longer work in Contao 6. It still runs in 6.0,
  where the message names Contao 7 instead.
- `child_record_callback`, on the other hand, really is gone in 6.0.
- `DEPRECATED.md` of 6.0 says the service annotations go in Contao 7. They are already gone in 6.0.

So check every claim with `grep` in `vendor/contao/core-bundle` of the target version before
building on it.

## Architecture: mandatory

Every class you write or migrate meets the standard of the Contao core and of Symfony's bundles:

- **Services:** everything with behaviour is a service with constructor injection. No static helpers, no
  logic in DCA files, `config.php` or models.
- **Repositories:** all database access is in `src/Repository`. No SQL, `Connection`, `Database` or
  `Model::find…()` anywhere else, except in migrations.
- **DTOs:** records and other structured data move between your classes and into new templates as
  `final readonly` classes from `src/Dto`, never as a model or an array.

This does not cancel the smallest possible diff: code that already works in every target version stays as
it is and goes into the report, unless the user asks to convert it as well. Read
[references/architecture.md](references/architecture.md) before writing or migrating a class. It holds the
exact scope, examples for all three and the traps.

All rules with their IDs, reasons and exceptions are in [references/standards.md](references/standards.md).
Read it once before the first change.

## Workflow

### 1. Take stock

- Read `composer.json`, everything in `src/` and in `contao/` or `src/Resources/contao/`, and the README.
- List the public surface other people rely on: insert tags and their parameters, template names,
  hooks, services, DCA fields. None of it may change unnoticed.
- Settle the target versions. If the user names none, use the current LTS and the current major.
- Settle how to test, from what the user said when calling the skill:
  - **Nothing said:** both scripts from step 9, no containers. If MariaDB is not installed, ask whether to
    install it, to use containers or to go without a database.
  - **Without a database:** only `matrix.sh`. Say in the report that the bundle never ran inside a real
    Contao, and which checks from step 9 are therefore missing.
  - **With ddev or other containers:** `matrix.sh`, and the checks from step 9 in a Contao installation in
    those containers instead of `test-app.sh`.
  - Never build or start containers, `ddev start` included, unless the user asked for them.
- If the user's neighbouring projects have their own tool configs, follow their file names and
  Composer script names.

### 2. Resolve versions before touching code

Read current versions and PHP requirements from Packagist instead of guessing:

```bash
curl -s https://repo.packagist.org/p2/contao/core-bundle.json | jq -r '.packages[][] | "\(.version) \(.require.php? // "")"' | head -40
```

Check each third-party library as well. If its current major runs without errors on the new PHP
version, keep it. Another major jump only adds risk.

### 3. Find the breaks

Read [references/breaking-changes.md](references/breaking-changes.md). It lists verified breaks
from 4.13 to 5.7 to 6.0 and the commands to rebuild that list for other versions. Then search the
bundle for them.

Read [references/no-gos.md](references/no-gos.md) as well, before changing any code. It lists what
must not end up in the bundle, including traps that only show in one of the two versions, and a
search command for existing code.

### 4. composer.json

- Set `php` to the minimum of the lowest target version and `contao/core-bundle` to e.g. `^5.7 || ^6.0`.
- `require-dev`: `contao/easy-coding-standard`, `contao/rector`, `contao/manager-plugin`,
  `phpstan/phpstan`, `phpstan/phpstan-symfony`. With Twig templates also
  `vincentlanglet/twig-cs-fixer`, with tests `contao/test-case` in the same range as the core bundle.
- `type` is `contao-bundle`. `require` lists every package whose classes `src/` uses, for example
  `doctrine/dbal` for a repository, in the range the core bundle allows.
- `composer install` aborts without `allow-plugins`:

```json
"config": {
  "allow-plugins": {
    "contao-components/installer": true,
    "contao/manager-plugin": true,
    "dealerdirect/phpcodesniffer-composer-installer": false,
    "php-http/discovery": false
  }
},
"scripts": {
  "ecs:check": "ecs check",
  "ecs:fix": "ecs check --fix",
  "phpstan": "phpstan analyse --memory-limit=1G",
  "rector:check": "rector process --dry-run",
  "rector:fix": "rector process",
  "twig:check": "twig-cs-fixer lint",
  "twig:fix": "twig-cs-fixer lint --fix"
}
```

- Remove `classmap` entries for directories that no longer contain PHP code.
- Add `/vendor/` and `/composer.lock` to `.gitignore`.

### 5. ECS, PHPStan, Rector, Twig

Copy `assets/ecs.php`, `assets/rector.php` and `assets/phpstan.dist.neon` into the bundle and
adjust the paths (add `tests/` if it exists). The rule sets come from the official Contao packages.
Add custom rules only if the user asks for them.

`assets/phpstan.dist.neon` is the profile **legacy**, the default for an upgrade: level 6 with the same exception
as the core. Use another profile from [references/standards.md](references/standards.md) only if the user asks
for it, or if the bundle already has a higher level. For **standard** set `level: 8`, for **strict** set
`level: 10` and delete the `ignoreErrors` block. Never lower the level a bundle has.

If the bundle has Twig templates, copy `assets/twig-cs-fixer.php` as `.twig-cs-fixer.php` and adjust the
template path. It holds the core's rules, including names in snake_case. Do not rename a published
template to satisfy them: users' overrides depend on the name. Remove `FileNameRule` and
`DirectoryNameRule` instead.

If the bundle has no `.editorconfig`, copy `assets/editorconfig` under that name (tabs for PHP, CSS and
JavaScript in `contao/`, spaces elsewhere, as in the core). Adjust it to the bundle's directories and to
the indentation its files already have.

Keep ECS and Rector away from the legacy code in `contao/` and `src/Resources/contao/`; the core does
not apply these rule sets there either. The ECS set also replaces `==` with `===`, which changes the
result for database values. Review each of these changes in `src/` too.

PHPStan only reads, so it should check the legacy code: if `contao/` has classes (modules, elements,
models), add it to `paths`. Otherwise calls to methods the core has removed go unnoticed.

### 6. Migrate the code

- Register services through attributes (`#[AsHook]`, `#[AsCallback]`, `#[AsInsertTag]`,
  `#[AsContentElement]`, …) with `autoconfigure: true`, and remove the matching entries in
  `config.php` and any `_instanceof` blocks. Keeping both registers the code twice, and an
  `_instanceof` on a removed interface (`ContainerAwareInterface`) stops the container from building.
- Move the database access of a migrated class into a repository that returns DTOs, and its logic into a
  service, as in [references/architecture.md](references/architecture.md).
- Keep the existing structure, class names and directories as long as they work.
  `src/Resources/contao` is still found in 6.0, so there is no need to move it.
- Preserve parameter behaviour: walk through missing, empty and unknown values one by one. When an
  insert tag is migrated, the old "is there a parameter at all?" check is easily lost.
- Name **new** classes and templates as the core does:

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

- The type is stored in the database. When an existing element or module becomes a controller, set the old
  type explicitly (`#[AsContentElement('old_type')]`), or existing records lose their element.
- Partial templates start with an underscore (`component/_foo.html.twig`). New element and module
  templates extend `@Contao/content_element/_base.html.twig` or `@Contao/frontend_module/_base.html.twig`.

### 7. Templates

Contao 6.0 only knows Twig. For bundles that support both 5.7 and 6.0:

- Replace `.html5` with a `.html.twig` of the same name. Keep the `.html.twig` extension even for
  plain-text output: if a user still has an `.html5` override of the same name in 5.7, a
  `.txt.twig` makes Contao throw "incompatible types" when rendering any template at all.
  `cache:clear` does not report this, `debug:contao-twig <name>` does.
- For non-HTML output (vCard, CSV, mail text) use `{% autoescape false %}` and handle the encoding
  in PHP at the point of output.
- `FrontendTemplate` is deprecated, but it works in both versions and keeps users' own `.html5`
  templates alive in 5.7. A direct `$twig->render()` does not.
- PHP swallows the line break right after `?>`, Twig does not swallow the one after `}}`. Blank
  lines that only compensated for this can go.

### 8. Check the encoding (security)

Up to 5.7 user input is stored HTML-encoded in the database (`&#40;`, `&#60;`). Contao 6.0 stores
it raw and migrates existing data. This affects every place that outputs database values:

- HTML without escaping (`<?= $x ?>`, `|raw`, `autoescape false`, string concatenation in PHP) was
  mostly harmless up to 5.7 and is an XSS hole in 6.0. In PHP use `StringUtil::specialchars()`
  without further arguments: it leaves existing entities alone in 5.7 and encodes them in 6.0, which
  matches how each version stores its data.
- Non-HTML output (QR code, CSV, JSON, mail) shows visible entities in 5.7, e.g.
  `Miller &#40;Ltd&#41;`. Decode it with `StringUtil::revertInputEncoding()`. The method exists in
  both versions; on raw data in 6.0 it changes nothing except entities a user typed literally.

### 9. Verify

The scripts live in this skill's directory, work in a separate working directory and do not
modify the bundle.

```bash
scripts/matrix.sh <bundle> <workdir> 5.7 6.0
scripts/test-app.sh up <bundle> <workdir> 5.7 6.0
scripts/test-app.sh down <workdir>
```

`matrix.sh` installs the bundle per version and runs ECS, Rector and PHPStan, plus Twig-CS-Fixer and
PHPUnit if the bundle has a config file for them. `test-app.sh` sets up
a real Contao per version with its own throwaway MariaDB. If a target needs a different PHP than the
one in the path, prefix the command, e.g. `PHP=/opt/homebrew/opt/php@8.4/bin/php`.

Then trigger the bundle's feature inside the booted Contao, for example:

```php
require "$app/vendor/autoload.php";
$kernel = Contao\ManagerBundle\HttpKernel\ContaoKernel::fromInput($app, new Symfony\Component\Console\Input\ArgvInput(['x', '--env=prod']));
$kernel->boot();
$container = $kernel->getContainer();
$container->get('contao.framework')->initialize();
echo $container->get('contao.insert_tag.parser')->replaceInline('{{my_tag::1}}');
```

Cover at least:

- old against new template output with the same data
- umlauts, `&`, `<`, brackets and quotes in the data, in 5.7 also encoded (`&#40;`)
- no parameter, empty parameter, unknown record
- template overrides in `templates/`: `.html.twig` in both versions, `.html5` in 5.7
- the actual result: decode the QR code, parse the CSV; "an image came back" is not enough

Insert test data with `--default-character-set=utf8mb4`. Otherwise broken umlauts look like a bug
in the bundle.

If the bundle has tests, write the failing test first for a bug you fix, and run all tests in every
version. Do not add a test suite to a bundle that has none unless the user asks for it.
`contao/test-case` replaces the Contao framework, so such a test needs no database:

```php
class MemberRepositoryTest extends Contao\TestCase\ContaoTestCase
{
    public function testReturnsNullForAnUnknownMember(): void
    {
        $framework = $this->createContaoFrameworkStub([
            MemberModel::class => $this->createConfiguredAdapterStub(['findById' => null]),
        ]);

        $this->assertNull((new MemberRepository($framework))->find(42));
    }
}
```

This only works for code that gets the models through `ContaoFramework::getAdapter()`. For a filled model
use `createClassWithPropertiesStub(MemberModel::class, ['firstname' => 'Jörg'])`. Everything behind the
repository needs no Contao in the test: pass a stub of the repository that returns a DTO.

### 10. Finish

- README: requirements, template examples in Twig, a note on converting custom templates.
- After every `ecs --fix`, run the tools again in all versions.
- Go through the "Definition of Done" in [references/standards.md](references/standards.md).
- Check the complete diff against [references/no-gos.md](references/no-gos.md) and
  [references/architecture.md](references/architecture.md). The second search command in the no-gos finds database
  access and container calls outside the repositories. In the classes you wrote or migrated it must find nothing.
- A higher minimum version of Contao or PHP is a breaking change: recommend a new major version, or
  at least a new minor version for `0.x`, so that existing installations are not pulled along.
- Commit, push and tag only when asked. With Packagist connected, a tag is public within minutes.
- Report what changes for users, what was verified (with exact versions), what was not, and which old
  classes still do without services, repositories and DTOs.
