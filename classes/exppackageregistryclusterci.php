<?php
/**
 * File containing the expPackageRegistryClusterCi class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * The cluster's CI runner (spec follow-ups 16, 17): it takes the requests expPackageRegistryClusterCiRunner wrote
 * (<data>/ci/requests/<scan id>.json), unpacks each release in tmpfs ([ClusterRunner] WorkDir, never below
 * MinFreeGB free), runs the registry's checks there, then every cell of the request's matrix:
 * - php: the release's PHP files linted with that PHP ([ClusterRunner] PhpBinaries[<version>]), and the release's
 *   composer.json "php" requirement checked against that version;
 * - exponential: the release's requirement of the kernel ([ClusterRunner] KernelPackages[]) against that version;
 * - database: the release's own schema (sql/<engine>/schema.sql) created in a throwaway database: SQLite in memory;
 *   another engine needs a throwaway test server ([ClusterRunner] DatabaseDSN[<engine>], PDO DSN, user and password
 *   from the secret store) and is reported "skipped" without one, never as passed; each cell gets a database
 *   (MySQL/MariaDB) or schema (PostgreSQL) ci_<random> of its own, dropped after it. A release without a schema of
 *   its own passes the database part.
 * The result (checks plus the matrix rows) goes to expPackageRegistryScanner::complete(), so the package page shows
 * it; the request moves to ci/done. ext:exp_package_registry:ci runs it (a timer at nice 19, idle I/O).
 */
class expPackageRegistryClusterCi
{
    /** @var callable|null output of the command */
    public $say = null;

    protected function say( $text )
    {
        if ( $this->say )
            call_user_func( $this->say, $text );
    }

    /** Runs up to [ClusterRunner] MaxPerRun pending requests. @return int how many failed to run */
    public function run( $only = 0 )
    {
        $dir = expPackageRegistry::dir( 'ci/requests' );
        $files = glob( $dir . '/*.json' ) ?: array();
        usort( $files, function ( $a, $b ) { return filemtime( $a ) - filemtime( $b ); } );
        $max = max( 1, (int) expPackageRegistry::setting( 'ClusterRunner', 'MaxPerRun', 1 ) );
        $failed = 0;
        $done = 0;
        foreach ( $files as $file )
        {
            $request = json_decode( (string) file_get_contents( $file ), true );
            if ( !is_array( $request ) || empty( $request['scan'] ) || ( $only && (int) $request['scan'] !== (int) $only ) )
                continue;
            if ( $done >= $max )
                break;
            $done++;
            try
            {
                $this->runOne( $request );
                rename( $file, expPackageRegistry::dir( 'ci/done' ) . '/' . basename( $file ) );
            }
            catch ( Exception $e )
            {
                $failed++;
                $this->say( 'FAIL scan ' . (int) $request['scan'] . ': ' . $e->getMessage() );
            }
        }
        if ( !$done )
            $this->say( 'PASS nothing to run' );
        return $failed;
    }

