# Changelog

## 1.0.0 (unreleased)

- Added: package submission by git repository URL, crawled by queued jobs (expqueue) and a systemd timer
- Added: Composer v2 metadata (packages.json, p2/) in three modes: composer, metadata, api
- Added: dist zips built from the repository, with SHA-1, SHA-256 and an Ed25519 signature, outside the web root
- Added: private packages served only with a license key (Composer http-basic or bearer)
- Added: Packagist's API, a REST API and a GraphQL API
- Added: the web front (search, package pages, statistics, submission) and the admin pages (packages, keys, checks)
- Added: a CI hook per release with a local runner and the cluster runner interface
- Added: tables and schema files for MySQL/MariaDB, PostgreSQL, SQLite, Oracle and MongoDB
