# What to look for

What `scripts/review.php` finds is not repeated here. The rules with their IDs are in [standards.md](standards.md), the wrong and
right ways in [no-gos.md](no-gos.md). Skip what the bundle does not have.

## Security

Follow each value from where it enters to where it is used. Enter: request, form, URL, CSV or API, and everything editors write.
Use: SQL, HTML, insert tags, file names, commands, e-mails, redirects.

- **Permissions.** For every route, callback and own back end page: who may call it, and where is this checked? A login is not a
  permission. Can somebody read or change the record of somebody else by changing the ID in the URL? Do lists in the front end
  only show published records, and only from pages the visitor may see?
- **Output.** 5.7 stores input encoded, 6.0 raw. So `.html5` templates, strings from a `label_callback`, JavaScript and CSV exports
  need a look for each version, see [encoding.md](encoding.md).
- **Insert tags.** Does text of visitors reach a place where Contao replaces insert tags, such as an element that prints a form entry?
- **Request token.** Does a GET request change something? A token does not help there.
- **Files.** Are uploads limited to certain types? Can a file name contain `../`? Are private files in a public folder?
- **Redirects and requests.** Does a value from the URL decide where a visitor is sent, or which server is called?
- **Data.** What ends up in logs, exception messages and API responses? Are personal data deleted when the record is?

## Compatibility

- Does the bundle install in every version it names? `matrix.sh` shows it, the constraint alone proves nothing.
- [breaking-changes.md](breaking-changes.md) for what is gone, and [version-traps.md](version-traps.md) for what exists in both
  versions and behaves differently. The second kind causes no error message.
- Is something used that is `@internal` in Contao or Symfony?
- Are all packages in `require` whose classes `src/` uses, and none that is not used?
- `conflict` for versions that are known to break.

## Architecture

- Can you say in one sentence what each class does? Classes that query, calculate and print at the same time are hard to test.
- Are the services the only place with logic, or is there some in the DCA files, templates, models and `config.php`?
- Does a change to a table reach many files? Then a repository is missing. See [architecture.md](architecture.md).
- Is there more structure than the task needs: interfaces with one implementation, layers that only pass on, settings nobody
  uses? That is a finding too.
- Are names of tables, fields, routes and services specific enough not to collide with other extensions?

A small bundle does not need all of this. Recommend only what would make the next change easier.

## Code quality and maintainability

- Are there tests for what would hurt if it were wrong, and do they check results, or only that something was called?
- How many errors are hidden in a PHPStan baseline or in `ignoreErrors`, and which kind? Is the level kept by casting everything?
- What happens with empty, unknown or unexpected values: an unknown ID, an empty list, a deleted file, an API that is down?
- Would a new developer find out from the README how to install, configure and use it? Is what it says still true?
- Can users adapt the output without copying whole templates, and are these ways documented?
- Is there a changelog, and do major versions stand for breaking changes?

## Performance

- Think of the largest website: 50,000 records instead of 5. What is loaded into memory, what is queried per row?
- Do the columns used in `WHERE` and `ORDER BY` have an index in the DCA?
- What runs on every page: hooks such as `generatePage`, listeners for `kernel.request`, queries in a layout?
- Can a page with the element be cached? Look for sessions, cookies and `Cache-Control`. Is the cache cleared when a record changes,
  with the tag `contao.db.<table>.<id>`?
- Imports, e-mails, images and requests to other servers belong into a cron job or a message, not into a page view.

## Accessibility

The front end, and back end pages the bundle brings itself. The core takes care of the DCA forms.

- Use it with the keyboard only: is everything reachable, in a sensible order, with a visible focus? Do dialogs and menus close
  with Escape, and does the focus go back?
- Do errors in forms say in words what is wrong, connected to the field with `aria-describedby`? Not only in red.
- Is content that changes without a new page announced, with `role="status"` or a focus?
- Do links and buttons have a text that makes sense on its own? "Read more" and icons need an addition.
- Is the level of headlines adjustable, are lists `<ul>` and tables `<table>` with `<th>`?
- Are colours, contrast and animations up to the website, or fixed by the bundle?

Reading the templates does not replace a try in the browser. Say in the report which of the two you did.

## Packaging

- Does the archive contain tests, tools or large files that belong into `export-ignore`? `git archive HEAD | tar -t` shows it.
- Are `composer.lock`, `vendor/`, build files or passwords in the repository, or in its history?
- Is the version set by tags, not by `version` in `composer.json`? Do the tags follow semantic versioning?
- Are built assets up to date with their sources, and is there a description of how to build them?
- Licences: does the bundle contain code, fonts or icons of others, and does their licence allow it?
