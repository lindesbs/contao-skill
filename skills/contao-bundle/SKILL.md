---
name: contao-bundle
description: Creates new Contao CMS bundles and extensions for Contao 5.7 and 6.0 from a tested template, with AbstractBundle, Contao Manager plugin, services, validated configuration, PHPUnit tests, ECS, PHPStan level 10, Rector, GitHub Actions and documentation. Use whenever somebody wants to start, scaffold or generate a Contao bundle, extension or plugin, even if they only describe the feature, such as "I need a Contao extension that lists our branches" or "make me a content element as its own package". Not for changing or upgrading a bundle that already exists.
license: MIT
compatibility: Needs PHP 8.3 or newer (8.4 for Contao 6.0), Composer, jq and network access to Packagist. The scripts are PHP and Bash (macOS, Linux); matrix.sh also needs rsync, test-app.sh a local MariaDB server.
---

# Create a Contao bundle

Goal: a bundle that does what the user needs, installs in every target version and passes all checks from the first
commit on. The generator delivers a working example. Your work is to replace it with the real feature.

## 1. Settle what is needed

Take from the request what is there, and ask only for what you cannot know. Usually that is the package name.

- **Package name** `vendor/name`. The vendor is the user's name on Packagist or GitHub. Table names, types and service
  IDs are derived from it and end up in databases, so they cannot be changed easily later.
- **Profile**, from the feature:

| Profile | For | Example it contains |
|---|---|---|
| `minimal` | A few services | A service with a setting, as a Twig filter |
| `content-element` | A content element | Controller, palette, template |
| `frontend-module` | A front end module | The same, plus a repository that reads tables of the core |
| `backend-module` | Own table in the back end | DCA, callback, repository |
| `api` | Interface for other systems | Route with token, input checks and error codes |
| `integration` | Data from another system | HTTP client with DTO and errors, command |
| `complex` | Several of these in layers | All of the above, plus an import from the client into the table |

  Take the smallest one that fits. Several can be combined: `--profile=content-element,backend-module`.
- **Licence.** MIT if the user says nothing; name it in your summary.

## 2. Generate

```bash
php scripts/create.php acme/branches-bundle <directory> --profile=backend-module --description="Manages branches"
```

- The script shows namespace and prefix. `contao-` at the beginning of the name is left out. If the user wants
  another namespace, pass `--namespace='Vendor\NameBundle'`.
- It only writes into an empty directory, and takes the author from the Git configuration.
- For another licence than MIT, add the official text as `LICENSE`.

## 3. Replace the example

First read [references/standards.md](references/standards.md) (all rules) and
[references/architecture.md](references/architecture.md) (services, repositories, DTOs, directories and names).

- Rename or delete the example completely: classes, services, templates, DCA, language files, tests, README. Nothing about
  "reading time", "items" or "feed" may be left unless it is the feature.
- The type of an element or module and the name of its template follow from the class name:
  `AcmeBranchListController` becomes `acme_branch_list`. Keep the prefix, because all extensions share the types.
- Each setting in `configure()` needs a use. Delete the ones without.
- Remove packages from `require` that `src/` no longer uses, and add new ones.
- Write the tests along with the code. Every branch and calculation in services and repositories has one.
- Check against [references/no-gos.md](references/no-gos.md), and
  [references/version-traps.md](references/version-traps.md) for what differs between 5.7 and 6.0. Storing
  text from outside and printing it is one of these cases, see [references/encoding.md](references/encoding.md).

Do not add what nobody asked for: no interface with one implementation, no events, no settings "for later".

## 4. Validate and install

The scripts work in a separate working directory and do not change the bundle:

```bash
scripts/matrix.sh <bundle> <workdir> 5.7 6.0
scripts/test-app.sh up <bundle> <workdir> 5.7 6.0
php scripts/probe.php <workdir>/app-5.7 <bundle> scripts/smoke.php
php scripts/probe.php <workdir>/app-6.0 <bundle> scripts/smoke.php
scripts/test-app.sh down <workdir>
```

- `matrix.sh` runs ECS, Rector, PHPStan, Deptrac, PHPUnit and Twig-CS-Fixer in each version. Run it once with `--lowest` too, it
  shows whether the lowest versions in `composer.json` are true. `results.json` has all results, also what was skipped.
- `test-app.sh` installs the bundle in a real Contao with a throwaway MariaDB. Without MariaDB, say that this is missing;
  do not install it or start containers unasked.
- `smoke.php` checks that everything the bundle offers has arrived in Contao, and renders elements and modules. It
  does not know what they should show. Write a file for that with real data and look at the result, as described in
  [references/testing.md](references/testing.md).
- `matrix.sh` does not run `composer validate --strict`. Do it in the bundle, or run `composer qa` there, which has all checks.

## 5. Finish

- Go through the "Definition of Done" in [references/standards.md](references/standards.md).
- README: purpose, installation, every setting and template variable, one example. It has to match the code.
- `git init`, commits, a repository on GitHub, a tag and Packagist only when the user asks for them.
- Tell the user what the bundle does, which names are fixed from now on (table, types, settings), what was checked with
  which versions, and what was not.
