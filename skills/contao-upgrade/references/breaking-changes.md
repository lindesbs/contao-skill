# Breaking changes between Contao versions

Verified against the source of `contao/core-bundle` 4.13.58, 5.7.20 and 6.0.10 (2026-12-29).
Each section names the versions and the date it was checked with. An entry that was checked later or in another way says
so itself; do the same when you add one.

Not exhaustive. For other versions and for `news-bundle`, `calendar-bundle`, `faq-bundle` etc. use
the commands under "Rebuild the list".

## Platform

| | 5.7 | 6.0 |
|---|---|---|
| PHP | ^8.3 | ^8.4 |
| Symfony | ^7.4 | ^7.4 or ^8.0 |
| Doctrine DBAL | ^3.7 or ^4.3 | ^4.4 |
| Templates | Twig and `.html5` | Twig only |

### Doctrine DBAL 3 to 4

Checked in the source of DBAL 3 and 4.6.0 (2026-12-30). 5.7 allows both, 6.0 only DBAL 4, so an installation of 5.7
may already have it.

| Gone in DBAL 4 | Replacement, also in DBAL 3 |
|---|---|
| `Connection::query()`, `exec()`, `executeUpdate()` | `executeQuery()`, `executeStatement()` |
| `Connection::PARAM_INT_ARRAY`, `PARAM_STR_ARRAY` | `ArrayParameterType::INTEGER`, `ArrayParameterType::STRING` |
| `Connection::getSchemaManager()` | `createSchemaManager()` |
| `QueryBuilder::execute()` | `executeQuery()`, `executeStatement()` |
| `ExpressionBuilder::orX()`, `andX()` | `or()`, `and()` |
| `Type::getName()` | Compare the class, or look it up in the type registry |
| Column types `array` and `object` | `json`. **Existing values need a migration** |

## 4.13 to 5.7

Checked in 4.13.58 and 5.7.20 (2026-12-29).

| Gone | Replacement |
|---|---|
| Global class names (`use FrontendTemplate;`, `\Input`) | `Contao\FrontendTemplate`, `Contao\Input` |
| Constants `TL_MODE`, `TL_ROOT`, `TL_SCRIPT`, `REQUEST_TOKEN`, `BE_USER_LOGGED_IN`, `FE_USER_LOGGED_IN`, `VERSION`, `TL_ERROR` … | `contao.routing.scope_matcher`, `kernel.project_dir`, `contao.csrf.token_manager`, `contao.security.token_checker`, Monolog loggers |
| Global functions `deserialize()`, `specialchars()`, `standardize()`, `trimsplit()`, `array_insert()`, `log_message()` … | `Contao\StringUtil`, `Contao\ArrayUtil`, loggers |
| `'dataContainer' => 'Table'` | `Contao\DC_Table::class` |
| Classes `Encryption`, `RequestToken`, `Session`, `Request`, `Cache`, `ClassLoader`, `ModuleLoader`, `Picture`, `GdImage`, `FrontendCron`, `FileSelector`, `PageSelector`, `StyleSheets` | Symfony services or the picker |
| Hooks `addLogEntry`, `checkCredentials`, `compileDefinition`, `createDefinition`, `executeResize`, `generateFrontendUrl`, `getCountries`, `getImage`, `getLanguages`, `getPageIdFromUrl`, `getRootPageFromUrl`, `getSearchablePages`, `importUser`, `postAuthenticate`, `postLogin`, `postLogout`, `printArticleAsPdf`, `sqlGetFromFile`, `addFileMetaInformationToRequest` | Symfony events, service decoration |
| Hook `sendNewsletter` (newsletter bundle) | `SendNewsletterEvent` |
| Return type `?Response` in `getResponse()` of element and module controllers (fatal error) | `Response` |
| `ContainerAwareInterface` (Symfony 7) | Constructor injection |
| Constant and session value `CURRENT_ID` | `$dc->currentPid` |
| Classes `FormTextField`, `FormTextArea`, `FormSelectMenu`, `FormCheckBox`, `FormRadioButton`, `FormFileUpload`, `ModulePassword`, `ContentMedia` | `FormText`, `FormTextarea`, `FormSelect`, `FormCheckbox`, `FormRadio`, `FormUpload`, `ModuleLostPassword`, `ContentPlayer` |
| – | New: `#[AsInsertTag]`, `#[AsBlockInsertTag]`, `#[AsInsertTagFlag]` |

