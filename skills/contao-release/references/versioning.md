# Version numbers

[Semantic Versioning](https://semver.org) for Contao bundles. Decisive is what happens to a website that updates without reading
anything, not how much was changed.

| | from 1.0.0 on | 0.x |
|---|---|---|
| Something that worked no longer works | 2.0.0 | 0.5.0 |
| Something new, everything old still works | 1.3.0 | 0.4.2 |
| Only corrections | 1.2.4 | 0.4.2 |

`^1.2` in a `composer.json` allows everything below 2.0. `^0.4` only allows 0.4.x, that is why the second number counts there.
1.0.0 is right as soon as somebody else relies on the bundle.

## What counts as public

Everything somebody can use without changing the bundle, and that ends up in a database, a template or the code of others:

| Change | Version |
|---|---|
| Table, column, element, module, insert tag, command, route, service ID, setting, template, block or template variable renamed or gone | major |
| Public or protected method, class or constant gone, or with other parameters or another return type | major |
| Parameter added at the end, optional | minor, major if others extend the class or implement the interface |
| Constructor of a service changed | minor. If the class is meant to be extended: major |
| Class or method with `@internal` changed | patch |
| Higher lowest version of PHP or Contao, or a version no longer supported | major |
| Support for one more version of Contao or PHP | minor |
| Lowest version of another package raised | minor, if Contao allows it in all supported versions |
| Default of a setting changed, so that the output looks different | major |
| HTML or CSS class changed that websites style | major. In a correction for accessibility or security: minor, with a note |
| Stored data converted by a migration, without a loss | minor. If the old version cannot read them any more: major, with a note about the way back |
| Something marked as deprecated | minor |
| Something deprecated removed | major |
| Wrong result corrected | patch, even if somebody got used to it. If many rely on it: minor with a note |
| Security hole closed | patch, even if it breaks something. Say so in the notes |

If two rows apply, the higher one counts. If you are unsure whether somebody uses it, it is public.

`release.php` and `surface.php` find what has a name. They do not find changed defaults, other HTML, other results and other
conditions: read the diff for these.

## Several versions at a time

- Fixes go into the oldest maintained version first and are then merged upwards.
- A branch per version line, named `1.x`, once 2.0 exists. Not before.
- Pre-releases are called `2.0.0-beta1` and `2.0.0-RC1`. Composer only installs them if the website allows it, so they are safe to publish.

## Upgrade notes

For every break one section in `UPGRADE.md`: what is different, who is affected, what to do.

```markdown
## 2.0.0

### The template variable `link` is now called `url`

Only if you have your own version of `content_element/acme_branch`:

    {# before #} <a href="{{ link }}">
    {# after #}  <a href="{{ url }}">

### Contao 4.13 is no longer supported

Stay with version 1.x. Security holes are fixed there until June 2027.
```

## Table of versions

In the README, as soon as there is more than one version line. `release.php` prints it from the tags; add what is maintained:

```markdown
| Version | Contao | PHP | Maintained |
|---|---|---|---|
| 2.x | 5.7, 6.0 | 8.3 or newer | yes |
| 1.x | 4.13, 5.3 | 7.4 or newer | security only, until June 2027 |
```
