---
name: contao-test
description: Sets up and runs the quality checks of Contao CMS bundles, with PHPUnit, PHPStan, ECS, Rector, Deptrac, Twig-CS-Fixer, Composer audit, GitHub Actions and a matrix of Contao, PHP, Symfony and Doctrine versions, and tests a bundle inside a real Contao installation. Use whenever a contao-bundle needs tests, a test fails, the CI is red, a check has to be added or made stricter, or somebody asks "does this work with Contao 6", "which versions does it run with", "write tests for this service", "raise the PHPStan level" or "test with the lowest dependencies". Not for a review of the code, and not for moving a bundle to a newer Contao version.
license: MIT
compatibility: Needs PHP 8.3 or newer (8.4 for Contao 6.0), Composer, jq and network access to Packagist. The scripts are PHP and Bash (macOS, Linux); matrix.sh also needs rsync, test-app.sh a local MariaDB server.
---

# Test a Contao bundle

Goal: the user knows what works, in which exact versions, and what nobody checked. A test that cannot fail is worth nothing, and a
check that did not run is not a passed check.

## 1. See what is there

- Which tools does the bundle have, at which level, and what do they say now? Write it down before you change anything.
- Which versions of Contao, PHP and Symfony does `composer.json` promise?
- Choose the profile from [references/standards.md](references/standards.md): an existing bundle keeps its own level, at least
  **legacy**. **strict** is for new bundles. Do not lower a level.

Only do what was asked for. "Write a test for this service" does not include a new CI. A bundle without tests or tools gets them
only if the user wants them.

## 2. Set up the tools

If this was asked for: [references/tools.md](references/tools.md) has the configuration for each profile, the names of the Composer
scripts, and when Doctrine rules, Deptrac, the PHPUnit bridge, coverage and mutation tests are worth it.

New tools find old errors. Do not fix them all along the way: report how many there are and of which kind, and let the user choose
between fixing, a baseline (profile legacy) and a lower scope.

## 3. Write tests

- Begin where an error would hurt most: calculations, conditions, queries, permissions, imports. Getters and wiring need no test.
- For a bug, first write the test that fails, and look at it failing for the right reason.
- Check the result, not that a method was called. Break the code once on purpose: if the test stays green, it is no test.
- Test empty, unknown and odd values: `0`, `''`, an unknown ID, umlauts, `&`, `<`, quotes, for 5.7 also encoded values.
- Examples for repositories, models and the Contao framework are in [references/testing.md](references/testing.md).

## 4. Run the versions

```bash
scripts/matrix.sh <bundle> <workdir> 5.7 6.0
scripts/matrix.sh --php=8.3,8.5 --lowest <bundle> <workdir> 5.7
```

| Question | Option |
|---|---|
| Do the PHP versions work that `composer.json` promises? | `--php=8.3,8.4,8.5` |
| Do both Symfony versions work? | `--symfony=7.4,8.2`; choose maintained versions, Composer refuses the others |
| Do both versions of Doctrine DBAL work in Contao 5.7? | `--with=doctrine/dbal:^3.7`, then `--with=doctrine/dbal:^4.3` |
| Are the lower limits in `composer.json` true? | `--lowest` |
| Is the computer overloaded? | `--jobs=2` |
| Does it still run in an old Contao with known vulnerabilities? | `--legacy-compatibility` |

- It works on copies, and only runs tools that have a config file. Combinations that Contao itself does not support are skipped.
- `results.json` has every check with its result and the exact versions, `junit-*.xml` is for CI systems.
- `--legacy-compatibility` is for old versions only. Without it, Composer refuses packages with known vulnerabilities, and that is a
  result: name it. With it, they are listed as `WARNING audit`. Never use it to get a current version green.
- Do not test every combination. The lowest and the highest version of each, plus those the bundle treats differently, are enough.

## 5. Use it inside a real Contao

Unit tests do not find missing templates, broken containers or wrong tables.

```bash
scripts/test-app.sh up <bundle> <workdir> 5.7 6.0
php scripts/probe.php <workdir>/app-6.0 <bundle> scripts/smoke.php
php scripts/probe.php <workdir>/app-6.0 <bundle> <your checks>.php
scripts/test-app.sh down <workdir>
```

`smoke.php` is the same check for every bundle: is it loaded, does everything it offers arrive in Contao, and can its elements and
modules be rendered? What your own file should cover is in [references/testing.md](references/testing.md). Without MariaDB, say that
this part is missing; do not install it or start containers unasked. Always run `down`, also after an error.

## 6. When something fails

- Read the log and find the cause. Is it the bundle, the test, the tool or the computer? Say which.
- Fix the cause if that was the task. Otherwise report it with the log.
- Never make it green in another way: no deleted or skipped test, no weaker assertion, no `ignoreErrors`, no lower level, no `|| true`
  in the CI. If a test is wrong, say why before you change it.
- After three attempts without progress, stop and report what you know.

## 7. Report

A table with a row per check and a column per version, with exact versions and `ok`, `failed` or `skipped` with the reason. Below it
what was not checked at all. Do not write "all tests pass" if some were skipped.
