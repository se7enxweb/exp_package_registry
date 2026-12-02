<?php
/**
 * File containing the expPackageRegistryApi class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * The read APIs of the registry:
 *
 * - Packagist's API, same paths and shapes (packages/list.json, search.json, packages/<name>.json, stats.json,
 *   providers), so a Packagist client works against the registry unchanged;
 * - the REST API under rest/ (version 1), with what Packagist does not have: the dist checksums and signature of
 *   every version and the results of its checks.
 *
 *   GET rest/                                    the registry: name, mode, counts, endpoints
 *   GET rest/packages?q=&type=&vendor=&page=     packages (15 a page)
 *   GET rest/packages/<vendor>/<name>            one package with its versions
 *   GET rest/packages/<vendor>/<name>/versions/<version>   one version (dist, signature, checks)
 *   GET rest/packages/<vendor>/<name>/scans      the checks of the package's versions, newest first
 *   GET rest/stats                               downloads of the whole registry
 *
 * Private packages appear only for a request whose license key opens them. Writes (submission, crawl requests)
 * go through the web pages in this wave; an API for them with personal tokens comes with exp_app_market.
 */
class expPackageRegistryApi
{
    const PER_PAGE = 15;

    /** @return bool whether the request may see the package */
    protected static function visible( expPackageRegistryPackage $package )
    {
        if ( $package->attribute( 'state' ) === 'disabled' )
            return false;
        if ( !$package->isPrivate() )
            return true;
        $license = expPackageRegistryAuth::requestLicense();
        return $license && $license->covers( $package->attribute( 'name' ) );
    }

    protected static function package( $name )
    {
        $package = expPackageRegistryPackage::fetchByName( $name );
        if ( !$package || !self::visible( $package ) )
            throw new expPackageRegistryException( 'Package not found.', 404 );
        return $package;
    }

    public static function listJson( array $query )
    {
        $conditions = array( 'state' => array( '!=', 'disabled' ) );
        if ( !empty( $query['vendor'] ) && is_string( $query['vendor'] ) )
            $conditions['vendor'] = strtolower( $query['vendor'] );
        if ( !empty( $query['type'] ) && is_string( $query['type'] ) )
            $conditions['type'] = array( expPackageRegistryPackage::typeAliases( $query['type'] ) );
        $fields = isset( $query['fields'] ) ? array_intersect( (array) $query['fields'], array( 'type', 'repository', 'abandoned' ) ) : array();
        $names = array();
        $packages = array();
        foreach ( expPackageRegistryPackage::fetchList( $conditions, 0, 0 ) as $package )
        {
            if ( !self::visible( $package ) )
                continue;
            $name = $package->attribute( 'name' );
            $names[] = $name;
            $row = array();
            foreach ( $fields as $f )
                $row[$f] = $f === 'abandoned' ? ( (int) $package->attribute( 'abandoned' ) ? ( $package->attribute( 'replacement' ) ?: true ) : false ) : $package->attribute( $f );
            $packages[$name] = $row;
        }
        return $fields ? array( 'packages' => $packages ) : array( 'packageNames' => $names );
    }

    public static function searchJson( array $query )
    {
        $q = isset( $query['q'] ) && is_string( $query['q'] ) ? mb_substr( $query['q'], 0, 200 ) : '';
        $type = isset( $query['type'] ) && is_string( $query['type'] ) ? $query['type'] : '';
        $perPage = isset( $query['per_page'] ) ? max( 1, min( 100, (int) $query['per_page'] ) ) : 15;
        $page = isset( $query['page'] ) ? max( 1, (int) $query['page'] ) : 1;
        $license = expPackageRegistryAuth::requestLicense();
        list( $list, $total ) = expPackageRegistryPackage::search( $q, ( $page - 1 ) * $perPage, $perPage, (bool) $license, $type );
        $base = expPackageRegistry::baseUrl();
        $results = array();
        foreach ( $list as $package )
        {
            if ( !self::visible( $package ) )
                continue;
            $results[] = array(
                'name' => $package->attribute( 'name' ),
                'description' => $package->attribute( 'description' ),
                'url' => $base . '/packages/' . $package->attribute( 'name' ),
                'repository' => $package->isPrivate() ? '' : $package->attribute( 'repository' ),
                'downloads' => (int) $package->attribute( 'downloads' ),
                'favers' => 0,
                'type' => $package->attribute( 'type' ),
                'abandoned' => (int) $package->attribute( 'abandoned' ) ? ( $package->attribute( 'replacement' ) ?: true ) : false,
            );
        }
        $out = array( 'results' => $results, 'total' => $total );
        if ( $page * $perPage < $total )
            $out['next'] = expPackageRegistry::composerUrl() . '/search.json?q=' . rawurlencode( $q ) . '&page=' . ( $page + 1 ) . '&per_page=' . $perPage;
        return $out;
    }

