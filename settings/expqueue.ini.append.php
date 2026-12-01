<?php /* #?ini charset="utf-8"?

# The jobs of the package registry, when extension/expqueue is active ([Queue] Use=auto or expqueue).
[JobType_registry.crawl]
Handler=expPackageRegistryQueueHandler
Resource=registry:git
MaxAttempts=4
Timeout=900
RetryBase=300
MaxBackoff=21600
Description=Package registry: fetches a package's repository and reads its tags and branches

[JobType_registry.build]
Handler=expPackageRegistryQueueHandler
Resource=registry:git
MaxAttempts=3
Timeout=900
Description=Package registry: builds, checksums and signs the dist zip of a version

[JobType_registry.scan]
Handler=expPackageRegistryQueueHandler
Resource=registry:ci
MaxAttempts=2
Timeout=1800
Description=Package registry: runs the checks (CI) of a release

*/ ?>
