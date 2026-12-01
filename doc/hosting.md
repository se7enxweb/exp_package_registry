# Hosting

## The site

The registry is an Exponential installation with this extension active, on its own host
(packages.exponential.earth), on the same server as the site of its organisation. What it needs:

- PHP 8.1 or later with `zip`, `sodium` (signatures), `mbstring`, `json`; `git` on the server; Composer
  (`[Scan] Composer`) for the audit check.
- A database (any of the five engines); the tables come from `./console ext:exp_package_registry:install-schema`.
- **A data directory outside the web root** (`[Storage] DataDir`, default `<installation>/../exp_package_registry_data`),
  writable by the site user and by the worker: git mirrors, dist zips, the signing keys (`keys/registry.key` is
  secret, mode 0600), the metadata cache, CI work directories. Back it up with the database: the signing key and
  the zips of private packages exist nowhere else.
- expqueue's worker (its systemd service, or its cron part) and the scheduler's timer
  (`./console ext:exp_package_registry:timer install`).
- A TLS certificate for the host; Composer refuses plain HTTP.

## Vhost rules (Apache)

The Composer and API paths live at the host's root, as on Packagist. With `[Registry] CleanURLs=enabled` the vhost
rewrites them to the module (put these before the kernel's own rewrite rules):

```apache
# Composer sends its license key in Authorization; PHP-FPM sees it only when the vhost passes it on
CGIPassAuth On
SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1

RewriteEngine On
RewriteRule ^/(packages\.json|p2/.+|dists/.+|downloads/?|packages/list\.json|packages/[^/]+/[^/]+\.json|search\.json|providers/.+|keys/registry\.pub|api(/.*)?|graphql)$ /index.php/registry/serve/$1 [L,QSA]
RewriteRule ^/packages/([a-z0-9_.-]+/[a-z0-9_.-]+)/?$ /index.php/registry/package/$1 [L]
RewriteRule ^/?$ /index.php/registry/list [L]
```

Plesk: put them in the domain's "Additional Apache directives" (vhost_ssl.conf), not in .htaccess. Behind nginx,
pass `Authorization` through and do not cache `/p2/` of private packages (the registry sends
`Cache-Control: private` for them).

`share/php-server-router.php` does the same for PHP's built-in server (tests).

## Without rewrites

With `CleanURLs=disabled` every URL lives below `/registry/serve/`, and the repository URL is
`https://<host>/registry/serve`.

## Jobs

| What | How |
|---|---|
| crawl, build, scan | expqueue job types `registry.crawl`, `registry.build`, `registry.scan` (resources `registry:git`, `registry:ci`) |
| due crawls | the timer `exp-package-registry-<hash>.timer` runs `ext:exp_package_registry:schedule` every 15 minutes at nice 15 |
| without expqueue | `[Queue] Use=inline`: the work runs in the request or command that asks for it |
