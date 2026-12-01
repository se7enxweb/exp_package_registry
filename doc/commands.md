# Command line

`./console ext:exp_package_registry:<command>` (or `php extension/exp_package_registry/bin/php/<command>.php`).
Every command prints PASS/FAIL and exits 1 on a failure.

| Command | |
|---|---|
| `install-schema [--check] [--print=<engine>] [--write-files]` | create or upgrade the tables; print the SQL; rewrite the schema files |
| `submit <url> [--private] [--credential=<name>] [--sync]` | submit a package (the command line counts as an administrator) |
| `crawl <vendor/name>... \| --all [--sync]` | crawl now |
| `schedule [--sync]` | queue the crawls that are due (the timer runs this) |
| `build <vendor/name> [<version>]` | build dist zips |
| `scan <vendor/name> <version> [--runner=local\|cluster]` | run the checks of a release |
| `release <vendor/name> <version> --reason=<text>` | release a version a check has blocked |
| `dump` | rewrite the Composer metadata of every package |
| `key create --scope=<a,b> [--label=] [--days=]`, `key list`, `key revoke <id>` | license keys |
| `timer install\|status\|uninstall [--dry-run] [--interval=15min]` | the scheduler's systemd timer |
| `verify <zip> <signature> <vendor/name> <version> <reference> [--key=<base64>]` | check a dist zip against its signature (Ed25519) |
| `status` | the registry at a glance |
