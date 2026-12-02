# Settings

`settings/exppackageregistry.ini.append.php` documents every setting in place; override them in
`settings/override/exppackageregistry.ini.append.php`.

| Section | Settings |
|---|---|
| `[Registry]` | `Name`, `Mode` (composer, metadata, api), `PublicURL`, `CleanURLs`, `SignDists` |
| `[Storage]` | `DataDir` (outside the web root) |
| `[Queue]` | `Use` (auto, expqueue, inline, timer) |
| `[Crawler]` | `Interval`, `MaxPerRun`, `MaxVersions`, `ImmutableStableTags`, `KeepDeletedTags` |
| `[Git]` | `Binary`, `Timeout`, `AllowLocalRepositories`, `AllowPlainHttp`, `DeniedHosts[]` |
| `[Submission]` | `ReservedVendors[]` |
| `[Credential_<name>]` | `Type` (token, ssh), `User`, `Secret` (a name in the kernel's secret store), `TokenFile`, `KeyFile` |
| `[Scan]` | `Enabled`, `Runner`, `Runners[]`, `PhpBinaries[]`, `Composer`, `ComposerAudit`, `AuditTimeout`, `AuditRepositories[]`, `Blocking[]`, `BlockReleases`, `CodestyleBlocking`, `Phpstan`, `PhpstanLevel`, `CompatibleLicenses[]` |
| `[StandardsRules]` | `Rules[<id>]=<glob>\|<regex>\|<message>` |
| `[ClusterRunner]` | `Endpoint`, `Matrix[]`, `FullMatrix[]` |

Policies: `registry/read` (not needed: the public views are in `PolicyOmitList`), `registry/submit`,
`registry/admin`.
