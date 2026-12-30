# Data migrations and the way back

For bundles with tables, fields or stored types of their own. Commands and options checked in the source of 5.7.20
and 6.0.10 (2026-12-30).

Contao migrations only go forward, there is no `down`. The way back is always the same: the old code **and** the backup of
the database. The old code alone does not help once columns were dropped or values converted. That applies above all to the
step to 6.0, which decodes the stored text for good.

## Does the bundle need a migration?

| Change | What happens without one |
|---|---|
| Column renamed | Contao offers to drop the old column and creates an empty new one. The values are lost |
| Other format in the column (serialized to JSON, `trbl` to `text`) | The form shows empty fields, and saving overwrites the old value |
| Type of an element or module renamed | Existing records show nothing |
| `sql` key removed from a field | The value is read from `jsonData` from then on, the old column is offered for dropping |
| Column made shorter or `NOT NULL` | MariaDB cuts values off or stops with an error, depending on its SQL mode |

`surface.php` shows a renamed column, a renamed type and a removed `sql` key as lines that are gone. It cannot see that the
format inside a column has changed.

## Write it

- `shouldRun()` checks that the table and both columns exist and that there is something left to do. Contao calls it on an
  empty database too, and stops after 19 rounds if it never returns `false`.
- For a renamed column: add the new one, copy the values, leave the old one alone. The user drops it with the schema
  update once everything works.
- Convert only values in the old format, so that an aborted run can be repeated.
- Leave a value alone that you cannot read, and count it in the message of the result. Do not replace it with an empty one.

## Try it

On a copy, never on the user's website. `test-app.sh` gives you an empty installation: install the **old** version of the
bundle there, create records with it, or import a dump if the user hands you one. Then switch to the new version.

1. Note the numbers: records per table, and for each column you touch how many values are not empty.
2. Back up: `php vendor/bin/contao-console contao:backup:create`. Note the name it prints and copy the file out of
   `var/backups`, because Contao keeps five backups at most and `contao:migrate` creates more.
3. Look: `php vendor/bin/contao-console contao:migrate --dry-run`. Every `DROP` in the list needs an explanation.
4. Run: `php vendor/bin/contao-console contao:migrate --no-interaction`. It skips `DROP` unless you add
   `--with-deletes`.
5. Run it again. Nothing may be pending.
6. Compare the numbers from step 1, and look at individual values with umlauts, `&`, `<` and quotes.
7. Go back: old version of the bundle, then `php vendor/bin/contao-console contao:backup:restore <name>`. The old
   version has to work again with its data. Without a name the command takes the latest backup, which may be the wrong one.

## What the backup does not contain

- Files in `files/`, templates and the configuration.
- Tables that Contao leaves out by default, such as the log and the search index (`contao.backup.ignore_tables`).
- Restoring does not remove tables that were added after the backup.

## In the report

Whether stored data changes, which versions were tried with how many records, whether the way back was tried, and the
commands for it. If it was not tried, say so.
