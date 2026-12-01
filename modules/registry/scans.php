<?php
/**
 * registry/scans[/<id>]/(offset)/<n>: the checks (CI) of the releases, newest first, or one scan with every check.
 */

$tpl = eZTemplate::factory();
$tpl->setVariable( 'view', 'scans' );
$tpl->setVariable( 'flash', expPackageRegistryAdmin::takeFlash() );
$scanID = (int) $Params['ScanID'];
if ( $scanID )
{
    $scan = expPackageRegistryScan::fetch( $scanID );
    if ( !$scan )
        return $Params['Module']->handleError( eZError::KERNEL_NOT_AVAILABLE, 'kernel' );
    $tpl->setVariable( 'scan', $scan );
    $tpl->setVariable( 'version', expPackageRegistryVersion::fetch( $scan->attribute( 'version_id' ) ) );
    $Result = expPackageRegistryAdmin::result( $tpl->fetch( 'design:registry/admin/scan.tpl' ), array( ezpI18n::tr( 'extension/exp_package_registry', 'Checks' ), '#' . $scanID ) );
    return;
}
$offset = max( 0, (int) $Params['Offset'] );
$tpl->setVariable( 'scans', expPackageRegistryScan::fetchList( array(), $offset, 50 ) );
$tpl->setVariable( 'offset', $offset );
$Result = expPackageRegistryAdmin::result( $tpl->fetch( 'design:registry/admin/scans.tpl' ), array( ezpI18n::tr( 'extension/exp_package_registry', 'Checks' ) ) );