    /** Packagist's packages/<name>.json */
    public static function packageJson( $name )
    {
        $package = self::package( $name );
        $versions = array();
        foreach ( $package->versions() as $version )
            if ( expPackageRegistryMetadata::published( $package, $version ) )
                $versions[$version->attribute( 'version' )] = expPackageRegistryMetadata::versionArray( $package, $version );
        $maintainers = array();
        foreach ( expPackageRegistryMaintainer::fetchForPackage( $package->attribute( 'id' ) ) as $m )
            $maintainers[] = array( 'name' => $m->attribute( 'user_name' ) );
        return array( 'package' => array(
            'name' => $package->attribute( 'name' ),
            'description' => $package->attribute( 'description' ),
            'time' => gmdate( 'Y-m-d\TH:i:s+00:00', (int) $package->attribute( 'created' ) ),
            'maintainers' => $maintainers,
            'versions' => (object) $versions,
            'type' => $package->attribute( 'type' ),
            'repository' => $package->isPrivate() ? '' : $package->attribute( 'repository' ),
            'language' => 'PHP',
            'dependents' => 0,
            'suggesters' => 0,
            'favers' => 0,
            'github_stars' => 0,
            'abandoned' => (int) $package->attribute( 'abandoned' ) ? ( $package->attribute( 'replacement' ) ?: true ) : false,
            'downloads' => expPackageRegistryDownloads::summary( $package->attribute( 'id' ) ),
        ) );
    }

    public static function statsJson( $name )
    {
        $package = self::package( $name );
        $versions = array();
        $per = expPackageRegistryDownloads::perVersion( $package->attribute( 'id' ) );
        foreach ( $package->versions() as $version )
            $versions[] = array( 'version' => $version->attribute( 'version' ), 'downloads' => isset( $per[$version->attribute( 'id' )] ) ? $per[$version->attribute( 'id' )] : 0 );
        return array( 'downloads' => expPackageRegistryDownloads::summary( $package->attribute( 'id' ) ),
                      'daily' => expPackageRegistryDownloads::daily( $package->attribute( 'id' ), 30 ),
                      'versions' => $versions );
    }

    /** Packages whose newest version "provides" the name (and the package of that name itself). */
    public static function providersJson( $name )
    {
        $name = strtolower( $name );
        $providers = array();
        $db = eZDB::instance();
        $like = "'%" . $db->escapeString( '"' . $name . '"' ) . "%'";
        foreach ( (array) $db->arrayQuery( "SELECT DISTINCT package_id FROM exppkg_version WHERE data LIKE $like", array( 'limit' => 100, 'offset' => 0 ) ) as $row )
        {
            $row = array_change_key_case( $row, CASE_LOWER );
            $package = expPackageRegistryPackage::fetch( $row['package_id'] );
            if ( !$package || !self::visible( $package ) )
                continue;
            foreach ( $package->versions() as $version )
            {
                $c = $version->composer();
                if ( $package->attribute( 'name' ) === $name || isset( $c['provide'][$name] ) )
                {
                    $providers[] = array( 'name' => $package->attribute( 'name' ), 'description' => $package->attribute( 'description' ),
                                          'type' => $package->attribute( 'type' ), 'downloads' => (int) $package->attribute( 'downloads' ) );
                    break;
                }
            }
        }
        return array( 'providers' => $providers );
    }

    /** The REST API (rest/<path>). */
    public static function rest( $path, $method, array $query )
    {
        $path = trim( (string) $path, '/' );
        if ( $method !== 'GET' && $method !== 'HEAD' )
            throw new expPackageRegistryException( 'The REST API of this version reads only; submit packages on the web pages.', 405 );
        if ( $path === '' )
            return self::registry();
        if ( $path === 'stats' )
            return array( 'downloads' => expPackageRegistryDownloads::summary( 0 ), 'daily' => expPackageRegistryDownloads::daily( 0, 30 ) );
        if ( $path === 'packages' )
        {
            $page = isset( $query['page'] ) ? max( 1, (int) $query['page'] ) : 1;
            $license = expPackageRegistryAuth::requestLicense();
            list( $list, $total ) = expPackageRegistryPackage::search( isset( $query['q'] ) && is_string( $query['q'] ) ? $query['q'] : '',
                                                                       ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE, (bool) $license,
                                                                       isset( $query['type'] ) && is_string( $query['type'] ) ? $query['type'] : '',
                                                                       isset( $query['vendor'] ) && is_string( $query['vendor'] ) ? $query['vendor'] : '' );
            $items = array();
            foreach ( $list as $package )
                if ( self::visible( $package ) )
                    $items[] = self::packageSummary( $package );
            return array( 'total' => $total, 'page' => $page, 'per_page' => self::PER_PAGE, 'packages' => $items );
        }
        if ( preg_match( '{^packages/([a-z0-9_.-]+/[a-z0-9_.-]+)(?:/(versions)/([^/]+)|/(scans))?$}', $path, $m ) )
        {
            $package = self::package( $m[1] );
            if ( !empty( $m[4] ) )
            {
                $scans = array();
                foreach ( expPackageRegistryScan::fetchList( array( 'package_id' => (int) $package->attribute( 'id' ) ), 0, 50 ) as $scan )
                    $scans[] = self::scanArray( $scan );
                return array( 'package' => $package->attribute( 'name' ), 'scans' => $scans );
            }
            if ( !empty( $m[2] ) )
            {
                $wanted = rawurldecode( $m[3] );
                foreach ( $package->versions() as $version )
                    if ( $version->attribute( 'version' ) === $wanted || $version->attribute( 'version_normalized' ) === $wanted )
                        return self::versionDetail( $package, $version );
                throw new expPackageRegistryException( 'Version not found.', 404 );
            }
            $out = self::packageSummary( $package );
            $out['readme'] = $package->attribute( 'readme' );
            $out['maintainers'] = array();
            foreach ( expPackageRegistryMaintainer::fetchForPackage( $package->attribute( 'id' ) ) as $mt )
                $out['maintainers'][] = array( 'name' => $mt->attribute( 'user_name' ), 'role' => $mt->attribute( 'role' ) );
            $out['versions'] = array();
            foreach ( $package->versions() as $version )
                $out['versions'][] = self::versionDetail( $package, $version, false );
            return $out;
        }
        throw new expPackageRegistryException( 'Not found.', 404 );
    }

