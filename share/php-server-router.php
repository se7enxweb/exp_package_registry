<?php
/**
 * A router for PHP's built-in web server that does what the vhost rules of doc/hosting.md do: the Composer and API
 * paths at the host's root (/packages.json, /p2/, /dists/, /downloads/, /packages/<name>.json, /search.json,
 * /providers/, /keys/, /rest/, /graphql) go to registry/serve/<path>; a package page /packages/<vendor>/<name> goes to
 * registry/package/<vendor>/<name>; everything else is the kernel's router (bin/php/velocity-router.php).
 * For tests and development only:
 *
 *   php -S 127.0.0.1:8080 -t . extension/exp_package_registry/share/php-server-router.php
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

if ( PHP_SAPI !== 'cli-server' )
{
    fwrite( STDERR, "php-server-router.php is a router of PHP's built-in web server\n" );
    exit( 1 );
}
$uri = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '/';
$path = (string) parse_url( $uri, PHP_URL_PATH );
$query = (string) parse_url( $uri, PHP_URL_QUERY );
if ( preg_match( '{^/(packages\.json|p2/.+|dists/.+|downloads/?|packages/list\.json|packages/[^/]+/[^/]+\.json|search\.json|providers/.+|keys/registry\.pub|rest(/.*)?|graphql)$}', $path, $m ) )
    $target = '/registry/serve/' . $m[1];
elseif ( preg_match( '{^/packages/([a-z0-9_.-]+/[a-z0-9_.-]+)/?$}', $path, $m ) )
    $target = '/registry/package/' . $m[1];
else
    $target = null;
if ( $target !== null )
{
    $_SERVER['REQUEST_URI'] = $target . ( $query !== '' ? '?' . $query : '' );
    $_SERVER['PATH_INFO'] = $target;
}
return require dirname( __DIR__, 3 ) . '/bin/php/velocity-router.php';
