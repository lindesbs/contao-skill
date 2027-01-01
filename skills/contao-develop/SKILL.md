---
name: contao-develop
description: Adds and changes features in existing Contao CMS bundles and extensions for Contao 5.7 and 6.0, with a tested guide for each kind of component. Use whenever code in a contao-bundle is written or changed, such as content elements, front end modules, back end modules, DCA tables, fields and callbacks, hooks, event listeners, insert tags, Twig filters and templates, services, models, repositories, migrations, console commands, cron jobs, Messenger handlers, API routes, permissions and voters, Stimulus controllers or translations, even if the user only describes the feature, such as "add a phone number to the branches" or "editors should only see their own records". Not for creating a new bundle and not for moving a bundle to a newer Contao version.
license: MIT
compatibility: Needs PHP 8.3 or newer (8.4 for Contao 6.0), Composer, jq and network access to Packagist. The scripts are PHP and Bash (macOS, Linux); matrix.sh also needs rsync, test-app.sh a local MariaDB server.
---

# Develop features in a Contao bundle

Goal: the feature works in every Contao version the bundle supports, looks as if the authors of the bundle had written it,
and changes nothing else.

## 1. Look at the bundle first

- `composer.json`: which Contao, PHP and Symfony versions are supported? What you write has to work in all of them.
- Read the instructions of the project (`CONTRIBUTING.md`, `AGENTS.md`, `CLAUDE.md`, README) and one existing component of
  the kind you need. Adopt its structure, names, service style, language file format and test style.
- Look for what you can use: is there already a service or repository for the table?
- Run the checks of the bundle before you change anything, so that you know which errors are not yours.

The guides show the structure for new code. Where the bundle does it differently and it works, the bundle wins, with two
exceptions: security, and what is gone in one of its versions. New classes use services, repositories and DTOs, also if the
old ones do not; the rules are in [references/standards.md](references/standards.md).

**No unsolicited refactoring.** Do not convert, rename, move or format old code because the guide has something newer.
Report what you noticed at the end, one line each. If the feature cannot be built without changing old code, change only
that part and say why.

## 2. Read the guide for each component

Read only those you need. Each has a minimal and a complete example, mistakes, security, tests, versions and sources. All
examples belong to one bundle with the prefix `acme_branch`, and were checked together in Contao 5.7 and 6.0.

| The feature needs | Guide |
|---|---|
| Something editors put into an article | [content-elements.md](references/components/content-elements.md) |
| A list, detail page or form for the layout or a page | [frontend-modules.md](references/components/frontend-modules.md) |
| An entry or page in the back end | [backend-modules.md](references/components/backend-modules.md) |
| A table, or a field in the back end | [dca.md](references/components/dca.md) |
| Options, checks or generated values for a field | [callbacks.md](references/components/callbacks.md) |
| To react to something Contao or Symfony does | [hooks.md](references/components/hooks.md) |
| A value within any text | [insert-tags.md](references/components/insert-tags.md) |
| Formatting or data in templates | [twig.md](references/components/twig.md) |
| Logic, database queries, models, DTOs | [services.md](references/components/services.md) |
| To convert data that already exists | [migrations.md](references/components/migrations.md) |
| Something on the command line | [commands.md](references/components/commands.md) |
| Something at regular times | [cron.md](references/components/cron.md) |
| Something that takes long | [messenger.md](references/components/messenger.md) |
| An interface for other systems | [api-controllers.md](references/components/api-controllers.md) |
| Rules for who may do what | [security.md](references/components/security.md) |
| Interaction in the browser | [stimulus.md](references/components/stimulus.md) |
| Texts, so nearly always | [translations.md](references/components/translations.md) |

Then, if they apply: [architecture.md](references/architecture.md) for service configuration, settings and where each class and file belongs,
[encoding.md](references/encoding.md) for texts from outside that are stored or printed, and
[version-traps.md](references/version-traps.md) for what differs between the versions. For Contao 4.13 to 5.6 check every
class and attribute in the core of that version, the guides do not cover them.

If you do not find an answer, look into `vendor/contao/core-bundle` of the versions the bundle supports. It is more reliable
than what you remember.

## 3. Build it

- The smallest version that does what was asked for. No settings, events, interfaces or fields "for later".
- Everything that ends up in a database or in templates of the users is fixed once it is published: tables, columns, types of
  elements, insert tags, commands, routes, service IDs, template variables. Choose names with the prefix of the bundle.
- Do not change published names. If the feature requires it, ask first and keep the old one working.
- Changed columns need a [migration](references/components/migrations.md) so that no data is lost.
- Write a test for every branch and calculation, if the bundle has tests. For a bug, write the failing test first. If the
  bundle has none, do not add a test suite unasked.
- Add packages that `src/` uses directly to `require`.

## 4. Check it

Use the tools and settings of the bundle, and compare with the result from step 1. Do not add tools it does not have.

```bash
scripts/matrix.sh <bundle> <workdir> 5.7 6.0
scripts/test-app.sh up <bundle> <workdir> 5.7 6.0
php scripts/probe.php <workdir>/app-5.7 <bundle> scripts/smoke.php
php scripts/probe.php <workdir>/app-5.7 <bundle> <your checks>.php
scripts/test-app.sh down <workdir>
```

- Name the versions that the bundle supports. The scripts work in a separate directory and do not change the bundle.
- `matrix.sh` runs the tools the bundle has in each version, `test-app.sh` installs it in a real Contao with a throwaway
  MariaDB. Without MariaDB, say that this is missing; do not install it or start containers unasked.
- `smoke.php` only checks that everything arrives in Contao. Write a file of your own that uses the feature with real data,
  see [references/testing.md](references/testing.md), and look at the result.
- Search your changes for [references/no-gos.md](references/no-gos.md).
- Read your diff. Every changed line has to be there because of the feature.

## 5. Finish

- README, CHANGELOG and translations as the bundle does it. New settings and template variables have to be documented.
- Commit, push, tag or release only when the user asks for it.
- Tell the user what is new and which names are fixed from now on, whether they have to run `contao:migrate` or change
  something, what was checked with which versions and what was not, and what you noticed in the old code.
