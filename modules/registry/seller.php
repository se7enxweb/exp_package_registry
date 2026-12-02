<?php
/**
 * registry/seller: the seller side of the registry, next to the packages (spec: paid apps 27). A signed-in user sees
 * the packages they maintain (an administrator: every private package too), each with its license keys by state and
 * their uses, its downloads and the state of its newest release's checks; each package's page has the keys in detail.
 * Sales, payouts, refunds and reviews are on the store's seller dashboard ([Registry] SellerDashboardURL).
 */

$user = eZUser::currentUser();
if ( !$user->isRegistered() )
    return $Params['Module']->redirectTo( '/user/login' );

$ids = expPackageRegistryMaintainer::packageIDsOf( $user->id() );
$packages = array();
foreach ( $ids as $id )
{
    $package = expPackageRegistryPackage::fetch( $id );
    if ( $package && $package->attribute( 'state' ) !== 'disabled' )
        $packages[$package->attribute( 'name' )] = $package;
}
if ( expPackageRegistry::can( 'admin' ) )
{
    foreach ( expPackageRegistryPackage::fetchList( array( 'visibility' => 'private' ), 0, 500 ) as $package )
        $packages[$package->attribute( 'name' )] = $package;
}
ksort( $packages );
$rows = array();
foreach ( $packages as $name => $package )
{
    $keys = expPackageRegistryLicenseKey::fetchCovering( $name );
    $scan = null;
    foreach ( $package->versions() as $version )
    {
        if ( !$version->isDevelopment() && (int) $version->attribute( 'scan_id' ) )
        {
            $scan = expPackageRegistryScan::fetch( $version->attribute( 'scan_id' ) );
            break;
        }
    }
    $rows[] = array( 'package' => $package, 'keys' => expPackageRegistryLicenseKey::counts( $keys ),
                     'downloads' => expPackageRegistryDownloads::summary( $package->attribute( 'id' ) ), 'scan' => $scan );
}

$tpl = eZTemplate::factory();
$tpl->setVariable( 'rows', $rows );
$tpl->setVariable( 'dashboard', (string) expPackageRegistry::setting( 'Registry', 'SellerDashboardURL', '' ) );
$Result = array();
$Result['content'] = $tpl->fetch( 'design:registry/seller.tpl' );
$Result['path'] = array( array( 'url' => 'registry/list', 'text' => expPackageRegistry::name() ),
                         array( 'url' => false, 'text' => ezpI18n::tr( 'extension/exp_package_registry', 'Your packages' ) ) );
