# No-gos

Do not write any of this, and check the finished diff against it. For existing code: fix what breaks
a target version and every security hole in the code you touch. Report the rest instead of
refactoring it unasked.

Sources: `AGENTS.md`, `UPGRADE.md` and `DEPRECATED.md` of `contao/contao`, docs.contao.org and the core
source of 5.7 and 6.0 (2026-12-29). They hold for every version; what only concerns the step from 5.7 to 6.0 is in
[version-traps.md](version-traps.md). **Tested** means executed in installations of 5.7.20 and 6.0.10.

## Security

| No-go | Why | Instead |
|---|---|---|
| Variables inside an SQL string | SQL injection | DBAL parameters, in legacy code `Database::prepare('… WHERE id=?')->execute($id)` |
| <code>&#124;raw</code> on anything an editor or visitor can enter | XSS, at the latest in 6.0, where the database holds raw input | <code>&#124;sanitize_html('contao')</code> |
| <code>&#124;insert_tag_raw&#124;raw</code> | **Tested:** 5.7 outputs a `<script>` from the data, 6.0 shows the markup as text | <code>&#124;sanitize_html('contao')&#124;insert_tag_raw</code> works in both; `insert_tag_html` only exists from 6.0 on |
| Replacing insert tags in visitor input | The visitor can run any insert tag. **Tested:** the Symfony request passes `{{…}}` through | Replace only in editor content, otherwise `Input::encodeInsertTags()` |
| `unserialize()` on database values | Object injection | `StringUtil::deserialize()`; it refuses serialized objects |
| `_token_check: false`, or a POST route with neither `_scope` nor `_token_check: true` | Contao then does not check the request token | Leave the check on. Exception: the route authenticates itself, e.g. a signed webhook |
| Hiding a button or module as the only access control | The URL still works | `isGranted()` with `ContaoCorePermissions`; for own tables a voter based on `AbstractDataContainerVoter` |

## Architecture

In classes you write or migrate. How to do it right is in [architecture.md](architecture.md).

| No-go | Instead |
|---|---|
| SQL, `Connection`, `Database` or `Model::find…()` outside a repository | Repository, see [architecture.md](architecture.md). Exception: migrations |
| Models, `Result` objects or row arrays passed between your own classes | DTO |
| Static helper classes, logic in DCA files, `config.php` or models | Service |
| The same class defined explicitly and loaded with `resource:` | One of the two. Otherwise it is registered twice and its hooks run twice |
| `System::getContainer()->get()` in a service | Constructor injection |
| `$this->import()` | Constructor injection, in legacy classes `System::importStatic()` |
| New classes based on `Module`, `ContentElement` or `Hybrid` | Fragment controller with a Twig template |

## Compatibility

- **No changes in `vendor/`**, and no copies of core classes. Decorate the service instead. Classes marked
  `@internal` and constructors of core services are not covered by Contao's compatibility promise.
- **No full copies of core templates.** They may change in any release. Extend `@Contao/…` and override
  only the blocks you need.
- **No `contao/manager-bundle` in `require`.** A bundle needs `contao/core-bundle`. `contao/manager-plugin`
  goes into `require-dev`, plus `"conflict": {"contao/manager-plugin": "<2.0 || >=3.0"}`.
- **No migration that assumes a complete database.** `shouldRun()` also runs on an empty one: check that the
  table and column exist, and return `false` once the work is done.
- **No palettes edited with `str_replace()` or overwritten.** Other extensions change them too. Use
  `PaletteManipulator`.
- **No long-running cron jobs in web requests.** Check the `$scope` parameter and throw
  `CronExecutionSkippedException` outside `Cron::SCOPE_CLI`.
- **No generic names** for tables, fields, insert tags, templates, service IDs, parameters and routes. All
  extensions share them. Use a prefix.

## Coding style

Still runs in 5.7 and 6.0, so it does not have to be replaced for the upgrade. Do not use it in classes you
write or migrate; much of it is announced to go in Contao 7.

| No-go | Instead |
|---|---|
| `global $objPage`, `$GLOBALS['objPage']` | `contao.routing.page_finder` |
| `$GLOBALS['TL_LANGUAGE']` | Locale of the request |
| `$_GET`, `$_POST`, `$_COOKIE`, `$_SESSION` | Symfony request and session. Before storing a request value, see "Storing a value from the Symfony request" in [version-traps.md](version-traps.md) |
| `$dc->activeRecord` | `$dc->getCurrentRecord()` |
| `$page->getFrontendUrl()` | `contao.routing.content_url_generator`, in Twig `content_url()` |
| `$user->hasAccess()`, `$user->isMemberOf()` | `isGranted()` with `ContaoCorePermissions` |
| `System::setCookie()`, `Controller::sendFileToBrowser()` | Cookie on the response, `BinaryFileResponse` |
| `insert_tag()` in Twig | The matching Twig function or variable |
| Relative URLs that need the `<base>` tag | Absolute paths |
| Hard-coded `/contao`, `files/`, `web/` | `contao.backend.route_prefix`, `contao.upload_path`, `contao.web_dir` |
| Inline scripts and `onclick` | Files, or `csp_nonce('script-src')`; otherwise a content security policy blocks them |

## The way you work

- **No unsolicited refactoring.** No style conversion, renaming or moving of files along the way. It
  hides the changes that matter. Services, repositories and DTOs are mandatory in the classes you write or
  migrate, see [architecture.md](architecture.md); that is no licence to rebuild the rest.
- **No silencing.** No `@`, no PHPStan baseline for new errors, no blanket `ignoreErrors`, no `catch (\Throwable)` just to
  turn a check green. Fix the cause or report it.

## Find them

Run this in the bundle. It lists candidates, not proven errors:

```bash
grep -rnE --include='*.php' --include='*.twig' --include='*.html5' --include='*.yaml' --include='*.yml' --exclude-dir=vendor \
  -e '\| *raw\b|autoescape false|(insert_tag|contao_figure) *\(|_token_check|onclick=' \
  -e '\b(unserialize|header) *\(|\b(exit|die)\b *[(;]|\$_(GET|POST|COOKIE|SESSION|REQUEST)\b' \
  -e '(SELECT|UPDATE|DELETE|INSERT|WHERE)\b.*["'"'"'] *\. *\$|"[^"]*(SELECT|UPDATE|DELETE|INSERT|WHERE)\b[^"]*\$[a-z]' \
  -e 'objPage\b|TL_LANGUAGE|activeRecord|getFrontendUrl|hasAccess\(|isMemberOf\(|setCookie\(|sendFileToBrowser' \
  -e 'str_replace\(.*palettes|extends (Module|ContentElement|Hybrid)\b' .
```

Database access and container calls outside repositories, see [architecture.md](architecture.md):

```bash
grep -rnE --include='*.php' --exclude-dir=vendor --exclude-dir=tests --exclude-dir=Repository --exclude-dir=Migration \
  -e 'Database::getInstance|->Database\b|\bDBAL.Connection\b|(createQueryBuilder|execute(Query|Statement)) *\(' \
  -e '\w*Model::(find|count|class)|new \w+Model\b|->save\(\)' \
  -e 'getContainer\(\)->get\(' .
```
