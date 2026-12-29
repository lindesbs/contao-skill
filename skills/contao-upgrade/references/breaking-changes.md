# Breaking changes between Contao versions

Verified against the source of `contao/core-bundle` 4.13.58, 5.7.20 and 6.0.10 (2026-12-29).
Not exhaustive. For other versions and for `news-bundle`, `calendar-bundle`, `faq-bundle` etc. use
the commands under "Rebuild the list".

## Platform

| | 5.7 | 6.0 |
|---|---|---|
| PHP | ^8.3 | ^8.4 |
| Symfony | ^7.4 | ^7.4 or ^8.0 |
| Doctrine DBAL | ^3.7 or ^4.3 | ^4.4 |
| Templates | Twig and `.html5` | Twig only |

## 4.13 to 5.7

| Gone | Replacement |
|---|---|
| Global class names (`use FrontendTemplate;`, `\Input`) | `Contao\FrontendTemplate`, `Contao\Input` |
| Constants `TL_MODE`, `TL_ROOT`, `TL_SCRIPT`, `REQUEST_TOKEN`, `BE_USER_LOGGED_IN`, `FE_USER_LOGGED_IN`, `VERSION`, `TL_ERROR` … | `contao.routing.scope_matcher`, `kernel.project_dir`, `contao.csrf.token_manager`, `contao.security.token_checker`, Monolog loggers |
| Global functions `deserialize()`, `specialchars()`, `standardize()`, `trimsplit()`, `array_insert()`, `log_message()` … | `Contao\StringUtil`, `Contao\ArrayUtil`, loggers |
| `'dataContainer' => 'Table'` | `Contao\DC_Table::class` |
| Classes `Encryption`, `RequestToken`, `Session`, `Request`, `Cache`, `ClassLoader`, `ModuleLoader`, `Picture`, `GdImage`, `FrontendCron`, `FileSelector`, `PageSelector`, `StyleSheets` | Symfony services or the picker |
| Hooks `addLogEntry`, `checkCredentials`, `compileDefinition`, `createDefinition`, `executeResize`, `generateFrontendUrl`, `getCountries`, `getImage`, `getLanguages`, `getPageIdFromUrl`, `getRootPageFromUrl`, `getSearchablePages`, `importUser`, `postAuthenticate`, `postLogin`, `postLogout`, `printArticleAsPdf`, `sqlGetFromFile`, `addFileMetaInformationToRequest` | Symfony events, service decoration |
| `ContainerAwareInterface` (Symfony 7) | Constructor injection |
| – | New: `#[AsInsertTag]`, `#[AsBlockInsertTag]`, `#[AsInsertTagFlag]` |

`#[AsHook]`, `#[AsCallback]`, `#[AsCronJob]`, `#[AsContentElement]`, `#[AsFrontendModule]`,
`#[AsPage]` and `#[AsPickerProvider]` already exist in 4.13.

## 5.7 to 6.0

| Gone | Replacement |
|---|---|
| `.html5` templates, `TemplateLoader`, `TemplateTrait`, `FrontendTemplateTrait` | Twig |
| Annotations `@Hook`, `@Callback`, `@CronJob`, `@ContentElement`, `@FrontendModule`, `@Page`, `@PickerProvider` (namespace `ServiceAnnotation`; only deprecated in 5.7) | The `As…` attributes of the same name |
| `child_record_callback` | `label_callback` |
| `HighPriorityMessageInterface`, `NormalPriorityMessageInterface`, `LowPriorityMessageInterface` | `#[AsMessage('contao_prio_…')]` |
| `EntityCacheTags` | `CacheTagManager` |
| `FilterPageTypeEvent` | DCA permissions |
| Widget `TrblField` | – |
| Service and routing configuration in XML (only with Symfony 8) | YAML or PHP |
| HTML-encoded input in the database | Escape on output, see step 8 in SKILL.md |

Deprecated in 6.0 but still there: the `replaceInsertTags` hook, `FrontendTemplate`, the old
`Content*` element classes.

## Rebuild the list

In the `vendor` directory of an installation of the **old** version, list what the core says will go
in the next major version:

```bash
grep -rhE "trigger_deprecation\(.*Contao 6" vendor/contao/*/src vendor/contao/*/contao --include='*.php' | sort -u
```

These are candidates. Only what is missing from the core of the **new** version is really gone:

```bash
grep -rn "child_record_callback" vendor/contao/core-bundle/src vendor/contao/core-bundle/contao --include='*.php'
```

Hooks a version still triggers (compare the output of two versions with `comm`):

```bash
grep -rhoE "TL_HOOKS'\]\['[A-Za-z]+'" vendor/contao/*/src vendor/contao/*/contao --include='*.php' | sort -u
```
