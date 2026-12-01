<?php
/**
 * File containing the expPackageRegistryMetadata class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version); the minification follows
 *          composer/metadata-minifier (MIT, Copyright (c) Jordi Boggiano), which Composer expands.
 * @package exp_package_registry
 */

/**
 * The Composer v2 metadata, the counterpart of Packagist's V2Dumper:
 *
 *   packages.json           the root: metadata-url, available-packages, notify-batch, search, list
 *   p2/<vendor>/<name>.json      the tagged versions, minified ("minified": "composer/2.0")
 *   p2/<vendor>/<name>~dev.json  the branches
 *
 * The p2 files are written to <data>/metadata/p2/ whenever a package changes (dumpPackage()) and served from there
 * with Last-Modified, so a Composer run that has them cached gets 304. Blocked versions (a failed check) are left
 * out; a private package's file has no "source" (its repository is not public) and only dists served here.
 */
class expPackageRegistryMetadata
{
    /** The array of one version as Composer reads it (Packagist's Version::toV2Array()). */
    public static function versionArray( expPackageRegistryPackage $package, expPackageRegistryVersion $version )
    {
        $data = $version->composer();
        $name = (string) $package->attribute( 'name' );
        $reference = (string) $version->attribute( 'reference' );
        $out = array( 'name' => $name );
        foreach ( array( 'description', 'keywords', 'homepage' ) as $key )
            if ( isset( $data[$key] ) )
                $out[$key] = $data[$key];
        $out['version'] = (string) $version->attribute( 'version' );
        $out['version_normalized'] = (string) $version->attribute( 'version_normalized' );
        foreach ( array( 'license', 'authors' ) as $key )
            if ( isset( $data[$key] ) )
                $out[$key] = $data[$key];
        $private = $package->isPrivate();
        $repository = (string) $package->attribute( 'repository' );
        if ( !$private )
            $out['source'] = array( 'url' => $repository, 'type' => 'git', 'reference' => $reference );
        $dist = self::dist( $package, $version );
        if ( $dist )
            $out['dist'] = $dist;
        foreach ( array( 'type', 'support', 'funding' ) as $key )
            if ( isset( $data[$key] ) )
                $out[$key] = $data[$key];
        if ( (int) $version->attribute( 'released' ) )
            $out['time'] = gmdate( 'Y-m-d\TH:i:s+00:00', (int) $version->attribute( 'released' ) );
        foreach ( array( 'autoload', 'extra', 'target-dir', 'include-path', 'bin', 'require', 'require-dev', 'conflict', 'provide',
                         'replace', 'suggest', 'autoload-dev', 'php-ext' ) as $key )
            if ( isset( $data[$key] ) )
                $out[$key] = $data[$key];
        if ( (int) $version->attribute( 'is_default' ) )
            $out['default-branch'] = true;
        if ( (int) $package->attribute( 'abandoned' ) )
            $out['abandoned'] = $package->attribute( 'replacement' ) !== '' ? (string) $package->attribute( 'replacement' ) : true;
        if ( $version->attribute( 'signature' ) !== '' && isset( $out['dist'] ) && $out['dist']['url'] === self::distUrl( $package, $version ) )
            $out['dist-signature'] = array( 'sha256' => (string) $version->attribute( 'dist_sha256' ),
                                            'signature' => (string) $version->attribute( 'signature' ),
                                            'public-key' => expPackageRegistry::composerUrl() . '/keys/registry.pub' );
        return $out;
    }

    /** @return string the URL of a version's dist zip served here */
    public static function distUrl( expPackageRegistryPackage $package, expPackageRegistryVersion $version )
    {
        return expPackageRegistry::composerUrl() . '/dists/' . $package->attribute( 'name' ) . '/'
             . rawurlencode( (string) $version->attribute( 'version_normalized' ) ) . '/' . $version->attribute( 'reference' ) . '.zip';
    }

    /** @return array|null the "dist" of a version: built here, else the VCS host's zipball (metadata mode), else none */
    public static function dist( expPackageRegistryPackage $package, expPackageRegistryVersion $version )
    {
        $reference = (string) $version->attribute( 'reference' );
        if ( $package->effectiveDistMode() === 'dist' )
        {
            if ( $version->attribute( 'dist_sha1' ) === '' )
                return null;
            return array( 'url' => self::distUrl( $package, $version ), 'type' => 'zip', 'reference' => $reference,
                          'shasum' => (string) $version->attribute( 'dist_sha1' ) );
        }
        $repository = (string) $package->attribute( 'repository' );
        if ( preg_match( '{^(?:https://|git@)github\.com[/:]([^/]+)/([^/]+?)(?:\.git)?/?$}i', $repository, $m ) )
            return array( 'url' => "https://api.github.com/repos/{$m[1]}/{$m[2]}/zipball/$reference", 'type' => 'zip', 'reference' => $reference, 'shasum' => '' );
        if ( preg_match( '{^(?:https://|git@)gitlab\.com[/:](.+?)(?:\.git)?/?$}i', $repository, $m ) )
            return array( 'url' => 'https://gitlab.com/api/v4/projects/' . rawurlencode( $m[1] ) . "/repository/archive.zip?sha=$reference", 'type' => 'zip', 'reference' => $reference, 'shasum' => '' );
        return null;
    }

    /**
     * Whether a version belongs in the metadata: not blocked by a check, and for a private package only when its
     * dist is built (Composer has no other way to get its code).
     */
    public static function published( expPackageRegistryPackage $package, expPackageRegistryVersion $version )
    {
        if ( (int) $version->attribute( 'blocked' ) )
            return false;
        if ( $package->isPrivate() && $version->attribute( 'dist_sha1' ) === '' )
            return false;
        return true;
    }