`#[AsHook]`, `#[AsCallback]`, `#[AsCronJob]`, `#[AsContentElement]`, `#[AsFrontendModule]`,
`#[AsPage]` and `#[AsPickerProvider]` already exist in 4.13.

The section "Version 4.* to 5.0" of the core's
[UPGRADE.md](https://github.com/contao/contao/blob/5.7/UPGRADE.md) has more. Check its entries against
the source: it says the hook `sqlCompileCommands` is gone, but 5.7 still calls it.

### Ignored without an error

Nothing fails here, the feature just stops working. Search the bundle for each of these:

| No longer has an effect | Replacement |
|---|---|
| `$GLOBALS['TL_CRON']` | `#[AsCronJob]` |
| `config/runonce.php` | A migration based on `AbstractMigration` |
| `config/database.sql` | `sql` keys in the DCA |
| `onrestore_callback` | `onrestore_version_callback` |
| `inputType` `textStore`, `pageSelector`, `fileSelector` (the field disappears from the form) | `password`, `picker` |
| `eval` option `encrypt` | `save_callback` and `load_callback` with a library of your own |
| `eval` option `orderField` | `isSortable`, for existing data a migration based on `AbstractOrderFieldMigration` |
| Column `guests` ("show to guests only") | `protected` and `groups`, for own tables a migration based on `AbstractGuestsMigration` |
| `FORM_FIELDS` in forms | A hidden field with an empty value before the checkbox |
| Templates `ce_text`, `ce_image`, `ce_list` … for the core's elements | `content_element/text` etc., see `templates/twig/content_element` in the core |
| Insert tag `{{post::*}}`, flag `\|uncached` | `{{form_session_data::*}}`, `{{fragment::*}}` |
| `$GLOBALS['TL_KEYWORDS']` | – |

### Removed methods

A fatal error, but only when the line runs. PHPStan finds them if it checks the directory:

| Gone | Replacement |
|---|---|
| `Controller::addImageToTemplate()`, `getImage()`, `generateImage()`, `Image::get()`, `create()`, `resize()` | Service `contao.image.studio`; `applyLegacyTemplateData()` of the figure fills an old template |
| `Controller::replaceInsertTags()` | `contao.insert_tag.parser` |
| `Controller::generateFrontendUrl()` | `contao.routing.content_url_generator` |
| `Controller::getPageDetails()` | `PageModel::findWithDetails()` |
| `Controller::parseSimpleTokens()`, `StringUtil::parseSimpleTokens()` | `contao.string.simple_token_parser` |
| `System::log()` | `monolog.logger.contao.general`, `monolog.logger.contao.error` |
| `System::getCountries()`, `getLanguages()` | `contao.intl.countries`, `contao.intl.locales` |
| `System::addErrorMessage()` etc. | `Message::addError()` etc. |
| `Frontend::getLoginStatus()` | `contao.security.token_checker` |
| `BackendUser::isAllowed()` | `security.helper` with `ContaoCorePermissions` |
| `Database::executeUncached()`, `executeCached()` | `query()`, `prepare()->execute()` |
| `Input::getInstance()`, `Environment::getInstance()` | The static methods |

### Same name, different behaviour

- Callbacks registered as a service with priority 0, the default, run **after** those in the DCA instead
  of before. Set a priority above 0 to keep the old order.
- `[nbsp]`, `[-]` and other basic entities are only converted in fields with `'basicEntities' => true` in
  `eval`, and when the record is saved.
- Content elements with an empty `ptable` no longer belong to an article. Always set the column.
- Unknown insert tags stay visible in the output instead of being removed.
- `$_SESSION` is no longer connected to the Symfony session.
- The CSS classes `first`, `last`, `even`, `odd`, `row_*` and `col_*` are gone from the output.

## 5.7 to 6.0

Checked in 5.7.20 and 6.0.10 (2026-12-29).

| Gone | Replacement |
|---|---|
| `.html5` templates, `TemplateLoader`, `TemplateTrait`, `FrontendTemplateTrait` | Twig |
| Annotations `@Hook`, `@Callback`, `@CronJob`, `@ContentElement`, `@FrontendModule`, `@Page`, `@PickerProvider` (namespace `ServiceAnnotation`; only deprecated in 5.7) | The `As…` attributes of the same name |
| `getResponse(Template $template, …)` in element and module controllers, the signature from 4.13. Still loads in 5.7, **fatal error in 6.0**, because `FragmentTemplate` no longer extends `Template`. Not mentioned in `UPGRADE.md` | `Contao\CoreBundle\Twig\FragmentTemplate $template`, also in your own methods that receive the template |
| Hook `isAllowedToEditComment` (comments bundle) | Voter based on `AbstractCommentsVoter` |
| `child_record_callback` | `label_callback` |
| `HighPriorityMessageInterface`, `NormalPriorityMessageInterface`, `LowPriorityMessageInterface` | `#[AsMessage('contao_prio_…')]` |
| `EntityCacheTags` | `CacheTagManager` |
| `FilterPageTypeEvent` | DCA permissions |
| Widget `trbl` (`TrblField`) | `text` with `'multiple' => true, 'size' => 4`, or the row wizard. **Existing values need a migration:** `trbl` stores the keys `top`, `right`, `bottom`, `left` and `unit`, `text` reads 0 to 3 and shows empty fields for the old data. The unit needs a field of its own |
| DCA options `decodeEntities` and `useRawRequestData` | None, 6.0 ignores them. **Keep them while the bundle supports 5.7**, see "Data" below |
| `generate()` on front end form widgets (throws a `LogicException`) | `parse()`. A widget class of your own still needs `generate()` in 5.7, where it is abstract |
| Twig namespace `@Contao_Global` (6.0: `@Contao_User`) | The managed namespace `@Contao` |
| `@ContaoCore/Image/Studio/figure.html.twig`, `@ContaoCore/Error/layout.html.twig`, `@ContaoCore/blank.html.twig` | `@Contao/component/_figure.html.twig`, `@Contao/error/_layout.html.twig` (both also in 5.7), – |
| Twig function `contao_figure()` without a template argument (it still looks for the first template above) | `figure()` |
| Twig escaper strategies `contao_html` and `contao_html_attr` | Normal escaping of raw data |
| `BackendUser::navigation()` | `MenuEvent` |
| Selectable back end themes | `contao.backend.custom_css`, `contao.backend.custom_js` |
| JavaScript `Theme.*`, `Backend.enableToggleSelect`, `Backend.initScrollOffset`, `Backend.getScrollOffset`, `AjaxRequest.toggleFieldset` | Stimulus controllers `contao--deeplink`, `contao--toggle-receiver`, `contao--toggle-sender`, `contao--check-all`, `contao--scroll-offset`, `contao--toggle-fieldset` (all also in 5.7) |
| TinyMCE | HugeRTE. `'rte' => 'tinyMCE'` stays valid; only custom `be_tinyMCE` templates need the new variables and object names |
| BBCode in comments | Plain text, existing comments are migrated |
| New password through the "personal data" module | "Change password" module |
| Service and routing configuration in XML (only with Symfony 8) | YAML or PHP |
| HTML-encoded input in the database | Escape on output, see [encoding.md](encoding.md) |

Deprecated in 6.0 but still there: the hooks `replaceInsertTags` and `getUserNavigation`,
`FrontendTemplate`, the old `Content*` element classes, the Twig filter `insert_tag_raw` (new name
`insert_tag_html`, not in 5.7).

Same name, different behaviour (what to do about it is in [version-traps.md](version-traps.md)): `label_callback`
strings are encoded, models cast values and return defaults instead of `null`, `header()` no longer
reaches the response. Also:

- `StringUtil::specialchars()` and Twig encode existing entities again.
- `tl_member.language` offers languages without a region (`de`, not `de_AT`). Set your own
  `options_callback` if the bundle needs the region.

### Data

`contao:migrate` decodes existing data in two steps. In 5.7 it notes which text columns to decode and
how, based on the DCA. In 6.0 it decodes the noted columns. For a bundle this means:

- `decodeEntities`, `useRawRequestData`, `allowHtml`, `preserveTags` and `rte` decide how a column is
  treated. Removing one of them for 6.0 also changes how 5.7 stores and later decodes the data.
- Columns without an `inputType`, with a selection widget (`select`, `checkbox`, `fileTree`, …) or missing
  from the DCA are left alone. If the bundle stored encoded text there, it needs its own migration.
- The fields `playerSize`, `playerOptions`, `playerStart`, `playerStop`, `playerTitle`, `playerCaption`,
  `playerAspect`, `playerPreload` and `playerColor` of `tl_content` are no longer columns, they move into the
  JSON column `jsonData`. SQL on them fails, the model still has them. Since 5.7 the same column holds
  the editable DCA fields that have no `sql` key, unless they have a `save_callback` or `input_field_callback`.
- File hashes change from MD5 to xxHash. Do not store `tl_files.hash` or compare it with `md5_file()`.
  Before the update to 6.0 run `contao:migrate` and `contao:filesync` in 5.7.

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
