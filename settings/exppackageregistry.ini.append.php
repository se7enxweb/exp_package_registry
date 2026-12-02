<?php /* #?ini charset="utf-8"?

# The package registry (packages.exponential.earth): a port of Packagist to Exponential. Override these in
# settings/override/exppackageregistry.ini.append.php of the registry's installation; doc/settings.md explains each.

[Registry]
Name=Exponential Packages
# composer: Composer v2 metadata and dist zips built, signed and served here (the default)
# metadata: Composer v2 metadata whose dists come from the VCS host (private packages still from here)
# api:      the REST and GraphQL APIs and the web pages only, no Composer endpoints
Mode=composer
# The public address (https://packages.exponential.earth). Empty: the scheme and host of each request.
PublicURL=
# enabled: /packages.json, /p2/, /dists/ ... at the host's root reach registry/serve (expPackageRegistryRouter, a
# request/preinput listener; no web server rules needed), so the repository URL is the bare host.
# disabled: the repository URL is <host>/registry/serve.
CleanURLs=enabled
# The siteaccesses that answer the clean URLs; empty: every siteaccess except the administration ones.
CleanURLSiteAccessList[]
# Sign every dist zip with the registry's Ed25519 key (<data>/keys).
SignDists=enabled
# The store's seller dashboard (sales, payouts, refunds, reviews), linked from the seller side of the registry
# (registry/seller and each package's Licenses): e.g. https://appstore.se7enx.com/market/seller. Empty: no link.
SellerDashboardURL=

[Storage]
# Git mirrors, dist zips, signing keys, the metadata cache and CI work directories. Must be outside the web root.
# Empty: <installation>/../exp_package_registry_data. A relative path is relative to the installation.
DataDir=

[Queue]
# auto: through expqueue when it is installed, else in the request or command that asks; expqueue; inline;
# timer: requests are recorded and the scheduler's timer crawls, builds and checks (an installation without expqueue).
Use=auto

[Crawler]
# Seconds between two crawls of a package (the timer queues the crawls that are due).
Interval=21600
# Crawls queued per run of the scheduler.
MaxPerRun=50
# The newest versions read per package.
MaxVersions=500
# A published stable tag keeps its reference when the tag is moved (as on Packagist).
ImmutableStableTags=enabled
# A tag that disappears from the repository stays published (tags are permanent here; Packagist removes them).
KeepDeletedTags=enabled

[Git]
Binary=git
Timeout=300
# file:// and local paths, for administrators only (tests, a private repository on the same server).
AllowLocalRepositories=disabled
AllowPlainHttp=disabled
# Hosts that only an administrator may submit from (private networks are always in this list).
DeniedHosts[]
DeniedHosts[]=localhost
DeniedHosts[]=127.0.0.1
DeniedHosts[]=::1

[Submission]
# Vendor names only the registry team may submit packages for.
ReservedVendors[]
ReservedVendors[]=se7enxweb
ReservedVendors[]=exponential

# A credential of a private repository, named on the package (credential): the secret's value is read from the
# kernel's secret store (Setup > Secrets), never from this file.
#[Credential_github_se7enxweb]
#Type=token
#User=x-access-token
#Secret=registry_github_token
#[Credential_gitlab_deploy]
#Type=ssh
#KeyFile=/var/www/vhosts/<account>/.ssh/registry_deploy_key

[Scan]
Enabled=enabled
# local: the checks run in the worker; cluster: handed to the cluster's runners (a stub in this version).
Runner=local
Runners[]
Runners[local]=expPackageRegistryLocalCiRunner
Runners[cluster]=expPackageRegistryClusterCiRunner
# The PHP versions php -l checks on (label=binary); missing binaries are skipped.
PhpBinaries[]
PhpBinaries[8.1]=/opt/plesk/php/8.1/bin/php
PhpBinaries[8.3]=/opt/plesk/php/8.3/bin/php
PhpBinaries[8.5]=/opt/plesk/php/8.5/bin/php
# Composer for the audit; empty skips it.
Composer=/usr/local/psa/var/modules/composer/composer.phar
ComposerAudit=enabled
AuditTimeout=300
# Composer repositories besides Packagist that the audit resolves from (the registry itself, for its own packages).
AuditRepositories[]
# A failed check of these blocks the release (left out of the metadata until fixed or released by an administrator).
Blocking[]
Blocking[]=php-lint
Blocking[]=composer-audit
Blocking[]=encoded
Blocking[]=license
Blocking[]=docs
Blocking[]=design-rules
Blocking[]=api-rules
BlockReleases=enabled
CodestyleBlocking=disabled
Phpstan=disabled
PhpstanLevel=0
# Licenses a public package may carry (SPDX, GPL-compatible).
CompatibleLicenses[]
CompatibleLicenses[]=GPL-2.0-or-later
CompatibleLicenses[]=GPL-2.0-only
CompatibleLicenses[]=GPL-2.0
CompatibleLicenses[]=GPL-2.0+
CompatibleLicenses[]=GPL-3.0-or-later
CompatibleLicenses[]=GPL-3.0-only
CompatibleLicenses[]=LGPL-2.1-or-later
CompatibleLicenses[]=LGPL-2.1-only
CompatibleLicenses[]=LGPL-3.0-or-later
CompatibleLicenses[]=MIT
CompatibleLicenses[]=BSD-2-Clause
CompatibleLicenses[]=BSD-3-Clause
CompatibleLicenses[]=ISC
CompatibleLicenses[]=Zlib

# The machine-checkable rules drawn from the documented API rules: <file glob>|<regular expression>|<message>.
# One finding per file and rule is reported.
[StandardsRules]
Rules[]
Rules[db-direct]=*.php|/\b(mysql_query|mysqli_query|pg_query|sqlite_query|oci_parse)\s*\(/|use eZDB, not a driver function
Rules[eval]=*.php|/(?<![\w>])eval\s*\(/|no eval()
Rules[shell-input]=*.php|/\b(exec|shell_exec|system|passthru|popen|proc_open)\s*\(.*\$_(GET|POST|REQUEST|COOKIE)/|no request data in a shell command
Rules[request-in-template]=*.tpl|/\$_(GET|POST|REQUEST)/|templates take view parameters
Rules[extract-request]=*.php|/\bextract\s*\(\s*\$_(GET|POST|REQUEST)/|no extract() of request data
Rules[unserialize-request]=*.php|/\bunserialize\s*\(\s*\$_(GET|POST|REQUEST|COOKIE)/|no unserialize() of request data
Rules[inline-script-admin]=design/admin*/templates/*.tpl|/<script>(?!\s*<\/script>)/|no inline script in admin templates (CSP)

[ClusterRunner]
# The cluster's CI runners (wave 3). A request is written to <data>/ci/requests/<scan>.json until they exist.
Endpoint=
Matrix[]
Matrix[]=exponential=6.0.x;php=8.1;database=mysql
Matrix[]=exponential=6.0.x;php=8.5;database=postgresql
Matrix[]=exponential=6.0.x;php=8.5;database=sqlite
FullMatrix[]
FullMatrix[]=exponential=6.0.x;php=7.4..8.5;database=mysql,postgresql,sqlite,oracle,mongodb

*/ ?>