    public static function registry()
    {
        $base = expPackageRegistry::composerUrl();
        return array(
            'name' => expPackageRegistry::name(),
            'mode' => expPackageRegistry::mode(),
            'packages' => expPackageRegistryPackage::countList( array( 'visibility' => 'public', 'state' => 'ok' ) ),
            'public_key' => expPackageRegistrySigner::publicKey(),
            'key_id' => expPackageRegistrySigner::keyId(),
            'endpoints' => array(
                'composer' => expPackageRegistry::mode() === 'api' ? null : $base . '/packages.json',
                'rest' => $base . '/rest/',
                'graphql' => $base . '/graphql',
                'packagist' => array( 'list' => $base . '/packages/list.json', 'search' => $base . '/search.json', 'package' => $base . '/packages/%package%.json' ),
            ),
        );
    }

    public static function packageSummary( expPackageRegistryPackage $package )
    {
        return array(
            'name' => $package->attribute( 'name' ),
            'description' => $package->attribute( 'description' ),
            'type' => $package->attribute( 'type' ),
            'visibility' => $package->attribute( 'visibility' ),
            'repository' => $package->isPrivate() ? '' : $package->attribute( 'repository' ),
            'homepage' => $package->attribute( 'homepage' ),
            'license' => $package->attribute( 'license' ),
            'keywords' => $package->keywordList(),
            'latest' => $package->attribute( 'latest' ),
            'abandoned' => (int) $package->attribute( 'abandoned' ) ? ( $package->attribute( 'replacement' ) ?: true ) : false,
            'state' => $package->attribute( 'state' ),
            'crawled' => (int) $package->attribute( 'crawled' ) ? gmdate( 'c', (int) $package->attribute( 'crawled' ) ) : null,
            'downloads' => expPackageRegistryDownloads::summary( $package->attribute( 'id' ) ),
            'url' => expPackageRegistry::baseUrl() . '/packages/' . $package->attribute( 'name' ),
        );
    }

    public static function versionDetail( expPackageRegistryPackage $package, expPackageRegistryVersion $version, $withScan = true )
    {
        $out = array(
            'version' => $version->attribute( 'version' ),
            'version_normalized' => $version->attribute( 'version_normalized' ),
            'development' => $version->isDevelopment(),
            'reference' => $version->attribute( 'reference' ),
            'released' => (int) $version->attribute( 'released' ) ? gmdate( 'c', (int) $version->attribute( 'released' ) ) : null,
            'license' => $version->attribute( 'license' ),
            'require' => (object) $version->requires(),
            'published' => expPackageRegistryMetadata::published( $package, $version ),
            'blocked' => (bool) (int) $version->attribute( 'blocked' ),
            'scan_state' => $version->attribute( 'scan_state' ),
            'dist' => $version->attribute( 'dist_sha256' ) === '' ? null : array(
                'url' => expPackageRegistryMetadata::distUrl( $package, $version ),
                'sha1' => $version->attribute( 'dist_sha1' ),
                'sha256' => $version->attribute( 'dist_sha256' ),
                'size' => (int) $version->attribute( 'dist_size' ),
                'signature' => $version->attribute( 'signature' ),
            ),
        );
        if ( $withScan && (int) $version->attribute( 'scan_id' ) )
        {
            $scan = expPackageRegistryScan::fetch( $version->attribute( 'scan_id' ) );
            if ( $scan )
                $out['scan'] = self::scanArray( $scan );
        }
        return $out;
    }

    public static function scanArray( expPackageRegistryScan $scan )
    {
        return array(
            'id' => (int) $scan->attribute( 'id' ),
            'version' => $scan->attribute( 'version_text' ),
            'runner' => $scan->attribute( 'runner' ),
            'state' => $scan->attribute( 'state' ),
            'blocking' => (bool) (int) $scan->attribute( 'blocking' ),
            'summary' => $scan->attribute( 'summary' ),
            'finished' => (int) $scan->attribute( 'finished' ) ? gmdate( 'c', (int) $scan->attribute( 'finished' ) ) : null,
            'checks' => $scan->checks(),
        );
    }
}
