# Contributing

```bash
composer install
composer qa
```

`composer qa` runs all checks and changes nothing, `composer qa:fix` repairs what it can. Single checks: `lint`, `rector:check`,
`analyse`, `architecture`, `test:unit`, `test:integration`, `test:functional`, `audit`, and `test:coverage` with Xdebug or PCOV.

- Tests that need a database are in the group `integration`, tests that boot Contao in the group `functional`. All others
  are unit tests.
- Every change in behaviour comes with a test and a line in [CHANGELOG.md](CHANGELOG.md).
- Everything has to work in all versions of Contao named in the [README.md](README.md). The CI checks each of them.
- Please report security issues as described in [SECURITY.md](SECURITY.md), not as an issue.