    /** composer/metadata-minifier's minify(): each version lists only what differs from the one before. */
    public static function minify( array $versions )
    {
        $minified = array();
        $last = null;
        foreach ( $versions as $version )
        {
            if ( $last === null )
            {
                $last = $version;
                $minified[] = $version;
                continue;
            }
            $diff = array();
            foreach ( $version as $key => $value )
            {
                if ( !isset( $last[$key] ) || $last[$key] !== $value )
                {
                    $diff[$key] = $value;
                    $last[$key] = $value;
                }
            }
            foreach ( $last as $key => $value )
            {
                if ( !isset( $version[$key] ) )
                {
                    $diff[$key] = '__unset';
                    unset( $last[$key] );
                }
            }
            $minified[] = $diff;
        }
        return $minified;
    }

    /** The inverse of minify() (composer/metadata-minifier's expand()), for tests and for clients of the API. */
    public static function expand( array $versions )
    {
        $expanded = array();
        $last = null;
        foreach ( $versions as $version )
        {
            if ( $last === null )
            {
                $last = $version;
                $expanded[] = $version;
                continue;
            }
            foreach ( $version as $key => $value )
            {
                if ( $value === '__unset' )
                    unset( $last[$key] );
                else
                    $last[$key] = $value;
            }
            $expanded[] = $last;
        }
        return $expanded;
    }

    /** @return string the JSON of p2/<name>.json ($dev false) or p2/<name>~dev.json ($dev true) */
    public static function p2Json( expPackageRegistryPackage $package, $dev )
    {
        $arrays = array();
        foreach ( $package->versions( (bool) $dev ) as $version )
            if ( self::published( $package, $version ) )
                $arrays[] = self::versionArray( $package, $version );
        $data = array( 'minified' => 'composer/2.0', 'packages' => array( (string) $package->attribute( 'name' ) => self::minify( $arrays ) ) );
        return json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
    }

    /** @return string the file of p2/<name>.json or ~dev.json in the metadata cache */
    public static function p2File( $name, $dev )
    {
        return expPackageRegistry::dataDir() . '/metadata/p2/' . strtolower( $name ) . ( $dev ? '~dev' : '' ) . '.json';
    }

    /**
     * Rewrites the package's two p2 files (only when their content changed, so Last-Modified stays put otherwise).
     * The URLs inside depend on [Registry] PublicURL; without it, the files are rewritten on the next request whose
     * base URL differs (see serveP2()).
     */
    public static function dumpPackage( expPackageRegistryPackage $package )
    {
        $name = (string) $package->attribute( 'name' );
        expPackageRegistry::dir( 'metadata/p2/' . substr( $name, 0, strpos( $name, '/' ) ) );
        foreach ( array( false, true ) as $dev )
        {
            $file = self::p2File( $name, $dev );
            $json = self::p2Json( $package, $dev );
            if ( !is_file( $file ) || file_get_contents( $file ) !== $json )
            {
                file_put_contents( $file . '.tmp', $json, LOCK_EX );
                rename( $file . '.tmp', $file );
            }
            file_put_contents( $file . '.base', expPackageRegistry::composerUrl() );
        }
        $package->setAttribute( 'dumped', time() );
        $package->store();
    }

    /** Rewrites the p2 files of every package. @return int how many packages */
    public static function dumpAll()
    {
        $n = 0;
        $offset = 0;
        while ( $list = expPackageRegistryPackage::fetchList( array(), $offset, 100 ) )
        {
            foreach ( $list as $package )
            {
                self::dumpPackage( $package );
                $n++;
            }
            $offset += 100;
        }
        return $n;
    }

    /** @return string the p2 file content for a request (rewritten first when it is missing or was built for another base URL) */
    public static function p2ForRequest( expPackageRegistryPackage $package, $dev )
    {
        $file = self::p2File( $package->attribute( 'name' ), $dev );
        $base = is_file( $file . '.base' ) ? trim( (string) file_get_contents( $file . '.base' ) ) : '';
        if ( !is_file( $file ) || $base !== expPackageRegistry::composerUrl() )
            self::dumpPackage( $package );
        return $file;
    }

    /**
     * packages.json. available-packages lists the public packages and the private ones the request's license key
     * opens, so Composer asks only for packages the registry has.
     */
    public static function rootJson( $key = null )
    {
        $base = expPackageRegistry::composerUrl();
        $names = array();
        $db = eZDB::instance();
        foreach ( (array) $db->arrayQuery( "SELECT name, visibility FROM exppkg_package WHERE state <> 'disabled' AND state <> 'new' ORDER BY name" ) as $row )
        {
            $row = array_change_key_case( $row, CASE_LOWER );
            if ( $row['visibility'] === 'private' && !( $key && $key->covers( $row['name'] ) ) )
                continue;
            $names[] = $row['name'];
        }
        $root = array(
            'packages' => array(),
            'metadata-url' => $base . '/p2/%package%.json',
            'available-packages' => $names,
            'notify-batch' => $base . '/downloads/',
            'search' => $base . '/search.json?q=%query%&type=%type%',
            'list' => $base . '/packages/list.json',
            'providers-api' => $base . '/providers/%package%.json',
            'exp-registry' => array(
                'name' => expPackageRegistry::name(),
                'mode' => expPackageRegistry::mode(),
                'public-key' => $base . '/keys/registry.pub',
                'api' => $base . '/rest/',
                'graphql' => $base . '/graphql',
            ),
        );
        return json_encode( $root, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
    }
}
