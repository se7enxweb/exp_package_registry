<?php
/**
 * File containing the expPackageRegistryServer class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * The machine endpoints of the registry, served by the view registry/serve. With [Registry] CleanURLs the vhost
 * rewrites these paths at the host's root to registry/serve/<path> (doc/hosting.md); they are Packagist's paths, so
 * Composer and every Packagist client (the App Store's Packagist source among them) can use the registry as it is:
 *
 *   packages.json                                  Composer v2 root
 *   p2/<vendor>/<name>.json, ~dev.json             Composer v2 metadata (minified)
 *   dists/<vendor>/<name>/<version>/<ref>.zip      dist zips (.sig, .sha256 beside them)
 *   downloads/                                     notify-batch (POST) from Composer
 *   packages/list.json, search.json                Packagist's list and search API
 *   packages/<vendor>/<name>.json, /stats.json     Packagist's package API
 *   providers/<vendor>/<name>.json                 packages that provide a name
 *   keys/registry.pub                              the public key of the dist signatures
 *   rest/...                                       the REST API (expPackageRegistryApi)
 *   graphql                                        the GraphQL API (expPackageRegistryGraphQL)
 *
 * In [Registry] Mode=api only rest/, graphql and keys/ answer; the Composer paths say 404 with a reason.
 */
class expPackageRegistryServer
{
    /**
     * Answers a request and ends it.
     * @param string $path the path below the registry (no leading slash, no query)
     */
    public static function handle( $path )
    {
        $path = ltrim( (string) $path, '/' );
        try
        {
            $response = self::route( $path, isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( $_SERVER['REQUEST_METHOD'] ) : 'GET', $_GET );
        }
        catch ( expPackageRegistryException $e )
        {
            $response = self::error( $e->getMessage(), $e->status );
        }
        self::send( $response );
    }

    /** @return array hash status, headers, body or file */
    public static function route( $path, $method, array $query )
    {
        $composerPath = preg_match( '{^(packages\.json|p2/|dists/|downloads/?$)}', $path );
        if ( $composerPath && expPackageRegistry::mode() === 'api' )
            return self::error( 'This registry serves its API only (rest/ and graphql); Composer metadata is switched off.', 404 );

        if ( $path === 'packages.json' )
            return self::json( expPackageRegistryMetadata::rootJson( expPackageRegistryAuth::requestLicense() ), 200, array( 'Cache-Control: no-cache' ) );

        if ( preg_match( '{^p2/([a-z0-9_.-]+/[a-z0-9_.-]+?)(~dev)?\.json$}', $path, $m ) )
            return self::p2( $m[1], !empty( $m[2] ) );

        if ( preg_match( '{^dists/([a-z0-9_.-]+/[a-z0-9_.-]+)/([^/]+)/([0-9a-f]{40,64})\.zip(\.sig|\.sha256)?$}', $path, $m ) )
            return self::dist( $m[1], rawurldecode( $m[2] ), $m[3], isset( $m[4] ) ? $m[4] : '' );

        if ( preg_match( '{^downloads/?$}', $path ) )
            return self::notifyBatch( $method );

        if ( $path === 'keys/registry.pub' )
        {
            $key = expPackageRegistrySigner::available() ? expPackageRegistrySigner::ensureKey() : '';
            return array( 'status' => 200, 'headers' => array( 'Content-Type: text/plain; charset=utf-8', 'X-Key-Id: ' . expPackageRegistrySigner::keyId( $key ) ), 'body' => $key . "\n" );
        }

        if ( $path === 'packages/list.json' )
            return self::json( expPackageRegistryApi::listJson( $query ) );
        if ( $path === 'search.json' )
            return self::json( expPackageRegistryApi::searchJson( $query ) );
        if ( preg_match( '{^packages/([a-z0-9_.-]+/[a-z0-9_.-]+?)(/stats)?\.json$}', $path, $m ) )
            return self::json( empty( $m[2] ) ? expPackageRegistryApi::packageJson( $m[1] ) : expPackageRegistryApi::statsJson( $m[1] ) );
        if ( preg_match( '{^providers/([a-z0-9_.-]+/[a-z0-9_.-]+?)\.json$}', $path, $m ) )
            return self::json( expPackageRegistryApi::providersJson( $m[1] ) );

        if ( $path === 'rest' || strpos( $path, 'rest/' ) === 0 )
            return self::json( expPackageRegistryApi::rest( substr( $path, 5 ), $method, $query ) );
        if ( $path === 'graphql' )
            return self::json( expPackageRegistryGraphQL::handle( $method, $query ) );

        return self::error( 'Not found.', 404 );
    }

