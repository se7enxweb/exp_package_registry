<?php
/**
 * File containing the expPackageRegistryRouter class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * Clean URLs without web server rules: a listener of the kernel's request/preinput event (site.ini [Event]
 * Listeners[]) turns the Composer and API paths at the host's root into the registry's module paths before the
 * kernel dispatches the request, so they work the same under Apache, nginx, PHP-FPM, Velocity and PHP's built-in
 * server:
 *
 *   /packages.json, /p2/..., /dists/..., /downloads/, /packages/list.json, /packages/<v>/<n>.json, /search.json,
 *   /providers/..., /keys/registry.pub, /rest/..., /graphql   ->  registry/serve/<path>
 *   /packages/<vendor>/<name>                                ->  registry/package/<vendor>/<name>
 *
 * The REST API is under /rest/, not /api/: the kernel's own REST interface answers /api/ before any listener.
 *
 * Only with [Registry] CleanURLs=enabled, and only in the siteaccesses of [Registry] CleanURLSiteAccessList[]
 * (empty: every siteaccess that is not an administration one).
 */
class expPackageRegistryRouter
{
    const SERVE = '{^(packages\.json|p2/.+|dists/.+|downloads/?|packages/list\.json|packages/[^/]+/[^/]+\.json|search\.json|providers/.+|keys/registry\.pub|rest(/.*)?|graphql)$}';
    const PAGE = '{^packages/([a-z0-9_.-]+/[a-z0-9_.-]+)/?$}';

    /** @return string|null the module path for a clean path, null when it is not one */
    public static function map( $path )
    {
        $path = ltrim( (string) $path, '/' );
        if ( preg_match( self::SERVE, $path, $m ) )
            return 'registry/serve/' . $m[1];
        if ( preg_match( self::PAGE, $path, $m ) )
            return 'registry/package/' . $m[1];
        return null;
    }

    /** The request/preinput listener. */
    public static function preinput( $uri )
    {
        if ( !$uri instanceof eZURI || !expPackageRegistry::enabled( 'Registry', 'CleanURLs', true ) )
            return;
        $access = eZSiteAccess::current();
        $name = is_array( $access ) && isset( $access['name'] ) ? $access['name'] : '';
        $list = (array) expPackageRegistry::setting( 'Registry', 'CleanURLSiteAccessList', array() );
        $site = eZINI::instance();
        $admin = $site->hasVariable( 'SiteAccessSettings', 'AdminSiteaccesses' ) ? (array) $site->variable( 'SiteAccessSettings', 'AdminSiteaccesses' ) : array();
        if ( $list ? !in_array( $name, $list, true ) : in_array( $name, $admin, true ) )
            return;
        $target = self::map( $uri->uriString() );
        if ( $target !== null )
            $uri->setURIString( $target, true, false );
    }
}
