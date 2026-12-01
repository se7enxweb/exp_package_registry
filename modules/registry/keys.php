<?php
/**
 * registry/keys: license keys for private packages: create (the key is shown once), list, revoke.
 */

$tpl = eZTemplate::factory();
$tpl->setVariable( 'view', 'keys' );
$tpl->setVariable( 'flash', expPackageRegistryAdmin::takeFlash() );
$tpl->setVariable( 'new_key', expPackageRegistryAdmin::takeNewKey() );
$tpl->setVariable( 'keys', expPackageRegistryLicenseKey::fetchList( 0, 200 ) );
$tpl->setVariable( 'host', expPackageRegistry::host() );
$tpl->setVariable( 'private_packages', expPackageRegistryPackage::fetchList( array( 'visibility' => 'private' ), 0, 200 ) );
$Result = expPackageRegistryAdmin::result( $tpl->fetch( 'design:registry/admin/keys.tpl' ), array( ezpI18n::tr( 'extension/exp_package_registry', 'License keys' ) ) );
