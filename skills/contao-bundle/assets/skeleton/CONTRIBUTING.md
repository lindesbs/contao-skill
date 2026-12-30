# Contributing

```bash
composer install
composer qa
```

`composer qa` runs all checks and changes nothing. `composer ecs:fix` and `composer rector:fix` repair what they can.

- Every change in behaviour comes with a test and a line in [CHANGELOG.md](CHANGELOG.md).
- Everything has to work in all versions of Contao named in the [README.md](README.md). The CI checks each of them.
- Please report security issues as described in [SECURITY.md](SECURITY.md), not as an issue.
