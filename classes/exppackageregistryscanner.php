<?php
/**
 * File containing the expPackageRegistryScanner class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * The per-release CI hook: for each new tag (after its dist is built), a scan row is created and handed to the
 * configured runner ([Scan] Runner, expPackageRegistryCiRunner). The local runner unpacks the dist zip into
 * <data>/ci/work/<scan id> and runs the checks there; a remote runner answers later through complete().
 *
 * A failed check listed in [Scan] Blocking[] blocks the release: the version is marked blocked and left out of the
 * Composer metadata, and its page shows why. An administrator can release a blocked version (release()), which is
 * recorded in the scan's results.
 */
class expPackageRegistryScanner
{
    /** @return expPackageRegistryCiRunner */
    public static function runner( $id = null )
    {
        $id = $id ?: (string) expPackageRegistry::setting( 'Scan', 'Runner', 'local' );
        $runners = (array) expPackageRegistry::setting( 'Scan', 'Runners', array() );
        $runners += array( 'local' => 'expPackageRegistryLocalCiRunner', 'cluster' => 'expPackageRegistryClusterCiRunner' );
        $class = isset( $runners[$id] ) ? $runners[$id] : 'expPackageRegistryLocalCiRunner';
        $runner = new $class();
        if ( !$runner instanceof expPackageRegistryCiRunner )
            throw new RuntimeException( "$class is not an expPackageRegistryCiRunner" );
        return $runner;
    }

    /** Runs (or hands over) the checks of a version. @return expPackageRegistryScan */
    public static function scan( expPackageRegistryVersion $version, $runnerID = null )
    {
        $package = expPackageRegistryPackage::fetch( $version->attribute( 'package_id' ) );
        if ( !$package )
            throw new expPackageRegistryException( 'The package of this version is gone.', 404 );
        $runner = self::runner( $runnerID );
        $scan = expPackageRegistryScan::create( $version, $runner->id() );
        $scan->setAttribute( 'state', 'running' );
        $scan->setAttribute( 'started', time() );
        $scan->store();
        $version->setAttribute( 'scan_id', (int) $scan->attribute( 'id' ) );
        $version->setAttribute( 'scan_state', 'running' );
        $version->store();

        $work = '';
        try
        {
            if ( $runner instanceof expPackageRegistryLocalCiRunner )
                $work = self::unpack( $package, $version, $scan );
            $result = $runner->submit( $scan, $package, $version, $work );
        }
        catch ( Exception $e )
        {
            $result = array( 'checks' => array( array( 'id' => 'runner', 'label' => 'CI runner', 'status' => 'error', 'blocking' => false,
                                                       'message' => mb_substr( $e->getMessage(), 0, 300 ), 'details' => array() ) ) );
        }
        if ( $work !== '' )
            expPackageRegistryGit::removeTree( $work );
        if ( $result === null )
        {
            $scan->setAttribute( 'state', 'pending' );
            $scan->setAttribute( 'summary', 'handed to the ' . $runner->id() . ' runner' );
            $scan->store();
            $version->setAttribute( 'scan_state', 'pending' );
            $version->store();
            return $scan;
        }
        return self::complete( $scan, $result );
    }

    /** Unpacks the version's dist (building it first if needed) into a fresh work directory ($work: a given one, e.g. in tmpfs). @return string */
    public static function unpack( expPackageRegistryPackage $package, expPackageRegistryVersion $version, expPackageRegistryScan $scan, $work = null )
    {
        if ( $version->distPath() === '' || !is_file( $version->distPath() ) )
        {
            // metadata mode: no dist is kept, the zip is built for the scan only
            $tmpZip = expPackageRegistry::dir( 'ci' ) . '/scan-' . (int) $scan->attribute( 'id' ) . '.zip';
            $dir = expPackageRegistryGit::mirrorDir( $package );
            if ( !is_dir( $dir . '/objects' ) )
                expPackageRegistryGit::fetch( $package );
            expPackageRegistryGit::archive( $dir, $version->attribute( 'reference' ), $tmpZip );
            $zipFile = $tmpZip;
        }
        else
            $zipFile = $version->distPath();
        if ( $work === null )
            $work = expPackageRegistry::dir( 'ci/work/' . (int) $scan->attribute( 'id' ) );
        elseif ( !is_dir( $work ) && !@mkdir( $work, 0700, true ) )
            throw new RuntimeException( 'cannot create the work directory' );
        $zip = new ZipArchive();
        if ( $zip->open( $zipFile ) !== true )
            throw new RuntimeException( 'the dist zip could not be opened' );
        // refuse entries that would leave the work directory
        for ( $i = 0; $i < $zip->numFiles; $i++ )
        {
            $name = (string) $zip->getNameIndex( $i );
            if ( $name === '' || $name[0] === '/' || strpos( $name, '..' ) !== false )
            {
                $zip->close();
                throw new RuntimeException( 'the dist zip has an unsafe entry: ' . mb_substr( $name, 0, 80 ) );
            }
        }
        $zip->extractTo( $work );
        $zip->close();
        if ( isset( $tmpZip ) )
            @unlink( $tmpZip );
        return $work;
    }

