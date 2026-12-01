# The checks of a release (CI hook)

After a tag's dist zip is built, the registry queues `registry.scan`: a row in `exppkg_scan` is handed to the runner
of `[Scan] Runner`. The results are stored as JSON and shown on the package page, in the admin (Setup > Package
registry > Checks) and in the REST and GraphQL APIs.

| Check | Fails when | Blocks by default |
|---|---|---|
| php-lint | `php -l` fails on one of `[Scan] PhpBinaries[]` | yes |
| composer-audit | `composer audit` finds a known vulnerability in the release's composer.lock, or in a lock resolved for its requirements (`composer update --no-install`) | yes |
| encoded | ionCube/SourceGuardian, eval of decoded strings, long encoded blobs | yes |
| license | no `license` in composer.json, no LICENSE/COPYING file, or (public packages) not GPL-compatible | yes |
| docs | no README or no changelog | yes |
| design-rules | the kernel's AdminStylingRulesTest rules on the templates: `<style>`, `style=""`, inline handlers in admin designs | yes |
| api-rules | `[StandardsRules] Rules[]`, drawn from the documented API rules | yes |
| codestyle | the kernel's phpcs rules (phpcs.xml.dist) when the dev tools are installed | no (`CodestyleBlocking`) |
| phpstan | the kernel's phpstan at `PhpstanLevel` when `Phpstan=enabled` | yes when it runs |

A blocking failure marks the version `blocked`: it stays on its page with the results and is left out of the
Composer metadata. An administrator can release it with a recorded reason, or run the checks again.

## Runners

`expPackageRegistryCiRunner` (classes/exppackageregistrycirunner.php):

```php
interface expPackageRegistryCiRunner
{
    public function id();
    /** @return array|null the result now, or null when the runner answers later */
    public function submit( expPackageRegistryScan $scan, expPackageRegistryPackage $package, expPackageRegistryVersion $version, $workDir );
}
```

- `local` runs the checks in the worker, in `<data>/ci/work/<scan id>` (the zip unpacked, unsafe entries refused),
  every tool at nice 15 under a timeout.
- `cluster` (stub in 1.0.0) writes `<data>/ci/requests/<scan id>.json` (package, version, reference, dist URL and
  SHA-256, the matrix of `[ClusterRunner] Matrix[]` or `FullMatrix[]` for private packages) and leaves the scan
  `pending`. A cluster runner reports back through `expPackageRegistryScanner::complete( $scan, $result )`
  (wave 3: an authenticated POST endpoint), with `checks` and `matrix` (exponential, php, database, status).