    protected static function p2( $name, $dev )
    {
        $package = expPackageRegistryPackage::fetchByName( $name );
        if ( !$package || in_array( $package->attribute( 'state' ), array( 'disabled', 'new' ), true ) )
            return self::error( 'Package not found.', 404 );
        expPackageRegistryAuth::assertCanRead( $package );
        $file = expPackageRegistryMetadata::p2ForRequest( $package, $dev );
        $mtime = (int) filemtime( $file );
        $headers = array( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $mtime ) . ' GMT',
                          'Cache-Control: ' . ( $package->isPrivate() ? 'private, no-cache' : 'public, max-age=60' ) );
        $since = isset( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) ? strtotime( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) : false;
        if ( $since !== false && $since >= $mtime )
            return array( 'status' => 304, 'headers' => $headers, 'body' => '' );
        return array( 'status' => 200, 'headers' => array_merge( array( 'Content-Type: application/json' ), $headers ), 'file' => $file );
    }

    protected static function dist( $name, $normalized, $reference, $suffix )
    {
        $package = expPackageRegistryPackage::fetchByName( $name );
        if ( !$package || $package->attribute( 'state' ) === 'disabled' )
            return self::error( 'Package not found.', 404 );
        expPackageRegistryAuth::assertCanRead( $package );
        $version = expPackageRegistryVersion::fetchByNormalized( $package->attribute( 'id' ), $normalized );
        if ( !$version || $version->attribute( 'reference' ) !== $reference || !expPackageRegistryMetadata::published( $package, $version ) )
            return self::error( 'This version is not available.', 404 );
        $file = $version->distPath();
        if ( $file === '' || !is_file( $file ) )
            return self::error( 'The dist of this version is not built yet.', 404 );
        if ( $suffix === '.sig' || $suffix === '.sha256' )
            return array( 'status' => 200, 'headers' => array( 'Content-Type: text/plain; charset=utf-8' ),
                          'body' => ( $suffix === '.sig' ? (string) $version->attribute( 'signature' ) : $version->attribute( 'dist_sha256' ) . '  ' . basename( $file ) ) . "\n" );
        // Composer reports installs through notify-batch only when the metadata asks for it; the download is the count
        expPackageRegistryDownloads::count( $package->attribute( 'id' ), $version->attribute( 'id' ) );
        return array( 'status' => 200, 'file' => $file, 'headers' => array(
            'Content-Type: application/zip',
            'Content-Disposition: attachment; filename="' . str_replace( '/', '-', $name ) . '-' . preg_replace( '/[^A-Za-z0-9._-]/', '_', $version->attribute( 'version' ) ) . '.zip"',
            'X-Checksum-SHA256: ' . $version->attribute( 'dist_sha256' ),
            'X-Signature: ' . $version->attribute( 'signature' ),
            'Cache-Control: ' . ( $package->isPrivate() ? 'private' : 'public' ) . ', max-age=31536000, immutable',
        ) );
    }

    /** Composer's notify-batch: {"downloads": [{"name": "vendor/pkg", "version": "1.0.0.0"}, ...]} */
    protected static function notifyBatch( $method )
    {
        if ( $method !== 'POST' )
            return self::error( 'POST the downloads here.', 405 );
        $body = json_decode( (string) file_get_contents( 'php://input', false, null, 0, 1048576 ), true );
        $n = 0;
        if ( isset( $body['downloads'] ) && is_array( $body['downloads'] ) )
        {
            foreach ( array_slice( $body['downloads'], 0, 500 ) as $d )
            {
                if ( !isset( $d['name'], $d['version'] ) )
                    continue;
                $package = expPackageRegistryPackage::fetchByName( $d['name'] );
                // private packages are counted when their dist is served
                if ( !$package || $package->isPrivate() || $package->effectiveDistMode() === 'dist' )
                    continue;
                $version = expPackageRegistryVersion::fetchByNormalized( $package->attribute( 'id' ), (string) $d['version'] );
                if ( $version )
                {
                    expPackageRegistryDownloads::count( $package->attribute( 'id' ), $version->attribute( 'id' ) );
                    $n++;
                }
            }
        }
        return self::json( json_encode( array( 'status' => 'success', 'counted' => $n ) ) );
    }

    /** @return array a JSON response (the body is a JSON string or an array) */
    public static function json( $body, $status = 200, array $headers = array() )
    {
        if ( is_array( $body ) )
        {
            if ( isset( $body['_status'] ) )
            {
                $status = (int) $body['_status'];
                unset( $body['_status'] );
            }
            $body = json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        }
        return array( 'status' => $status, 'headers' => array_merge( array( 'Content-Type: application/json' ), $headers ), 'body' => $body );
    }

    public static function error( $message, $status )
    {
        $headers = array();
        if ( (int) $status === 401 )
            $headers[] = 'WWW-Authenticate: Basic realm="' . str_replace( '"', '', expPackageRegistry::name() ) . '"';
        return self::json( array( 'status' => 'error', 'message' => $message ), $status, $headers );
    }

    /** Sends a response and ends the request the kernel's way (eZExecution::cleanExit(), which Velocity needs). */
    public static function send( array $response )
    {
        // only what the request wrote so far is dropped: the output buffers themselves stay, since a persistent worker
        // (Velocity) captures the response through its own buffer
        if ( ob_get_level() > 0 )
            ob_clean();
        $texts = array( 200 => 'OK', 304 => 'Not Modified', 400 => 'Bad Request', 401 => 'Unauthorized', 403 => 'Forbidden', 404 => 'Not Found',
                        405 => 'Method Not Allowed', 409 => 'Conflict', 500 => 'Internal Server Error', 501 => 'Not Implemented' );
        $status = isset( $response['status'] ) ? (int) $response['status'] : 200;
        header( ( isset( $_SERVER['SERVER_PROTOCOL'] ) ? $_SERVER['SERVER_PROTOCOL'] : 'HTTP/1.1' ) . ' ' . $status . ' ' . ( isset( $texts[$status] ) ? $texts[$status] : '' ), true, $status );
        header( 'X-Content-Type-Options: nosniff' );
        // no shared cache in front of the site (Velocity's response cache, a front proxy) may hold a registry answer:
        // what it says depends on the license key and on the last crawl. "no-cache" alone is not enough, a cache that
        // falls back to its default lifetime keeps it; s-maxage=0 is understood by all of them. Browsers and Composer
        // still follow max-age.
        $headers = isset( $response['headers'] ) ? $response['headers'] : array();
        $cc = null;
        foreach ( $headers as $i => $h )
            if ( stripos( $h, 'Cache-Control:' ) === 0 )
                $cc = $i;
        if ( $cc === null )
            $headers[] = 'Cache-Control: no-cache, max-age=0, s-maxage=0';
        elseif ( stripos( $headers[$cc], 's-maxage' ) === false )
            $headers[$cc] .= ', s-maxage=0';
        foreach ( $headers as $h )
            header( $h );
        if ( isset( $response['file'] ) )
        {
            header( 'Content-Length: ' . filesize( $response['file'] ) );
            readfile( $response['file'] );
        }
        elseif ( isset( $response['body'] ) )
        {
            header( 'Content-Length: ' . strlen( $response['body'] ) );
            echo $response['body'];
        }
        eZExecution::cleanExit();
    }
}
