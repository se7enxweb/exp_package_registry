<?php
/**
 * File containing the expPackageRegistryAdmin class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * Helpers of the pages: the message of the last action, the path of the administration pages, a short duration.
 */
class expPackageRegistryAdmin
{
    /** @return array|null hash kind (ok, bad), message: the message of the last action, once */
    public static function takeFlash()
    {
        $http = eZHTTPTool::instance();
        if ( !$http->hasSessionVariable( 'ExpPackageRegistryFlash' ) )
            return null;
        $flash = $http->sessionVariable( 'ExpPackageRegistryFlash' );
        $http->removeSessionVariable( 'ExpPackageRegistryFlash' );
        return is_array( $flash ) ? $flash : null;
    }

    /** @return array|null hash id, key: a license key created by the last action, shown once */
    public static function takeNewKey()
    {
        $http = eZHTTPTool::instance();
        if ( !$http->hasSessionVariable( 'ExpPackageRegistryNewKey' ) )
            return null;
        $key = $http->sessionVariable( 'ExpPackageRegistryNewKey' );
        $http->removeSessionVariable( 'ExpPackageRegistryNewKey' );
        return is_array( $key ) ? $key : null;
    }

    public static function result( $content, array $title )
    {
        $path = array(
            array( 'url' => 'setup/cache', 'text' => ezpI18n::tr( 'design/admin/parts/setup/menu', 'Setup' ) ),
            array( 'url' => 'registry/admin', 'text' => ezpI18n::tr( 'extension/exp_package_registry', 'Package registry' ) ),
        );
        foreach ( $title as $text )
            $path[] = array( 'url' => false, 'text' => $text );
        return array( 'content' => $content, 'path' => $path );
    }

    /** @return string seconds as 45 s, 12 min, 3 h, 2 d */
    public static function ago( $time )
    {
        if ( !(int) $time )
            return '';
        $s = max( 0, time() - (int) $time );
        if ( $s < 120 )
            return $s . ' s';
        if ( $s < 7200 )
            return round( $s / 60 ) . ' min';
        if ( $s < 172800 )
            return round( $s / 3600 ) . ' h';
        return round( $s / 86400 ) . ' d';
    }
}