    /** Stores a runner's result, sets the scan's and the version's state, and blocks the release when a blocking check failed. */
    public static function complete( expPackageRegistryScan $scan, array $result )
    {
        $blockingIDs = (array) expPackageRegistry::setting( 'Scan', 'Blocking', array() );
        $failed = 0;
        $blocking = 0;
        $errors = 0;
        $checks = isset( $result['checks'] ) ? (array) $result['checks'] : array();
        foreach ( $checks as $n => $check )
        {
            $isBlocking = in_array( $check['id'], $blockingIDs, true );
            $checks[$n]['blocking'] = $isBlocking && $check['status'] === 'failed';
            if ( $check['status'] === 'failed' )
            {
                $failed++;
                if ( $isBlocking )
                    $blocking++;
            }
            if ( $check['status'] === 'error' )
                $errors++;
        }
        $result['checks'] = $checks;
        $state = $failed ? 'failed' : ( $errors ? 'error' : 'passed' );
        $passed = count( array_filter( $checks, function ( $c ) { return $c['status'] === 'passed'; } ) );
        $summary = sprintf( '%d of %d checks passed', $passed, count( $checks ) )
                 . ( $failed ? sprintf( ', %d failed', $failed ) : '' )
                 . ( $blocking ? sprintf( ' (%d blocking: the release is held back)', $blocking ) : '' )
                 . ( $errors ? sprintf( ', %d could not run', $errors ) : '' );
        $scan->setAttribute( 'state', $state );
        $scan->setAttribute( 'blocking', $blocking ? 1 : 0 );
        $scan->setAttribute( 'summary', mb_substr( $summary, 0, 500 ) );
        $scan->setAttribute( 'results', json_encode( $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
        $scan->setAttribute( 'finished', time() );
        $scan->store();
        $version = expPackageRegistryVersion::fetch( $scan->attribute( 'version_id' ) );
        if ( $version && (int) $version->attribute( 'scan_id' ) === (int) $scan->attribute( 'id' ) )
        {
            $version->setAttribute( 'scan_state', $state );
            $version->setAttribute( 'blocked', $blocking && expPackageRegistry::enabled( 'Scan', 'BlockReleases', true ) ? 1 : 0 );
            $version->setAttribute( 'modified', time() );
            $version->store();
            $package = expPackageRegistryPackage::fetch( $version->attribute( 'package_id' ) );
            if ( $package )
            {
                $package->setAttribute( 'latest', expPackageRegistryCrawler::latestStable( $package ) );
                $package->store();
                expPackageRegistryMetadata::dumpPackage( $package );
            }
        }
        return $scan;
    }

    /** An administrator releases a blocked version (recorded in the scan's results). */
    public static function release( expPackageRegistryVersion $version, $userID, $reason )
    {
        $version->setAttribute( 'blocked', 0 );
        $version->store();
        $scan = expPackageRegistryScan::fetch( $version->attribute( 'scan_id' ) );
        if ( $scan )
        {
            $results = json_decode( (string) $scan->attribute( 'results' ), true ) ?: array();
            $results['released'] = array( 'user_id' => (int) $userID, 'time' => gmdate( 'c' ), 'reason' => mb_substr( (string) $reason, 0, 300 ) );
            $scan->setAttribute( 'results', json_encode( $results, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
            $scan->store();
        }
        $package = expPackageRegistryPackage::fetch( $version->attribute( 'package_id' ) );
        if ( $package )
            expPackageRegistryMetadata::dumpPackage( $package );
    }
}
