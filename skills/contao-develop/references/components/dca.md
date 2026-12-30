# DCA: tables and fields

The DCA describes a table, its form in the back end and its columns. Contao creates the columns from the `sql` keys.

| What | Where |
|---|---|
| Own table | `contao/dca/tl_acme_branch.php`, name `tl_` + prefix |
| Field in a table of the core | `contao/dca/tl_member.php`, field name with prefix |
| Labels | `contao/languages/<language>/<table>.php`, see [translations.md](translations.md) |
| Logic | Never here, but in [callbacks](callbacks.md) |

Files in `contao/` have no namespace and no `strict_types`, use tabs, and are not touched by ECS and Rector.

## Minimal

A field in a table of the core. `PaletteManipulator` leaves the changes of other extensions alone.

`contao/dca/tl_member.php`:

```php
<?php

use Contao\CoreBundle\DataContainer\PaletteManipulator;

$GLOBALS['TL_DCA']['tl_member']['fields']['acme_branch'] = array
(
	'inputType'               => 'select',
	'foreignKey'              => 'tl_acme_branch.name',
	'eval'                    => array('includeBlankOption'=>true, 'chosen'=>true, 'tl_class'=>'w50'),
	'sql'                     => array('type'=>'integer', 'unsigned'=>true, 'default'=>0),
	'relation'                => array('type'=>'hasOne', 'load'=>'lazy')
);

PaletteManipulator::create()
	->addLegend('acme_branch_legend', 'contact_legend', PaletteManipulator::POSITION_AFTER)
	->addField('acme_branch', 'acme_branch_legend', PaletteManipulator::POSITION_APPEND)
	->applyToPalette('default', 'tl_member')
;
```

## Complete

`contao/dca/tl_acme_branch.php`:

```php
<?php

use Contao\DataContainer;
use Contao\DC_Table;

$GLOBALS['TL_DCA']['tl_acme_branch'] = array
(
	// Config
	'config' => array
	(
		'dataContainer'               => DC_Table::class,
		'enableVersioning'            => true,
		'markAsCopy'                  => 'name',
		'sql' => array
		(
			'keys' => array
			(
				'id' => 'primary',
				'tstamp' => 'index',
				'alias' => 'index',
				'published,city' => 'index'
			)
		)
	),

	// List
	'list' => array
	(
		'sorting' => array
		(
			'mode'                    => DataContainer::MODE_SORTABLE,
			'fields'                  => array('city', 'name'),
			'flag'                    => DataContainer::SORT_ASC,
			'panelLayout'             => 'filter;sort,search,limit',
			'defaultSearchField'      => 'name'
		),
		'label' => array
		(
			'fields'                  => array('name', 'city'),
			'showColumns'             => true
		)
	),

	// Palettes
	'palettes' => array
	(
		'default'                     => '{title_legend},name,alias;{contact_legend},city,phone;{publish_legend},published'
	),

	// Fields
	'fields' => array
	(
		'id' => array
		(
			'sql'                     => array('type'=>'integer', 'unsigned'=>true, 'autoincrement'=>true)
		),
		'tstamp' => array
		(
			'sql'                     => array('type'=>'integer', 'unsigned'=>true, 'default'=>0)
		),
		'name' => array
		(
			'inputType'               => 'text',
			'search'                  => true,
			'sorting'                 => true,
			'eval'                    => array('mandatory'=>true, 'maxlength'=>255, 'tl_class'=>'w50'),
			'sql'                     => array('type'=>'string', 'length'=>255, 'default'=>'')
		),
		'alias' => array
		(
			'inputType'               => 'text',
			'search'                  => true,
			'eval'                    => array('rgxp'=>'alias', 'doNotCopy'=>true, 'maxlength'=>255, 'tl_class'=>'w50'),
			'sql'                     => array('type'=>'string', 'length'=>255, 'default'=>'', 'platformOptions'=>array('collation'=>'utf8mb4_bin'))
		),
		'city' => array
		(
			'inputType'               => 'text',
			'filter'                  => true,
			'sorting'                 => true,
			'eval'                    => array('mandatory'=>true, 'maxlength'=>255, 'tl_class'=>'w50'),
			'sql'                     => array('type'=>'string', 'length'=>255, 'default'=>'')
		),
		'phone' => array
		(
			'inputType'               => 'text',
			'eval'                    => array('rgxp'=>'phone', 'maxlength'=>64, 'tl_class'=>'w50'),
			'sql'                     => array('type'=>'string', 'length'=>64, 'default'=>'')
		),
		'published' => array
		(
			'toggle'                  => true,
			'filter'                  => true,
			'inputType'               => 'checkbox',
			'sql'                     => array('type'=>'boolean', 'default'=>false)
		)
	)
);
```

Contao adds edit, copy, delete, show and toggle itself if `operations` is missing.

## Mistakes

- **Changing or removing `sql`** of a published field: the user's data is lost or no longer found. See
  [migrations.md](migrations.md) first.
- Leaving out `sql` on an editable field. The value then ends up in the JSON column `jsonData`, and you cannot use it in
  a `WHERE`.
- Overwriting palettes or `str_replace()` on them.
- Calling a service or the database in the DCA file. It is loaded on many occasions, also without a database.
- A field without prefix in a table of the core. Two extensions with a field `branch` break each other.

## Security

- `rgxp` and `maxlength` check on the server. HTML is only allowed with `rte` or `allowHtml`.
- New fields are excluded for editors until a group allows them. For access to single records see [security.md](security.md).

## Tests

A DCA has no logic to test on its own. In a real Contao: `contao:migrate` creates the columns, runs again without
changes, and the form saves and shows umlauts, `&` and `<` unchanged. `smoke.php` checks that all columns exist.

## Versions

- `sql` as an array works in both versions. As a string it does too, but the core has moved to arrays.
- In 5.7 text fields are stored encoded, in 6.0 raw. Fields with `rgxp=url` need `decodeEntities` to be raw in 5.7.

## Sources

- <https://docs.contao.org/5.x/dev/framework/dca/>, <https://docs.contao.org/5.x/dev/reference/dca/>,
  <https://docs.contao.org/5.x/dev/reference/dca/fields/>
- In the core: `contao/dca/tl_image_size.php` is a good example
