<?php
/**
 * File containing the expPackageRegistryAuth class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * License key authentication of the Composer and API endpoints. Composer sends the credentials of auth.json for the
 * registry's host on every request:
 *
 *   http-basic: Authorization: Basic base64(<user>:<key>)   the key is the password; the user name is free
 *   bearer:     Authorization: Bearer <key>
 *
 * Apache with PHP-FPM passes the header only when the vhost says so (doc/hosting.md: CGIPassAuth On, or
 * SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1); REDIRECT_HTTP_AUTHORIZATION is read as well.
 */
class expPackageRegistryAuth
{
    /** @return string the raw Authorization header of the request ('' when none) */
    public static function header()
    {
        foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $name )
            if ( !empty( $_SERVER[$name] ) )
                return (string) $_SERVER[$name];
        if ( function_exists( 'getallheaders' ) )
        {
            foreach ( (array) getallheaders() as $name => $value )
                if ( strtolower( $name ) === 'authorization' )
                    return (string) $value;
        }
        if ( isset( $_SERVER['PHP_AUTH_PW'] ) )
            return 'Basic ' . base64_encode( ( isset( $_SERVER['PHP_AUTH_USER'] ) ? $_SERVER['PHP_AUTH_USER'] : '' ) . ':' . $_SERVER['PHP_AUTH_PW'] );
        return '';
    }

    /** @return string the license key the request carries ('' when none) */
    public static function requestKey()
    {
        $header = trim( self::header() );
        if ( stripos( $header, 'Bearer ' ) === 0 )
            return trim( substr( $header, 7 ) );
        if ( stripos( $header, 'Basic ' ) === 0 )
        {
            $pair = base64_decode( trim( substr( $header, 6 ) ), true );
            if ( $pair === false || strpos( $pair, ':' ) === false )
                return '';
            list( $user, $password ) = explode( ':', $pair, 2 );
            return $password !== '' ? $password : $user;
        }
        return '';
    }

    /** @return expPackageRegistryLicenseKey|null the request's key when it is valid and active */
    public static function requestLicense()
    {
        $key = self::requestKey();
        if ( $key === '' )
            return null;
        $license = expPackageRegistryLicenseKey::fetchByKey( $key );
        // no cache across calls: under a persistent worker (Velocity) a static survived requests and kept a revoked or
        // expired key valid in that worker until it restarted
        return ( $license && $license->isActive() ) ? $license : null;
    }

    /**
     * Checks that the request may read a package.
     * @throws expPackageRegistryException 401 without a valid key, 403 when the key does not open the package
     */
    public static function assertCanRead( expPackageRegistryPackage $package )
    {
        if ( !$package->isPrivate() )
            return;
        $license = self::requestLicense();
        if ( !$license )
            throw new expPackageRegistryException( self::requestKey() === ''
                ? 'This package is private: authenticate with a license key (composer config http-basic.' . expPackageRegistry::host() . ' <account> <key>).'
                : 'The license key is not valid, has expired or was revoked.', 401 );
        if ( !$license->covers( $package->attribute( 'name' ) ) )
            throw new expPackageRegistryException( 'The license key does not include this package.', 403 );
        $license->touch();
    }
}
