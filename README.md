# Contao Skills

[![Installs on skills.sh](https://skills.sh/b/lindesbs/contao-skill?style=for-the-badge)](https://skills.sh/lindesbs/contao-skill)

Agent skills for [Contao CMS](https://contao.org) development. They work with Claude Code, Codex,
Cursor and every other agent that supports the [Agent Skills](https://agentskills.io) format.

## Installation

```bash
npx skills add lindesbs/contao-skill
```

## Skills

### contao-bundle

Creates a new bundle for Contao 5.7 and 6.0 that passes all checks from the first commit on. Ask your agent for
something like:

- "Create a Contao bundle with a content element for team members"
- "I need a Contao extension that imports events from another system"
- "Start a bundle acme/branches-bundle with its own back end module"

You can also use the generator without an agent:

```bash
php skills/contao-bundle/scripts/create.php acme/branches-bundle ./branches-bundle --profile=backend-module
```

| Profile | Contains |
|---|---|
| `minimal` | A service with a validated setting, used as a Twig filter |
| `content-element` | Fragment controller, palette, Twig template |
| `frontend-module` | The same as a front end module, with a repository |
| `backend-module` | Own table with DCA, callback and repository |
| `api` | Route with token, input checks and error codes |
| `integration` | HTTP client with DTO and error handling, command |
| `complex` | All of the above, plus an import from the client into the table |

Every bundle has the Contao Manager plugin, unit tests, ECS, Rector, PHPStan level 10, Deptrac, the same Composer scripts
(`composer qa` runs all checks), a GitHub workflow for both versions
of Contao, README, changelog and notes for contributors. Our own CI creates each profile, installs it in Contao 5.7 and 6.0
and uses it there.

### contao-develop

Adds features to a bundle that already exists. Your agent uses it on its own when you ask for something like:

- "Add a phone number to the branches and show it in the list"
- "Editors should only be able to edit branches in their own city"
- "Import this CSV file every hour"

For each kind of component there is a [guide](skills/contao-develop/references/components) with a minimal and a complete
example, typical mistakes, security, tests, differences between the versions and links to the official documentation:

content elements, front end modules, back end modules, DCA, callbacks, hooks and events, insert tags, Twig, services with
repositories, DTOs and models, migrations, commands, cron jobs, Messenger, API controllers, permissions, Stimulus and
translations.

The agent keeps to the style of your bundle and does not touch old code that has nothing to do with the feature. It only
reports what it noticed there. The examples are not just text: our CI puts them together to one bundle, runs all tools on
it and uses it in Contao 5.7 and 6.0.

### contao-release

Prepares a release. It tags and publishes only when you say so. Ask your agent for something like:

- "Which version number does this need?"
- "Prepare the release and write the changelog"
- "Set up a workflow that publishes our bundle"

It compares the public surface with the last tag: tables, elements, insert tags, services, settings, template variables, methods and
the supported versions. From this follows the lowest version number that is honest, and which upgrade notes are missing. It also
checks what Composer will really deliver, since files that Git ignores exist only on your computer. Without an agent:

```bash
php skills/contao-release/scripts/release.php ./my-bundle
```

[release.yml](skills/contao-release/assets/release.yml) is a workflow for GitHub that creates the tag only after all checks are green.

### contao-review

Reviews a bundle and writes a prioritised report. It changes nothing. Ask your agent for something like:

- "Analyse this Contao bundle against best practices and list all problems by priority"
- "Is this extension secure? We want to use it for a customer"
- "What would you improve in our bundle?"

It covers architecture, security, code quality, performance, compatibility, maintainability, accessibility and packaging. Every
finding has a severity, a file with line, a reason and a suggestion. Errors, recommendations and candidates that nobody
checked yet are kept apart. The report comes as Markdown and JSON. You can also run the search without an agent, it only
reads files:

```bash
php skills/contao-review/scripts/review.php ./my-bundle > findings.json
php skills/contao-review/scripts/review.php --markdown findings.json > report.md
```

The search finds what has a pattern. It cannot tell whether a permission is missing; that is what the agent reads the code for.

### contao-test

Sets up the checks, writes tests, and runs them in many versions. Ask your agent for something like:

- "Does our bundle work with Contao 6.0 and PHP 8.5?"
- "Write tests for the price calculation"
- "Are the lowest versions in our composer.json true?"

It has configurations for PHPUnit, Deptrac and PHPStan in the profiles legacy, standard and strict. Without an agent:

```bash
skills/contao-test/scripts/matrix.sh --php=8.3,8.5 --lowest ./my-bundle /tmp/matrix 5.7
```

`matrix.sh` writes `results.json` with every check, the reason if it was skipped, and the exact versions, plus JUnit reports.

### contao-upgrade

Upgrades Contao bundles from 4.x to 5.x and 6.0 and sets up ECS, PHPStan and Rector with the
official Contao rule sets. Ask your agent for something like:

- "Make this bundle compatible with Contao 5.7 and 6.0"
- "Convert the .html5 templates to Twig"
- "Replace the replaceInsertTags hook"
- "Add ECS, PHPStan and Rector to this Contao bundle"
- "Upgrade this bundle to Contao 6.0, without MariaDB and without containers"
- "Upgrade this bundle to Contao 6.0 and test it in my ddev project"

If you say nothing about testing, the agent uses a throwaway MariaDB and no containers. Without a
database it can only run the code checks and the bundle's own tests, not the bundle inside a real Contao.

Code the skill writes or migrates follows the standards of the Contao core and Symfony: behaviour lives in
services, database access in repositories, and data travels as DTOs. This is mandatory. Old code that already
works in the target versions is only listed in the report, unless you ask to have it converted too.

What it brings along:

| File | Purpose |
|---|---|
| [SKILL.md](skills/contao-upgrade/SKILL.md) | Workflow from taking stock to the release |
| [breaking-changes.md](skills/contao-upgrade/references/breaking-changes.md) | What is gone from 4.13 to 5.7 to 6.0, checked against the core source, plus commands for other versions |
| [versioning.md](skills/contao-upgrade/references/versioning.md) | Which change needs which version number |
| [architecture.md](skills/contao-upgrade/references/architecture.md) | Mandatory rules for services, repositories, DTOs, directories and names, with examples checked in 5.7 and 6.0 |
| [standards.md](skills/contao-upgrade/references/standards.md) | All rules for migrations with ID, reason, exceptions and check, plus the quality profiles legacy, standard and strict |
| [version-traps.md](skills/contao-upgrade/references/version-traps.md) | What works in 5.7 and breaks in 6.0, or the other way round |
| [no-gos.md](skills/contao-upgrade/references/no-gos.md) | What does not belong in a bundle: security, architecture, compatibility, coding style, plus search commands |
| [templates.md](skills/contao-upgrade/references/templates.md), [testing.md](skills/contao-upgrade/references/testing.md), [data-migration.md](skills/contao-upgrade/references/data-migration.md) | Details the agent only reads when the bundle needs them, including the way back after a failed migration |
| [assets/](skills/contao-upgrade/assets) | Config templates for ECS, PHPStan, Rector, Twig-CS-Fixer and EditorConfig |
| [matrix.sh](skills/contao-upgrade/scripts/matrix.sh) | Installs a bundle against several versions of Contao, PHP, Symfony and other packages, runs the tools and the bundle's tests, and lists known vulnerabilities |
| [test-app.sh](skills/contao-upgrade/scripts/test-app.sh) | Sets up real Contao installations with a throwaway MariaDB |
| [surface.php](skills/contao-upgrade/scripts/surface.php) | Lists what others may rely on in a bundle (tables, fields, types, templates, services, methods, …) and compares two states |
| [smoke.php](skills/contao-upgrade/scripts/smoke.php) | Checks that everything a bundle offers arrives in Contao, and renders its elements and modules |
| [probe.php](skills/contao-upgrade/scripts/probe.php) | Runs your checks inside a real Contao and reports the deprecations the bundle causes |

**Requirements:** PHP, Composer, curl, jq and network access to Packagist. `matrix.sh` also needs
rsync, `test-app.sh` a local MariaDB server. The scripts are written in Bash.

**Docker and ddev are not needed.** The skill and its scripts do not build or start any images. They use
the PHP, Composer and MariaDB installed on your machine, and are tested on macOS (Homebrew) and Ubuntu.
If you see images being built, that is your own project setup: ddev, for example, builds its images when
a project starts. You can run `matrix.sh` inside ddev's web container. `test-app.sh` has to run outside
of it, because that container has no MariaDB server.

**What the scripts do:** they install Composer packages and run them inside a working directory you
choose. Composer refuses packages with known vulnerabilities; only with `--legacy-compatibility` the scripts install them,
for tests with old versions of Contao. `test-app.sh` starts a MariaDB server that keeps its data in the temp directory, only listens
on a local socket and runs until you call `test-app.sh down`, which also deletes its data. Your bundle is
not modified.

**Status:** used to upgrade [lindesbs/memberqrcode](https://github.com/lindesbs/MemberQRCode) from
Contao 4.9 to 5.7 and 6.0. That bundle has an insert tag and templates, but no DCA, content elements
or modules; the entries on those topics come from reading the core source. Reports and corrections
are welcome as issues or pull requests.

## Changing the rules

The rules live in [rules/](rules) and the quality profiles in [profiles/](profiles). The readable
[standards/](standards), the `references/standards.md` in each skill and the PHPStan profiles are generated from them, because skills are
installed one by one and each needs its own copy. After a change run the following command (it needs Python with
PyYAML). CI fails if you forget it.

```bash
scripts/build-skills.py
```

## License

[MIT](LICENSE)
