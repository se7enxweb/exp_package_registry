<?php
/**
 * registry/admin/(state)/<state>/(offset)/<n>: the registry's administration (Setup > Package registry): key figures,
 * the packages with the state of their last crawl, and the controls (crawl, enable or disable, public or private).
 */

if ( !expPackageRegistrySchema::installed() )
{
    $tpl = eZTemplate::factory();
    $tpl->setVariable( 'flash', array( 'kind' => 'bad', 'message' => ezpI18n::tr( 'extension/exp_package_registry', 'The tables of the registry are missing in this database. Run ./console ext:exp_package_registry:install-schema on the server.' ) ) );
    $tpl->setVariable( 'view', 'admin' );
    $Result = expPackageRegistryAdmin::result( $tpl->fetch( 'design:registry/admin/missing.tpl' ), array() );
    return;
}
$state = $Params['State'] !== false ? (string) $Params['State'] : '';
$offset = max( 0, (int) $Params['Offset'] );
$limit = 50;
$conditions = in_array( $state, array( 'new', 'ok', 'failed', 'disabled' ), true ) ? array( 'state' => $state ) : array();
$db = eZDB::instance();
$count = function ( $sql ) use ( $db )
{
    $rows = $db->arrayQuery( $sql );
    $row = $rows ? array_change_key_case( $rows[0], CASE_LOWER ) : array( 'n' => 0 );
    return (int) $row['n'];
};
$packages = array();
foreach ( expPackageRegistryPackage::fetchList( $conditions, $offset, $limit ) as $package )
{
    $versions = $package->versions();
    $packages[] = array(
        'package' => $package,
        'versions' => count( $versions ),
        'crawled_ago' => expPackageRegistryAdmin::ago( $package->attribute( 'crawled' ) ),
    );
}
$tpl = eZTemplate::factory();
$tpl->setVariable( 'view', 'admin' );
$tpl->setVariable( 'flash', expPackageRegistryAdmin::takeFlash() );
$tpl->setVariable( 'packages', $packages );
$tpl->setVariable( 'state', $state );
$tpl->setVariable( 'offset', $offset );
$tpl->setVariable( 'limit', $limit );
$tpl->setVariable( 'total', expPackageRegistryPackage::countList( $conditions ) );
$tpl->setVariable( 'figures', array(
    'packages' => $count( 'SELECT COUNT(*) AS n FROM exppkg_package' ),
    'private' => $count( "SELECT COUNT(*) AS n FROM exppkg_package WHERE visibility = 'private'" ),
    'failed' => $count( "SELECT COUNT(*) AS n FROM exppkg_package WHERE state = 'failed'" ),
    'versions' => $count( 'SELECT COUNT(*) AS n FROM exppkg_version' ),
    'dists' => $count( 'SELECT COUNT(*) AS n FROM exppkg_version WHERE built > 0' ),
    'blocked' => $count( 'SELECT COUNT(*) AS n FROM exppkg_version WHERE blocked = 1' ),
    'keys' => $count( 'SELECT COUNT(*) AS n FROM exppkg_license_key WHERE revoked = 0' ),
) );
$tpl->setVariable( 'downloads', expPackageRegistryDownloads::summary( 0 ) );
$tpl->setVariable( 'settings', array(
    'mode' => expPackageRegistry::mode(),
    'queue' => expPackageRegistry::useQueue() ? 'expqueue' : 'inline',
    'runner' => (string) expPackageRegistry::setting( 'Scan', 'Runner', 'local' ),
    'repository_url' => expPackageRegistry::composerUrl(),
    'key_id' => expPackageRegistrySigner::keyId(),
) );
$Result = expPackageRegistryAdmin::result( $tpl->fetch( 'design:registry/admin/dashboard.tpl' ), array( ezpI18n::tr( 'extension/exp_package_registry', 'Packages' ) ) );
