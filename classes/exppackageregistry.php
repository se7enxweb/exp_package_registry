<?php
/**
 * File containing the expPackageRegistry class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * The package registry (packages.exponential.earth): settings, the data directory outside the web root, package
 * submission and the hand-off of crawls, builds and scans to the job queue (expqueue) or, without it, running them
 * in the same process.
 *
 * Modes ([Registry] Mode):
 *   composer  (default) Composer v2 metadata (packages.json, p2/) and dist zips built, signed and served here
 *   metadata  Composer v2 metadata whose dists point at the VCS host (GitHub, GitLab zipballs; source otherwise);
 *             private packages are still served as zips from here, since their source is not public
 *   api       no Composer endpoints: the REST and GraphQL APIs and the web pages only
 */
class expPackageRegistry
{
    const INI = 'exppackageregistry.ini';

    public static function ini()
    {
        return eZINI::instance( self::INI );
    }

    public static function setting( $section, $name, $default = null )
    {
        $ini = self::ini();
        return $ini->hasVariable( $section, $name ) ? $ini->variable( $section, $name ) : $default;
    }

    public static function enabled( $section, $name, $default = false )
    {
        $value = self::setting( $section, $name, null );
        if ( $value === null )
            return $default;
        return in_array( strtolower( (string) $value ), array( 'enabled', 'true', '1', 'yes' ), true );
    }

    /** @return string composer, metadata or api */
    public static function mode()
    {
        $mode = strtolower( (string) self::setting( 'Registry', 'Mode', 'composer' ) );
        return in_array( $mode, array( 'composer', 'metadata', 'api' ), true ) ? $mode : 'composer';
    }

    public static function name()
    {
        return (string) self::setting( 'Registry', 'Name', 'Exponential Packages' );
    }

    /** @return string the installation's root directory */
    public static function root()
    {
        return rtrim( getcwd(), '/' );
    }

    /**
     * The data directory: git mirrors, dist zips, signing keys, the metadata cache and the CI work directories. It
     * must be outside the web root; the default is a sibling of the installation, <root>/../exp_package_registry_data.
     */
    public static function dataDir()
    {
        $dir = trim( (string) self::setting( 'Storage', 'DataDir', '' ) );
        if ( $dir === '' )
            $dir = dirname( self::root() ) . '/exp_package_registry_data';
        elseif ( $dir[0] !== '/' )
            $dir = self::root() . '/' . $dir;
        return rtrim( $dir, '/' );
    }

    /** @return string a directory below the data directory, created (mode 0750) when missing */
    public static function dir( $sub )
    {
        $dir = self::dataDir() . '/' . trim( $sub, '/' );
        if ( !is_dir( $dir ) && !@mkdir( $dir, 0750, true ) && !is_dir( $dir ) )
            throw new RuntimeException( "exp_package_registry: cannot create $dir" );
        return $dir;
    }

    /**
     * The public address of the registry, without a trailing slash: [Registry] PublicURL, else the scheme and host
     * of the request. With CleanURLs (the vhost rewrites /packages.json, /p2/ ... to registry/serve), the Composer
     * URLs are at the host's root; without, below /registry/serve.
     */
    public static function baseUrl()
    {
        $url = rtrim( (string) self::setting( 'Registry', 'PublicURL', '' ), '/' );
        if ( $url === '' )
        {
            $https = ( !empty( $_SERVER['HTTPS'] ) && $_SERVER['HTTPS'] !== 'off' )
                  || ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https' );
            $host = isset( $_SERVER['HTTP_HOST'] ) ? preg_replace( '/[^A-Za-z0-9.:\-\[\]]/', '', $_SERVER['HTTP_HOST'] ) : 'localhost';
            $url = ( $https ? 'https' : 'http' ) . '://' . $host;
        }
        return $url;
    }

    /** @return string the base of the Composer and API URLs */
    public static function composerUrl()
    {
        return self::baseUrl() . ( self::enabled( 'Registry', 'CleanURLs', true ) ? '' : '/registry/serve' );
    }

    /** @return string the host part of the registry's address, for auth.json examples */
    public static function host()
    {
        return (string) parse_url( self::baseUrl(), PHP_URL_HOST );
    }

    /**
     * Submits a package by the URL of its VCS repository: the repository is read once (the default branch's
     * composer.json gives the name), the package is created, and its first full crawl is queued.
     *
     * @param array $options visibility (public|private), credential (name of a secret or [Credential_<name>]),
     *                       sync (crawl now instead of queueing), admin (the submitter may use local repositories)
     * @return expPackageRegistryPackage
     * @throws expPackageRegistryException with a message for the submitter
     */
    public static function submit( $url, $userID, array $options = array() )
    {
        $url = trim( (string) $url );
        $visibility = isset( $options['visibility'] ) && $options['visibility'] === 'private' ? 'private' : 'public';
        $credential = isset( $options['credential'] ) ? preg_replace( '/[^A-Za-z0-9_.-]/', '', (string) $options['credential'] ) : '';
        expPackageRegistryGit::assertAllowedUrl( $url, !empty( $options['admin'] ) );
        if ( expPackageRegistryPackage::fetchByRepository( $url ) )
            throw new expPackageRegistryException( 'This repository is already in the registry.' );
        $composer = expPackageRegistryGit::peekComposerJson( $url, $credential );
        $name = isset( $composer['name'] ) ? strtolower( (string) $composer['name'] ) : '';
        if ( !expPackageRegistryPackage::validName( $name ) )
            throw new expPackageRegistryException( 'The composer.json of the default branch has no valid "name" (vendor/package, lower case).' );
        if ( expPackageRegistryPackage::fetchByName( $name ) )
            throw new expPackageRegistryException( "A package named $name exists already." );
        $reserved = (array) self::setting( 'Submission', 'ReservedVendors', array() );
        if ( in_array( substr( $name, 0, strpos( $name, '/' ) ), $reserved, true ) && empty( $options['admin'] ) )
            throw new expPackageRegistryException( 'This vendor name is reserved; ask the registry team to add the package.' );
        $package = expPackageRegistryPackage::create( $name, $url, $userID, $visibility, $credential );
        self::requestCrawl( $package, !empty( $options['sync'] ) );
        return $package;
    }

