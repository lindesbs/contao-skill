# Translations

Texts for the back end and front end come from language files, at least in English. English is the fallback.

| What | File | Domain in Twig and PHP |
|---|---|---|
| Fields of a table | `contao/languages/en/tl_acme_branch.php` | `contao_tl_acme_branch` |
| Back end and front end modules | `contao/languages/en/modules.php` | `contao_modules` |
| Everything else, content elements | `contao/languages/en/default.php` | `contao_default` |

## Minimal

`contao/languages/en/default.php`:

```php
$GLOBALS['TL_LANG']['MSC']['acme_branch_empty'] = 'There are no branches in %s.';
$GLOBALS['TL_LANG']['MSC']['acme_branch_phone'] = 'Phone';
$GLOBALS['TL_LANG']['MSC']['acme_branch_unpublished'] = '%s branches are not published yet.';
```

`contao/languages/de/default.php`:

```php
$GLOBALS['TL_LANG']['MSC']['acme_branch_empty'] = 'In %s gibt es keine Filialen.';
$GLOBALS['TL_LANG']['MSC']['acme_branch_phone'] = 'Telefon';
$GLOBALS['TL_LANG']['MSC']['acme_branch_unpublished'] = '%s Filialen sind noch nicht veröffentlicht.';
```

In Twig, and in PHP with `Symfony\Contracts\Translation\TranslatorInterface`:

```twig
{{ 'MSC.acme_branch_empty'|trans([city], 'contao_default') }}
```

```php
$this->translator->trans('MSC.acme_branch_unpublished', [$count], 'contao_default');
```

## Complete

A field has two texts, label and help. Legends end with `_legend`.

`contao/languages/en/tl_acme_branch.php`:

```php
<?php

$GLOBALS['TL_LANG']['tl_acme_branch']['title_legend'] = 'Name';
$GLOBALS['TL_LANG']['tl_acme_branch']['contact_legend'] = 'Contact';
$GLOBALS['TL_LANG']['tl_acme_branch']['publish_legend'] = 'Publish settings';
$GLOBALS['TL_LANG']['tl_acme_branch']['name'] = array('Name', 'Please enter the name of the branch.');
$GLOBALS['TL_LANG']['tl_acme_branch']['alias'] = array('Alias', 'A unique name for the URL. If you leave it empty, it is generated from the name.');
$GLOBALS['TL_LANG']['tl_acme_branch']['city'] = array('City', 'Please enter the city.');
$GLOBALS['TL_LANG']['tl_acme_branch']['phone'] = array('Phone', 'With country code, for example +49 30 1234.');
$GLOBALS['TL_LANG']['tl_acme_branch']['published'] = array('Publish branch', 'Make the branch visible on the website.');
```

`contao/languages/de/tl_acme_branch.php`:

```php
<?php

$GLOBALS['TL_LANG']['tl_acme_branch']['title_legend'] = 'Name';
$GLOBALS['TL_LANG']['tl_acme_branch']['contact_legend'] = 'Kontakt';
$GLOBALS['TL_LANG']['tl_acme_branch']['publish_legend'] = 'Veröffentlichung';
$GLOBALS['TL_LANG']['tl_acme_branch']['name'] = array('Name', 'Bitte geben Sie den Namen der Filiale ein.');
$GLOBALS['TL_LANG']['tl_acme_branch']['alias'] = array('Alias', 'Ein eindeutiger Name für die URL. Bleibt das Feld leer, wird er aus dem Namen erzeugt.');
$GLOBALS['TL_LANG']['tl_acme_branch']['city'] = array('Ort', 'Bitte geben Sie den Ort ein.');
$GLOBALS['TL_LANG']['tl_acme_branch']['phone'] = array('Telefon', 'Mit Ländervorwahl, zum Beispiel +49 30 1234.');
$GLOBALS['TL_LANG']['tl_acme_branch']['published'] = array('Filiale veröffentlichen', 'Die Filiale auf der Website anzeigen.');
```

`contao/languages/en/tl_member.php`:

```php
<?php

$GLOBALS['TL_LANG']['tl_member']['acme_branch_legend'] = 'Branch';
$GLOBALS['TL_LANG']['tl_member']['acme_branch'] = array('Branch', 'The branch this member belongs to.');
```

`contao/languages/de/tl_member.php`:

```php
<?php

$GLOBALS['TL_LANG']['tl_member']['acme_branch_legend'] = 'Filiale';
$GLOBALS['TL_LANG']['tl_member']['acme_branch'] = array('Filiale', 'Die Filiale, zu der dieses Mitglied gehört.');
```

If the bundle already has `.xlf` files, stay with them. Both formats work.

## Mistakes

- Named parameters such as `%count%`. In the `contao_…` domains Contao uses `sprintf`, so it is `%s` and a list. A
  literal percent sign is `%%`.
- A sentence put together from parts. Word order differs between languages; translate the whole sentence.
- Reading `$GLOBALS['TL_LANG']` in PHP. The file may not be loaded yet, the translator takes care of that.
- Keys without prefix in `MSC`, `ERR` and other shared groups.

## Security

Texts from language files are not escaped by `trans` in PHP. Escape parameters that come from users before they end up
in HTML. Twig does it itself, as long as nobody adds `|raw`.

## Tests

In code, a stub of `TranslatorInterface` that returns the key is enough. In Contao, open the form in English and one other
language: raw keys such as `acme_branch_legend` show what is missing.

## Versions

No differences between 5.7 and 6.0.

## Sources

- <https://docs.contao.org/5.x/dev/framework/translations/>
- In the core: `src/Translation/Translator.php`
