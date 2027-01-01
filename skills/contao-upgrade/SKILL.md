---
name: contao-upgrade
description: Upgrades Contao CMS bundles and extensions to newer Contao versions (4.x to 5.x to 6.0) and sets up ECS, PHPStan and Rector with the official Contao rule sets. Use whenever a contao-bundle has to be updated, made compatible with Contao 5 or 6, or moved to a new PHP or Symfony version for Contao. Also use for single steps such as converting .html5 templates to Twig, replacing the replaceInsertTags hook, turning @Hook or @Callback annotations into attributes, fixing Contao deprecations, or adding ecs/phpstan/rector to a Contao bundle, even if the user does not say "upgrade".
license: MIT
compatibility: Needs PHP, Composer, curl, jq and network access to Packagist. The bundled scripts are Bash (macOS, Linux) and PHP; matrix.sh also needs rsync, test-app.sh also needs a local MariaDB server.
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

## Standards: mandatory

Read both before the first change:

- [references/standards.md](references/standards.md): all rules with ID, reason, exceptions and check.
- [references/architecture.md](references/architecture.md): how to build services, repositories and DTOs, and
  the directories and names of classes and files. Every class you write or migrate follows it.

This does not cancel the smallest possible diff: code that already works in every target version stays as it is
and goes into the report, unless the user asks to convert it as well.

## Workflow

### 1. Take stock

- Read `composer.json`, everything in `src/` and in `contao/` or `src/Resources/contao/`, and the README.
- Record the public surface other people rely on, before you change anything:

  ```bash
  php scripts/surface.php <bundle> > <workdir>/surface-before.txt
  ```

  Add by hand what the script cannot see: insert tags of a `replaceInsertTags` hook with their parameters,
  template variables, and settings of the bundle.
- Copy [assets/migration-report.md](assets/migration-report.md) into the working directory, not into the bundle, and
  fill it in as you go.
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

Read these three before changing any code, and search the bundle for what they list:

- [references/breaking-changes.md](references/breaking-changes.md): what is gone from 4.13 to 5.7 to 6.0, in Contao
  and in Doctrine, and the commands to rebuild the list for other versions.
- [references/version-traps.md](references/version-traps.md): what works in one of the two versions and breaks in the
  other. Needed as soon as 6.0 is a target.
- [references/no-gos.md](references/no-gos.md): what never belongs in a bundle, with search commands.

If the bundle has tables, fields or migrations of its own, read
[references/data-migration.md](references/data-migration.md) too.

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
  "analyse": "phpstan analyse --memory-limit=1G",
  "lint": ["@composer validate --strict", "ecs check", "twig-cs-fixer lint"],
  "qa": ["@lint", "@rector:check", "@analyse", "@test", "@composer audit"],
  "qa:fix": ["@rector:fix", "ecs check --fix", "twig-cs-fixer lint --fix"],
  "rector:check": "rector process --dry-run",
  "rector:fix": "rector process",
  "test": "phpunit"
}
```

- Leave out the tools the bundle does not have, and keep the names of scripts that already exist.

- Remove `classmap` entries for directories that no longer contain PHP code.
- Add `/vendor/` and `/composer.lock` to `.gitignore`.

### 5. ECS, PHPStan, Rector, Twig

Copy `assets/ecs.php`, `assets/rector.php` and `assets/phpstan.dist.neon` into the bundle and
adjust the paths (add `tests/` if it exists). The rule sets come from the official Contao packages.
Add custom rules only if the user asks for them.

`assets/phpstan.dist.neon` is the profile **legacy**, the default for an upgrade: level 6 with the same exception
as the core. Use another profile from [references/standards.md](references/standards.md) only if the user asks
for it, or if the bundle already has a higher level. For **standard** set `level: 8`, for **strict**
`level: 10`, and delete the `ignoreErrors` block for both. Never lower the level a bundle has.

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
- The type is stored in the database. When an existing element or module becomes a controller, set the old
  type explicitly (`#[AsContentElement('old_type')]`), or existing records lose their element.

### 7. Templates

If the bundle has templates, read [references/templates.md](references/templates.md): `.html5` to Twig without
breaking the users' own templates.

### 8. Check the encoding (security)

Contao stores input HTML-encoded up to 5.7 and raw from 6.0 on. What was harmless before can be an XSS hole in 6.0.
Go through every place that outputs database values, as described in [references/encoding.md](references/encoding.md).

### 9. Verify

The scripts live in this skill's directory, work in a separate working directory and do not
modify the bundle.

```bash
scripts/matrix.sh <bundle> <workdir> 5.7 6.0
scripts/test-app.sh up <bundle> <workdir> 5.7 6.0
scripts/test-app.sh down <workdir>
```

`matrix.sh` installs the bundle per version and runs ECS, Rector and PHPStan, plus Twig-CS-Fixer and
PHPUnit if the bundle has a config file for them. `results.json` has every result with the exact versions, also the checks that
were skipped. `--lowest`, `--php=8.3,8.5` and `--symfony=7.4,8.2` test more combinations. `test-app.sh` sets up
a real Contao per version with its own throwaway MariaDB. If a target needs a different PHP than the
one in the path, prefix the command, e.g. `PHP=/opt/homebrew/opt/php@8.4/bin/php`.

Composer refuses packages with known vulnerabilities. For an old version of Contao that has none without, both scripts take
`--legacy-compatibility` as their first argument. Never use it for a target version: there the refusal is a finding. The scripts list the
vulnerabilities in both cases, they belong in the report.

Then use the bundle's features inside the booted Contao. Write a file that uses all of them and run it in every
version. It also reports the deprecations the bundle causes in Contao, Symfony and Doctrine:

```bash
php scripts/probe.php <workdir>/app-6.0 <bundle> scripts/smoke.php
php scripts/probe.php <workdir>/app-6.0 <bundle> <workdir>/checks.php
```

`smoke.php` is the quick check before it: does everything the bundle offers arrive in Contao, and can its elements and
modules be rendered?

What the file has to cover, and how to write PHPUnit tests, is in [references/testing.md](references/testing.md).

### 10. Finish

- Compare the public surface. A line that is gone can break somebody's website: restore it, keep the old name as
  deprecated, or name it in the report. An old state from Git can be compared as well:
  `php scripts/surface.php <old> <new>`.

  ```bash
  php scripts/surface.php <bundle> | diff <workdir>/surface-before.txt -
  ```

- README: requirements, template examples in Twig, a note on converting custom templates.
- After every `ecs --fix`, run the tools again in all versions.
- Go through the "Definition of Done" in [references/standards.md](references/standards.md).
- Check the complete diff against [references/no-gos.md](references/no-gos.md) and
  [references/architecture.md](references/architecture.md). The second search command in the no-gos finds database
  access and container calls outside the repositories. In the classes you wrote or migrated it must find nothing.
- Recommend a version number, see [references/versioning.md](references/versioning.md). A higher minimum version of Contao or PHP
  is a breaking change and needs a new major version, or a new minor version for `0.x`.
- Commit, push and tag only when asked. With Packagist connected, a tag is public within minutes.
- Give the user the completed migration report: what changes for users, what was verified (with exact versions), what
  was not, how to go back, and which old classes still do without services, repositories and DTOs.
