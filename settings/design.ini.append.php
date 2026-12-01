<?php /* #?ini charset="utf-8"?

# The templates of the registry: design/standard (the public pages) and design/admin (the administration).
[ExtensionSettings]
DesignExtensions[]=exp_package_registry

# The look: the public pages take their colours from stylesheets/exp-package-registry.css (tokens with a light and
# a dark value); the administration pages from the administration's shared components and --a4-* tokens, with
# what they cannot do in design/admin/stylesheets/exp-package-registry-admin.css (.a4-registry-*). No template
# carries inline CSS (tests/unit/StylingRulesTest.php).
[StylesheetSettings]
FrontendCSSFileList[]=exp-package-registry.css
BackendCSSFileList[]=exp-package-registry-admin.css

*/ ?>
