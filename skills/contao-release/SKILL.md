---
name: contao-release
description: Prepares releases of Contao CMS bundles and extensions, with the right version number, a changelog, upgrade notes, a table of supported versions and a check that the package can be installed. Compares the public surface with the last tag and finds breaks nobody intended. Use whenever a contao-bundle should be released, tagged or published on Packagist, or somebody asks "which version number does this need", "is this a breaking change", "write the changelog", "write upgrade notes", "can we publish this" or "set up a release workflow", even if they only say "let's ship it". It prepares everything, and only tags and publishes when told to. Not for upgrading a bundle to a newer Contao version.
license: MIT
compatibility: Needs PHP 8.3 or newer, Git, tar, Composer and jq. The scripts are PHP and Bash (macOS, Linux); matrix.sh also needs rsync and network access to Packagist, test-app.sh a local MariaDB server.
---

# Release a Contao bundle

Goal: a version that installs, whose number tells the truth, and whose notes say what users have to do.

**Preparing is not publishing.** Commit, push, tag, create a release or change Packagist only when the user tells you to in this
conversation, and only the step they named. "Prepare the release" does not include the tag. With Packagist connected, a tag is
public within minutes and cannot be taken back.

## 1. See what changed

```bash
php scripts/release.php <bundle>
```

It compares the last commit with the last tag, as Composer delivers both, and changes nothing. The report shows what breaks, what is
new, which version that needs at least, and what is still missing. It runs the DCA files and `config.php` of the bundle, so only use
it on bundles you trust.

If there are changes that are not committed, ask whether they belong to the release. Tags that are only on the server are missing until
`git fetch --tags`.

## 2. Look at the breaks

For each entry below "Breaks": was it intended?

- **By accident:** report it. If the user wants, restore it, or keep the old name and mark it as deprecated.
- **Intended:** it needs upgrade notes. Would a deprecated old name spare the users the work? Then suggest it.
- Something marked `@internal` or never released is no break.

"Look at these" are changes that only sometimes break something: constructors, optional parameters, changed columns. Decide with
[references/versioning.md](references/versioning.md).

Then read the diff since the last tag for what has no name: changed defaults, other HTML, other conditions, other results,
migrations. No script finds these.

```bash
git diff <last tag>..HEAD -- src contao config templates public
```

## 3. Choose the number

With the table in [references/versioning.md](references/versioning.md). It is at least what `release.php` says, and higher if you
found more in the diff. Give the user the number with the one reason that decides it. If they want a lower one, say what will break
for whom, and leave the decision to them.

## 4. Write the notes

- **CHANGELOG.md:** a section `## [1.3.0] - 2026-12-31` with the parts Added, Changed, Deprecated, Removed, Fixed and Security, only
  those that have entries. Keep the format the bundle already has. The commits are your source, not your text: write what a user
  notices, leave out what they do not.
- **UPGRADE.md:** if something breaks, with an example before and after for each break.
- **README.md:** the requirements, new settings and variables, and the table of versions if there is more than one line.
- Say honestly if a migration changes data, and how to go back.
- Name people and issues only as they appear in the repository.

| Not | But |
|---|---|
| Refactor BranchRepository | (leave it out) |
| Add nullable phone column | Branches can have a phone number. Run `contao:migrate` after the update |
| Fix #42 | The list no longer shows branches that are not published (#42) |

## 5. Check the release

After the last commit, because the checks count for exactly that state:

```bash
scripts/matrix.sh --lowest <bundle> <workdir>/matrix 5.7 6.0
php scripts/release.php <bundle> 1.3.0 --results=<workdir>/matrix/results.json
```

Then install the package from its archive. In the working copy, files are present that Composer does not deliver:

```bash
mkdir -p <workdir>/package
git -C <bundle> archive HEAD | tar -x -C <workdir>/package
scripts/test-app.sh up <workdir>/package <workdir>/app 5.7 6.0
php scripts/probe.php <workdir>/app/app-6.0 <workdir>/package scripts/smoke.php
scripts/test-app.sh down <workdir>/app
```

If the version contains a migration, also install the last release first, fill it with data, and update. Without MariaDB, say that this
part is missing; do not install it or start containers unasked.

A failed check stops the release. If the user wants it anyway, that is their decision, but it goes into your report. Never change a
test or a check to get a release through.

## 6. Hand over

Tell the user: the number and why, what breaks, the notes, what was checked with which versions, what was not. Then list the steps
that publish it, and ask which of them you should do:

1. Commit and push the notes.
2. Create the tag on this commit, with the prefix the other tags have (`v1.3.0` or `1.3.0`), and push only this tag.
3. Create the release on GitHub with the section from the changelog.

**With a workflow:** [assets/release.yml](assets/release.yml) does steps 2 and 3 after a click in GitHub, and only if all checks are
green. If the user wants it, copy it to `.github/workflows/` and add `workflow_call:` below `on:` in the `ci.yml`. A workflow that starts
with the tag is too late: the tag is what Packagist publishes.

## After the release

- Look at Packagist: is the version there, with the right requirements? The Contao Manager shows it a little later.
- **Something is wrong?** Never move or delete the tag. Fix it and publish the next number. If the version does damage, write that at
  the top of its release notes.
- **Security hole:** prepare the fix without a public issue or a telling commit message, publish it for all maintained versions at the
  same time, and describe the hole afterwards. GitHub has private advisories for this.

The rules with their IDs are in [references/standards.md](references/standards.md).
