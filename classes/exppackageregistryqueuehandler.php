<?php
/**
 * File containing the expPackageRegistryQueueHandler class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * The registry's job types of extension/expqueue (settings/expqueue.ini.append.php):
 *
 *   registry.crawl  {package_id}  fetch and read one package's repository (expPackageRegistryCrawler)
 *   registry.build  {version_id}  build, checksum and sign one version's dist zip
 *   registry.scan   {version_id}  run the checks of one release through the configured CI runner
 *
 * Each job carries ids only. A repository that cannot be read is retried with backoff (network, rate limits);
 * a package or version that is gone ends the job for good. Loaded only when expqueue is active.
 */
class expPackageRegistryQueueHandler extends expQueueHandlerBase
{
    public function validate( array $payload )
    {
        if ( isset( $payload['package_id'] ) && (int) $payload['package_id'] > 0 )
            return null;
        if ( isset( $payload['version_id'] ) && (int) $payload['version_id'] > 0 )
            return null;
        return 'package_id or version_id';
    }

    public function describe( expQueueJob $job )
    {
        $payload = $job->payloadArray();
        if ( isset( $payload['package_id'] ) )
        {
            $package = expPackageRegistryPackage::fetch( $payload['package_id'] );
            return 'Registry: crawl ' . ( $package ? $package->attribute( 'name' ) : '#' . (int) $payload['package_id'] );
        }
        $version = expPackageRegistryVersion::fetch( isset( $payload['version_id'] ) ? $payload['version_id'] : 0 );
        $package = $version ? expPackageRegistryPackage::fetch( $version->attribute( 'package_id' ) ) : null;
        $what = $package ? $package->attribute( 'name' ) . ' ' . $version->attribute( 'version' ) : 'version #' . (int) ( isset( $payload['version_id'] ) ? $payload['version_id'] : 0 );
        return 'Registry: ' . ( $job->attribute( 'type' ) === 'registry.scan' ? 'checks of ' : 'dist of ' ) . $what;
    }

    public function run( expQueueJob $job, expQueueContext $context )
    {
        $payload = $job->payloadArray();
        $type = (string) $job->attribute( 'type' );
        if ( $type === 'registry.crawl' )
        {
            $package = expPackageRegistryPackage::fetch( $payload['package_id'] );
            if ( !$package )
                throw new expQueuePermanentException( 'the package is gone', 'not_found' );
            try
            {
                $report = expPackageRegistryCrawler::crawl( $package, array( 'log' => function ( $line ) use ( $context ) { $context->log( $line ); } ) );
            }
            catch ( expPackageRegistryException $e )
            {
                throw new expQueueRetryableException( $e->getMessage(), 600, 'crawl' );
            }
            return array( 'added' => count( $report['added'] ), 'updated' => count( $report['updated'] ), 'removed' => count( $report['removed'] ),
                          'skipped' => count( $report['skipped'] ), 'warnings' => $report['warnings'] );
        }
        $version = expPackageRegistryVersion::fetch( isset( $payload['version_id'] ) ? $payload['version_id'] : 0 );
        if ( !$version )
            throw new expQueuePermanentException( 'the version is gone', 'not_found' );
        if ( $type === 'registry.build' )
            return expPackageRegistryDistBuilder::build( $version );
        if ( $type === 'registry.scan' )
        {
            $scan = expPackageRegistryScanner::scan( $version );
            return array( 'scan' => (int) $scan->attribute( 'id' ), 'state' => $scan->attribute( 'state' ), 'summary' => $scan->attribute( 'summary' ) );
        }
        throw new expQueuePermanentException( "unknown job type $type", 'unknown' );
    }
}
