# Testing

## Inside a real Contao

`scripts/probe.php` boots the installation and runs your file with `$container` in it. It needs no web server:

```php
<?php

// checks.php
$parser = $container->get('contao.insert_tag.parser');

foreach (['{{my_tag::1}}', '{{my_tag::}}', '{{my_tag}}', '{{my_tag::999999}}'] as $tag) {
    echo $tag, ' => ', $parser->replaceInline($tag), "\n";
}
```

Cover at least:

- old against new template output with the same data
- umlauts, `&`, `<`, brackets and quotes in the data, in 5.7 also encoded (`&#40;`)
- no parameter, empty parameter, unknown record
- template overrides in `templates/`: `.html.twig` in both versions, `.html5` in 5.7
- the actual result: decode the QR code, parse the CSV; "an image came back" is not enough

Insert test data with `--default-character-set=utf8mb4`. Otherwise broken umlauts look like a bug
in the bundle.

## Deprecations

Something deprecated still works, so it does not have to go for the upgrade. Fix what is announced to go in a version
the bundle claims to support, report the rest.

- **While running:** `scripts/probe.php` lists what the bundle causes, with file and line. It only sees code that your
  file runs. The log shows nothing: in the `prod` environment the Managed Edition throws deprecations away.
- **While building the container:** `APP_DEBUG=1 php vendor/bin/contao-console debug:container --deprecations --env=dev`.
  It lists all bundles, look for your own service IDs and classes.

## PHPUnit

If the bundle has tests, write the failing test first for a bug you fix, and run all tests in every
version. Do not add a test suite to a bundle that has none unless the user asks for it.
`contao/test-case` replaces the Contao framework, so such a test needs no database:

```php
class MemberRepositoryTest extends Contao\TestCase\ContaoTestCase
{
    public function testReturnsNullForAnUnknownMember(): void
    {
        $framework = $this->createContaoFrameworkStub([
            MemberModel::class => $this->createConfiguredAdapterStub(['findById' => null]),
        ]);

        $this->assertNull((new MemberRepository($framework))->find(42));
    }
}
```

This only works for code that gets the models through `ContaoFramework::getAdapter()`. For a filled model
use `createClassWithPropertiesStub(MemberModel::class, ['firstname' => 'Jörg'])`. Everything behind the
repository needs no Contao in the test: pass a stub of the repository that returns a DTO.
