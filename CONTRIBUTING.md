# Contributing

Bug reports and pull requests are welcome.

- **A model matched the wrong part, or not at all?** That is usually catalogue data, not plugin
  code: send the LibreNMS OS, the hardware string and the right part number to
  hello@eol.network, or open an issue.
- **Bugs:** open an issue with the plugin version, LibreNMS version, what you expected and what
  happened. Leave out hostnames, addresses and your integration key.
- **Pull requests:** keep them small and focused. Run the tests first:

  ```sh
  composer install
  vendor/bin/phpunit
  ```

  The tests use in-memory SQLite (`pdo_sqlite`) and a fake API client: no network, no quota.

By contributing you agree that your work is released under the [Apache-2.0](LICENSE) license.