    protected function runOne( array $request )
    {
        $scan = expPackageRegistryScan::fetch( (int) $request['scan'] );
        if ( !$scan )
            throw new RuntimeException( 'no such scan' );
        $version = expPackageRegistryVersion::fetch( $scan->attribute( 'version_id' ) );
        $package = $version ? expPackageRegistryPackage::fetch( $version->attribute( 'package_id' ) ) : null;
        if ( !$version || !$package )
            throw new RuntimeException( 'the version or package of the scan is gone' );
        $base = self::workBase( rtrim( (string) expPackageRegistry::setting( 'ClusterRunner', 'WorkDir', '/dev/shm/exp-registry-ci' ), '/' ),
                                expPackageRegistry::dataDir() );
        if ( !is_dir( $base ) && !@mkdir( $base, 0700, true ) )
            throw new RuntimeException( "cannot create $base" );
        $free = @disk_free_space( $base );
        $minFree = (float) expPackageRegistry::setting( 'ClusterRunner', 'MinFreeGB', 15 ) * 1073741824;
        if ( $free !== false && $free < $minFree )
            throw new RuntimeException( sprintf( 'only %.1f GB free in %s (MinFreeGB): waiting', $free / 1073741824, $base ) );
        $work = expPackageRegistryScanner::unpack( $package, $version, $scan, $base . '/' . (int) $scan->attribute( 'id' ) );
        $this->say( 'scan ' . (int) $scan->attribute( 'id' ) . ': ' . $package->attribute( 'name' ) . ' ' . $version->attribute( 'version' ) . " in $work" );
        try
        {
            $local = new expPackageRegistryLocalCiRunner();
            $result = $local->submit( $scan, $package, $version, $work );
            $result['matrix'] = $this->matrix( $work, isset( $request['matrix'] ) ? (array) $request['matrix'] : array() );
            $result['runner'] = 'cluster';
            $failedCells = count( array_filter( $result['matrix'], function ( $c ) { return $c['status'] === 'failed'; } ) );
            $result['checks'][] = array( 'id' => 'matrix', 'label' => 'Compatibility matrix', 'blocking' => false, 'details' => array(),
                                         'status' => $failedCells ? 'failed' : 'passed', 'seconds' => 0,
                                         'message' => sprintf( '%d cells: %d passed, %d failed, %d skipped', count( $result['matrix'] ),
                                             count( array_filter( $result['matrix'], function ( $c ) { return $c['status'] === 'passed'; } ) ), $failedCells,
                                             count( array_filter( $result['matrix'], function ( $c ) { return $c['status'] === 'skipped'; } ) ) ) );
        }
        finally
        {
            expPackageRegistryGit::removeTree( $work );
        }
        $scan = expPackageRegistryScanner::complete( $scan, $result );
        $this->say( 'PASS scan ' . (int) $scan->attribute( 'id' ) . ': ' . $scan->attribute( 'state' ) . ' - ' . $scan->attribute( 'summary' ) );
        return $scan;
    }

    /** @return array the matrix rows: exponential, php, database, status, notes */
    public function matrix( $work, array $lines )
    {
        $composer = json_decode( (string) @file_get_contents( $work . '/composer.json' ), true );
        $require = is_array( $composer ) && isset( $composer['require'] ) ? array_change_key_case( (array) $composer['require'], CASE_LOWER ) : array();
        $phpVersions = array_values( (array) expPackageRegistry::setting( 'ClusterRunner', 'PhpVersions', array( '7.4', '8.0', '8.1', '8.2', '8.3', '8.4', '8.5' ) ) );
        $lint = array();
        $schema = array();
        $rows = array();
        foreach ( expPackageRegistryMatrix::cells( $lines, $phpVersions ) as $cell )
        {
            $parts = array( $this->partPhp( $work, $cell['php'], $require, $lint ), $this->partKernel( $cell['exponential'], $require ) );
            if ( !isset( $schema[$cell['database']] ) )
                $schema[$cell['database']] = $this->partDatabase( $work, $cell['database'] );
            $parts[] = $schema[$cell['database']];
            $rows[] = $cell + array( 'status' => expPackageRegistryMatrix::cellStatus( $parts ),
                                     'notes' => implode( '; ', array_map( function ( $p ) { return $p['note']; }, $parts ) ) );
        }
        return $rows;
    }

