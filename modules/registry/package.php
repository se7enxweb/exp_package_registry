<?php
/**
 * registry/package/<vendor>/<name>: a package's page, Packagist's package view: the install command, the versions
 * with their requirements, the readme, maintainers, downloads and the checks of each release. A private package is
 * shown only to its maintainers and administrators.
 */

$name = strtolower( $Params['Vendor'] . '/' . $Params['Name'] );
$package = expPackageRegistryPackage::fetchByName( $name );
$canMaintain = $package ? expPackageRegistry::canMaintain( $package ) : false;
if ( !$package || $package->attribute( 'state' ) === 'disabled' || ( $package->isPrivate() && !$canMaintain ) )
{
    return $Params['Module']->handleError( eZError::KERNEL_NOT_AVAILABLE, 'kernel' );
}

$versions = $package->versions();
$selected = null;
foreach ( $versions as $v )
{
    if ( !$selected && !$v->isDevelopment() && !(int) $v->attribute( 'blocked' ) )
        $selected = $v;
}
if ( !$selected && $versions )
    $selected = $versions[0];
$scan = $selected && (int) $selected->attribute( 'scan_id' ) ? expPackageRegistryScan::fetch( $selected->attribute( 'scan_id' ) ) : null;
$repository = (string) $package->attribute( 'repository' );
$linkBase = '';
if ( preg_match( '{^https://(github\.com|gitlab\.com)/([^/]+/[^/]+?)(\.git)?$}', $repository, $m ) )
    $linkBase = "https://{$m[1]}/{$m[2]}/" . ( $m[1] === 'github.com' ? 'blob' : '-/blob' ) . '/HEAD';
$perVersion = expPackageRegistryDownloads::perVersion( $package->attribute( 'id' ) );
$rows = array();
foreach ( $versions as $v )
{
    $rows[] = array(
        'version' => $v,
        'published' => expPackageRegistryMetadata::published( $package, $v ),
        'downloads' => isset( $perVersion[$v->attribute( 'id' )] ) ? $perVersion[$v->attribute( 'id' )] : 0,
        'stability' => expPackageRegistryVersionParser::stability( $v->attribute( 'version_normalized' ) ),
    );
}

$tpl = eZTemplate::factory();
$tpl->setVariable( 'package', $package );
$tpl->setVariable( 'rows', $rows );
$tpl->setVariable( 'selected', $selected );
$tpl->setVariable( 'scan', $scan );
$tpl->setVariable( 'readme_html', expPackageRegistryMarkdown::toHtml( $package->attribute( 'readme' ), $linkBase ) );
$tpl->setVariable( 'maintainers', expPackageRegistryMaintainer::fetchForPackage( $package->attribute( 'id' ) ) );
$tpl->setVariable( 'downloads', expPackageRegistryDownloads::summary( $package->attribute( 'id' ) ) );
$tpl->setVariable( 'daily', expPackageRegistryDownloads::daily( $package->attribute( 'id' ), 30 ) );
$tpl->setVariable( 'can_maintain', $canMaintain );
$tpl->setVariable( 'repository_url', expPackageRegistry::composerUrl() );
$tpl->setVariable( 'registry_host', expPackageRegistry::host() );
$tpl->setVariable( 'show_repository', !$package->isPrivate() );
// the seller side (maintainers and administrators): the license keys that open the package, and the store's dashboard
$sellerKeys = $canMaintain ? expPackageRegistryLicenseKey::fetchCovering( $name ) : array();
$tpl->setVariable( 'seller_keys', $sellerKeys );
$tpl->setVariable( 'seller_counts', expPackageRegistryLicenseKey::counts( $sellerKeys ) );
$tpl->setVariable( 'seller_dashboard', (string) expPackageRegistry::setting( 'Registry', 'SellerDashboardURL', '' ) );

$Result = array();
$Result['content'] = $tpl->fetch( 'design:registry/package.tpl' );
$Result['path'] = array( array( 'url' => 'registry/list', 'text' => expPackageRegistry::name() ),
                         array( 'url' => 'registry/list/(vendor)/' . $package->attribute( 'vendor' ), 'text' => $package->attribute( 'vendor' ) ),
                         array( 'url' => false, 'text' => $package->attribute( 'short_name' ) ) );
