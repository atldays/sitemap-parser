# Contributing

Open a pull request against `develop`. Use [Conventional Commits](https://www.conventionalcommits.org/), for example `fix(parser): preserve the first occurrence of each location`. Keep `master` for stable changes.

## Local development

Use PHP 8.2 or newer and Composer 2. With Docker available, enable the repository hooks to check formatting on commit and run the full suite on push.

```bash
composer install
composer hooks:install
composer format
composer check
```

The hooks use `composer:2`. Set `PHP_IMAGE` to use another image with Composer and the required PHP version and extensions.

Include a regression test with each fix. Use local XML fixtures and mock HTTP responses to keep tests offline. Keep private URLs, tokens, cookies and credentials out of fixtures. See [the security policy](SECURITY.md) to report a vulnerability.