    protected function partPhp( $work, $phpVersion, array $require, array &$lint )
    {
        if ( isset( $require['php'] ) && expPackageRegistryMatrix::satisfies( $phpVersion, $require['php'] ) === false )
            return array( 'status' => 'skipped', 'note' => "not supported: composer.json requires php {$require['php']}" );
        if ( !isset( $lint[$phpVersion] ) )
        {
            $binaries = (array) expPackageRegistry::setting( 'ClusterRunner', 'PhpBinaries', array() );
            $binary = isset( $binaries[$phpVersion] ) ? (string) $binaries[$phpVersion] : '';
            if ( $binary === '' || !is_executable( $binary ) )
                $lint[$phpVersion] = array( 'status' => 'skipped', 'note' => "no PHP $phpVersion on this runner" );
            else
            {
                $errors = 0;
                $count = 0;
                $it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $work, FilesystemIterator::SKIP_DOTS ) );
                foreach ( $it as $file )
                {
                    $path = $file->getPathname();
                    if ( $file->isLink() || !preg_match( '/\.(php|phtml|inc)$/i', $path ) || preg_match( '#/(vendor|node_modules)/#', $path ) )
                        continue;
                    if ( ++$count > 3000 )
                        break;
                    list( $code ) = expPackageRegistryLocalCiRunner::exec( array( 'nice', '-n', '4', $binary, '-n', '-l', $path ), $work, 30 );
                    if ( $code !== 0 )
                        $errors++;
                }
                $lint[$phpVersion] = $errors ? array( 'status' => 'failed', 'note' => "PHP $phpVersion: $errors files with syntax errors" )
                                             : array( 'status' => 'passed', 'note' => "PHP $phpVersion: $count files lint clean" );
            }
        }
        return $lint[$phpVersion];
    }

    protected function partKernel( $exponential, array $require )
    {
        foreach ( (array) expPackageRegistry::setting( 'ClusterRunner', 'KernelPackages', array( 'se7enxweb/exponential' ) ) as $name )
        {
            $name = strtolower( (string) $name );
            if ( isset( $require[$name] ) )
            {
                $ok = expPackageRegistryMatrix::satisfies( $exponential, $require[$name] );
                if ( $ok === false )
                    return array( 'status' => 'skipped', 'note' => "not supported: requires $name {$require[$name]}, not $exponential" );
                return array( 'status' => 'passed', 'note' => "$name {$require[$name]} allows $exponential" . ( $ok === null ? ' (constraint not read)' : '' ) );
            }
        }
        return array( 'status' => 'passed', 'note' => "no kernel requirement: any Exponential $exponential" );
    }

    protected function partDatabase( $work, $engine )
    {
        $file = $work . '/sql/' . $engine . '/schema.sql';
        if ( $engine === 'mongodb' )
            $file = $work . '/sql/mongodb/schema.json';
        if ( !is_file( $file ) )
            return array( 'status' => 'passed', 'note' => "$engine: no schema of its own" );
        if ( $engine === 'mongodb' )
            return is_array( json_decode( (string) file_get_contents( $file ), true ) )
                ? array( 'status' => 'skipped', 'note' => 'mongodb: schema.json reads; no test server' )
                : array( 'status' => 'failed', 'note' => 'mongodb: schema.json is not JSON' );
        $sql = (string) file_get_contents( $file );
        if ( $engine === 'sqlite' )
        {
            if ( !class_exists( 'PDO' ) || !in_array( 'sqlite', PDO::getAvailableDrivers(), true ) )
                return array( 'status' => 'skipped', 'note' => 'sqlite: no PDO SQLite here' );
            $pdo = new PDO( 'sqlite::memory:' );
            return $this->applySchema( $pdo, $sql, 'sqlite' );
        }
        $dsns = (array) expPackageRegistry::setting( 'ClusterRunner', 'DatabaseDSN', array() );
        if ( empty( $dsns[$engine] ) )
            return array( 'status' => 'skipped', 'note' => "$engine: no throwaway test server ([ClusterRunner] DatabaseDSN[$engine])" );
        $secret = (string) expPackageRegistry::setting( 'ClusterRunner', 'DatabaseSecret', 'registry_ci_database' );
        $credentials = class_exists( 'expSecrets' ) ? (array) json_decode( (string) expSecrets::get( $secret . '_' . $engine ), true ) : array();
        try
        {
            $pdo = new PDO( (string) $dsns[$engine], $credentials['user'] ?? null, $credentials['password'] ?? null, array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION ) );
        }
        catch ( PDOException $e )
        {
            return array( 'status' => 'error', 'note' => "$engine: the test server did not answer" );
        }
        try
        {
            $scope = $this->openScope( $pdo );
        }
        catch ( PDOException $e )
        {
            return array( 'status' => 'error', 'note' => "$engine: no throwaway database on the test server: " . mb_substr( $e->getMessage(), 0, 120 ) );
        }
        try
        {
            return $this->applySchema( $pdo, $sql, $engine, true );
        }
        finally
        {
            $this->closeScope( $pdo, $scope );
        }
    }

    /**
     * A database of its own for one cell, so a schema never meets the tables of another release, an earlier run or a
     * runner working at the same time: on MySQL/MariaDB a database ci_<random> (DDL commits at once there, so the
     * transaction cannot undo it; the test user needs CREATE and DROP on `ci\_%`), on PostgreSQL a schema ci_<random>
     * on the search path. Other drivers use the connection as it is.
     *
     * @return array|null array( driver, name ), for closeScope()
     */
    protected function openScope( PDO $pdo )
    {
        $driver = $pdo->getAttribute( PDO::ATTR_DRIVER_NAME );
        $name = self::scopeName();
        if ( $driver === 'mysql' )
        {
            $pdo->exec( 'CREATE DATABASE `' . $name . '`' );
            $pdo->exec( 'USE `' . $name . '`' );
            return array( $driver, $name );
        }
        if ( $driver === 'pgsql' )
        {
            $pdo->exec( 'CREATE SCHEMA ' . $name );
            $pdo->exec( 'SET search_path TO ' . $name );
            return array( $driver, $name );
        }
        return null;
    }

    /** Drops what openScope() made; a failure there is not the release's: it is left to the server's next cleanup. */
    protected function closeScope( PDO $pdo, $scope )
    {
        if ( !is_array( $scope ) )
            return;
        try
        {
            if ( $pdo->inTransaction() )
                $pdo->rollBack();
            if ( $scope[0] === 'mysql' )
                $pdo->exec( 'DROP DATABASE IF EXISTS `' . $scope[1] . '`' );
            elseif ( $scope[0] === 'pgsql' )
                $pdo->exec( 'DROP SCHEMA IF EXISTS ' . $scope[1] . ' CASCADE' );
        }
        catch ( PDOException $e )
        {
        }
    }

    /**
     * The work folder of this registry beside WorkDir (<WorkDir>-<uid>-<hash>): one per registry (its data directory)
     * and system user, so two registries on one runner never share a scan id's folder, and a folder another user made
     * never blocks this one.
     */
    public static function workBase( $workDir, $dataDir )
    {
        $user = function_exists( 'posix_geteuid' ) ? (string) posix_geteuid() : (string) getmyuid();
        return $workDir . '-' . $user . '-' . substr( sha1( (string) $dataDir ), 0, 12 );
    }

    /** ci_ and 12 hex digits: a valid unquoted name on every engine */
    public static function scopeName()
    {
        return 'ci_' . bin2hex( random_bytes( 6 ) );
    }

    /** Creates the schema in a throwaway database; on a server, in a transaction that is rolled back where it can. */
    protected function applySchema( PDO $pdo, $sql, $engine, $server = false )
    {
        $pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
        $statements = array_filter( array_map( 'trim', preg_split( '/;\s*\n/', preg_replace( '/^\s*--.*$/m', '', $sql ) ) ), 'strlen' );
        $n = 0;
        try
        {
            if ( $server )
                $pdo->beginTransaction();
            foreach ( $statements as $statement )
            {
                $pdo->exec( $statement );
                $n++;
            }
            if ( $server && $pdo->inTransaction() )
                $pdo->rollBack();
            return array( 'status' => 'passed', 'note' => "$engine: $n schema statements ran" );
        }
        catch ( PDOException $e )
        {
            if ( $server && $pdo->inTransaction() )
                $pdo->rollBack();
            return array( 'status' => 'failed', 'note' => "$engine: statement " . ( $n + 1 ) . ' failed: ' . mb_substr( $e->getMessage(), 0, 160 ) );
        }
    }
}
