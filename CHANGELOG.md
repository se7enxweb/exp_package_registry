# Changelog

## 1.0.0 (2026-12-02)

- Fixed: each cell of the CI matrix creates its schema in a database (MySQL/MariaDB) or schema (PostgreSQL) ci_<random>
  of its own on the test servers and drops it, so a release never meets the tables of another one or of an earlier
  run; the MySQL DSN may name the user's own database. doc/ci.md describes the test servers.
- Fixed: two registries on one CI runner work in folders of their own (<WorkDir>-<uid>-<hash>).
- Fixed: the encoded-code check looks for what an encoded file does (the ionCube loader check, the //0xx header,
  sg_load(), _il_exec()), so a file that only names ionCube, such as the registry's own runner, is not held back.
- Fixed: the compatibility matrix counts a line such as 6.0.x as supported when a release of it satisfies the
  requirement (^6.0.14), so the cells of the latest Exponential are no longer all skipped.


- Added: the cluster runner (ext:exp_package_registry:ci, timer install --ci): the checks and the compatibility matrix of
  each release in tmpfs ([ClusterRunner] Matrix[] for every release, FullMatrix[] for private packages; PHP lint per
  version, the composer.json php and kernel requirements, the release's own schema in a throwaway database), shown on
  the package page.

- Added: the seller side next to the package (registry/seller and the Licenses section of a package's page, for its
  maintainers and administrators): the license keys that open a package by state, with their uses and last use,
  downloads and the checks of the newest release, and a link to the store's seller dashboard ([Registry]
  SellerDashboardURL).
- Fixed: a revoked or expired license key is refused at once under a persistent worker (Velocity).

- Added: package submission by git repository URL, crawled by queued jobs (expqueue) and a systemd timer
- Added: Composer v2 metadata (packages.json, p2/) in three modes: composer, metadata, api
- Added: dist zips built from the repository, with SHA-1, SHA-256 and an Ed25519 signature, outside the web root
- Added: private packages served only with a license key (Composer http-basic or bearer)
- Added: Packagist's API, a REST API and a GraphQL API
- Added: the web front (search, package pages, statistics, submission) and the admin pages (packages, keys, checks)
- Added: a CI hook per release with a local runner and the cluster runner interface
- Added: tables and schema files for MySQL/MariaDB, PostgreSQL, SQLite, Oracle and MongoDB