    /** @return bool whether jobs go to expqueue ([Queue] Use=auto|expqueue|inline) */
    public static function useQueue()
    {
        $use = strtolower( (string) self::setting( 'Queue', 'Use', 'auto' ) );
        if ( $use === 'inline' || $use === 'timer' )
            return false;
        $available = class_exists( 'expQueue' ) && method_exists( 'expQueue', 'installed' ) && expQueue::installed();
        return $available;
    }

    /** @return bool whether crawls wait for the scheduler's timer ([Queue] Use=timer: no job queue in the installation) */
    public static function crawlsByTimer()
    {
        return strtolower( (string) self::setting( 'Queue', 'Use', 'auto' ) ) === 'timer';
    }

    /**
     * Queues a crawl of the package, or runs it now ($sync, or no queue). With [Queue] Use=timer the request is only
     * recorded (crawl_requested) and the scheduler's next run crawls it.
     */
    public static function requestCrawl( expPackageRegistryPackage $package, $sync = false )
    {
        $package->setAttribute( 'crawl_requested', time() );
        $package->store();
        if ( !$sync && self::crawlsByTimer() )
            return null;
        if ( $sync || !self::useQueue() )
            return expPackageRegistryCrawler::crawl( $package, array( 'sync' => $sync ) );
        return expQueue::enqueue( 'registry.crawl', array( 'package_id' => (int) $package->attribute( 'id' ) ), array(
            'idempotency_key' => 'crawl:' . (int) $package->attribute( 'id' ) . ':' . (int) floor( time() / 60 ),
        ) );
    }

    /** Queues the build of a version's dist (or runs it now). */
    public static function requestBuild( expPackageRegistryVersion $version, $sync = false )
    {
        if ( $sync || !self::useQueue() )
            return expPackageRegistryDistBuilder::build( $version );
        return expQueue::enqueue( 'registry.build', array( 'version_id' => (int) $version->attribute( 'id' ) ), array(
            'idempotency_key' => 'build:' . (int) $version->attribute( 'id' ) . ':' . $version->attribute( 'reference' ),
        ) );
    }

    /** Queues the checks of a version (or runs them now), through the configured CI runner. */
    public static function requestScan( expPackageRegistryVersion $version, $sync = false )
    {
        if ( !self::enabled( 'Scan', 'Enabled', true ) )
            return null;
        if ( $sync || !self::useQueue() )
            return expPackageRegistryScanner::scan( $version );
        return expQueue::enqueue( 'registry.scan', array( 'version_id' => (int) $version->attribute( 'id' ) ), array(
            'idempotency_key' => 'scan:' . (int) $version->attribute( 'id' ) . ':' . $version->attribute( 'reference' ),
        ) );
    }

    /**
     * The scheduler (the systemd timer runs it): queues a crawl of every package whose last crawl is older than
     * [Crawler] Interval, or that asked for one, at most [Crawler] MaxPerRun per run.
     * @return int how many crawls were queued or run
     */
    public static function schedule( $sync = false )
    {
        $interval = max( 300, (int) self::setting( 'Crawler', 'Interval', 21600 ) );
        $max = max( 1, (int) self::setting( 'Crawler', 'MaxPerRun', 50 ) );
        $db = eZDB::instance();
        $due = time() - $interval;
        $rows = $db->arrayQuery( "SELECT id FROM exppkg_package WHERE state <> 'disabled' AND ( crawled < $due OR crawl_requested > crawled ) ORDER BY crawled ASC",
                                 array( 'limit' => $max, 'offset' => 0 ) );
        $n = 0;
        foreach ( (array) $rows as $row )
        {
            $row = array_change_key_case( $row, CASE_LOWER );
            $package = expPackageRegistryPackage::fetch( $row['id'] );
            if ( !$package )
                continue;
            try
            {
                // without a job queue the scheduler itself crawls (and builds and checks what changed)
                self::requestCrawl( $package, $sync || !self::useQueue() );
                $n++;
            }
            catch ( Exception $e )
            {
                eZDebug::writeWarning( 'crawl of ' . $package->attribute( 'name' ) . ': ' . $e->getMessage(), __METHOD__ );
            }
        }
        return $n;
    }

    /** @return bool whether the current user holds registry/<function> */
    public static function can( $function )
    {
        $access = eZUser::currentUser()->hasAccessTo( 'registry', $function );
        return isset( $access['accessWord'] ) && $access['accessWord'] !== 'no';
    }

    /** @return bool whether the current user may manage the package (an administrator or one of its maintainers) */
    public static function canMaintain( expPackageRegistryPackage $package )
    {
        if ( self::can( 'admin' ) )
            return true;
        $user = eZUser::currentUser();
        return $user->isRegistered() && expPackageRegistryMaintainer::isMaintainer( $package->attribute( 'id' ), $user->id() );
    }
}
