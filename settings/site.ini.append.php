<?php /* #?ini charset="utf-8"?

# Composer and the API clients authenticate with license keys, not site users: the endpoint view and the public
# read-only pages need no role. Submission and the administration keep their policies (registry/submit,
# registry/admin).
[RoleSettings]
PolicyOmitList[]=registry/serve
PolicyOmitList[]=registry/list
PolicyOmitList[]=registry/package
PolicyOmitList[]=registry/stats
# the seller side checks the sign-in itself and shows only the packages the user maintains
PolicyOmitList[]=registry/seller

# Clean URLs (/packages.json, /p2/, /dists/ ...) without web server rules: expPackageRegistryRouter maps them to
# registry/serve before the kernel dispatches the request ([Registry] CleanURLs).
[Event]
Listeners[]=request/preinput@expPackageRegistryRouter::preinput

[RegionalSettings]
TranslationExtensions[]=exp_package_registry

*/ ?>
