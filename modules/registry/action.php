<?php
/**
 * registry/action: the POST actions of the package page and the administration, each checked by ezformtoken and
 * a policy: crawl (maintainers), and for registry/admin: disable, enable, visibility, scan, release, create a
 * license key, revoke a key. Every action redirects back (RedirectURI) with a message in the session.
 */

$http = eZHTTPTool::instance();
$module = $Params['Module'];
$back = (string) $http->postVariable( 'RedirectURI', '/registry/list' );
if ( !preg_match( '{^/registry/[A-Za-z0-9_./()~-]*$}', $back ) )
    $back = '/registry/list';
$flash = function ( $kind, $message ) use ( $http )
{
    $http->setSessionVariable( 'ExpPackageRegistryFlash', array( 'kind' => $kind, 'message' => $message ) );
};
if ( $_SERVER['REQUEST_METHOD'] !== 'POST' || ( class_exists( 'ezxFormToken' ) && !ezxFormToken::validate() ) )
{
    $flash( 'bad', ezpI18n::tr( 'extension/exp_package_registry', 'The form has expired; send it again.' ) );
    return $module->redirectTo( $back );
}
$action = (string) $http->postVariable( 'RegistryAction', '' );
$isAdmin = expPackageRegistry::can( 'admin' );
$package = $http->hasPostVariable( 'PackageID' ) ? expPackageRegistryPackage::fetch( $http->postVariable( 'PackageID' ) ) : null;
$version = $http->hasPostVariable( 'VersionID' ) ? expPackageRegistryVersion::fetch( $http->postVariable( 'VersionID' ) ) : null;
try
{
    switch ( $action )
    {
        case 'crawl':
            if ( !$package || !expPackageRegistry::canMaintain( $package ) )
                throw new expPackageRegistryException( 'Not allowed.' );
            expPackageRegistry::requestCrawl( $package );
            $flash( 'ok', ezpI18n::tr( 'extension/exp_package_registry', 'A crawl of %name is queued.', null, array( '%name' => $package->attribute( 'name' ) ) ) );
            break;
        case 'disable':
        case 'enable':
            if ( !$package || !$isAdmin )
                throw new expPackageRegistryException( 'Not allowed.' );
            $package->setAttribute( 'state', $action === 'disable' ? 'disabled' : 'ok' );
            $package->store();
            expPackageRegistryMetadata::dumpPackage( $package );
            $flash( 'ok', $package->attribute( 'name' ) . ': ' . $package->attribute( 'state' ) );
            break;
        case 'visibility':
            if ( !$package || !$isAdmin )
                throw new expPackageRegistryException( 'Not allowed.' );
            $package->setAttribute( 'visibility', $package->isPrivate() ? 'public' : 'private' );
            $package->store();
            expPackageRegistryMetadata::dumpPackage( $package );
            $flash( 'ok', $package->attribute( 'name' ) . ': ' . $package->attribute( 'visibility' ) );
            break;
        case 'scan':
            if ( !$version || !$isAdmin )
                throw new expPackageRegistryException( 'Not allowed.' );
            expPackageRegistry::requestScan( $version );
            $flash( 'ok', ezpI18n::tr( 'extension/exp_package_registry', 'The checks of %version are queued.', null, array( '%version' => $version->attribute( 'version' ) ) ) );
            break;
        case 'release':
            if ( !$version || !$isAdmin )
                throw new expPackageRegistryException( 'Not allowed.' );
            $reason = trim( (string) $http->postVariable( 'Reason', '' ) );
            if ( $reason === '' )
                throw new expPackageRegistryException( ezpI18n::tr( 'extension/exp_package_registry', 'Say why the version is released despite its checks.' ) );
            expPackageRegistryScanner::release( $version, eZUser::currentUserID(), $reason );
            $flash( 'ok', ezpI18n::tr( 'extension/exp_package_registry', '%version is released.', null, array( '%version' => $version->attribute( 'version' ) ) ) );
            break;
        case 'key_create':
            if ( !$isAdmin )
                throw new expPackageRegistryException( 'Not allowed.' );
            $scope = preg_split( '/[\s,]+/', (string) $http->postVariable( 'Scope', '' ), -1, PREG_SPLIT_NO_EMPTY );
            if ( !$scope )
                throw new expPackageRegistryException( ezpI18n::tr( 'extension/exp_package_registry', 'Name the packages the key opens.' ) );
            $days = (int) $http->postVariable( 'Days', 0 );
            list( $row, $key ) = expPackageRegistryLicenseKey::create( $scope, (string) $http->postVariable( 'Label', '' ), eZUser::currentUserID(), $days > 0 ? time() + $days * 86400 : 0 );
            // shown once on the next page, then gone
            $http->setSessionVariable( 'ExpPackageRegistryNewKey', array( 'id' => (int) $row->attribute( 'id' ), 'key' => $key ) );
            $flash( 'ok', ezpI18n::tr( 'extension/exp_package_registry', 'Key %id is created. Copy it now: it is shown only once.', null, array( '%id' => $row->attribute( 'id' ) ) ) );
            break;
        case 'key_revoke':
            $row = $isAdmin ? expPackageRegistryLicenseKey::fetch( $http->postVariable( 'KeyID', 0 ) ) : null;
            if ( !$row )
                throw new expPackageRegistryException( 'Not allowed.' );
            $row->revoke();
            $flash( 'ok', ezpI18n::tr( 'extension/exp_package_registry', 'Key %id is revoked.', null, array( '%id' => $row->attribute( 'id' ) ) ) );
            break;
        default:
            throw new expPackageRegistryException( 'Unknown action.' );
    }
}
catch ( expPackageRegistryException $e )
{
    $flash( 'bad', $e->getMessage() );
}
return $module->redirectTo( $back );
