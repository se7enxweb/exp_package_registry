<?php
/**
 * File containing the expPackageRegistryClusterCiRunner class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * The cluster's CI runners (wave 3): every release is built and tested in tmpfs on the cluster nodes, on the core
 * matrix (latest Exponential; PHP 8.1 and the newest; MySQL, PostgreSQL, SQLite) and, for paid apps, the full one
 * (5 databases, PHP 7.4 to 8.5). The results come back through expPackageRegistryScanner::complete().
 *
 * This wave defines the interface only: submit() writes the request to <data>/ci/requests/<scan id>.json (what a
 * runner needs: package, version, reference, dist URL and checksum, the matrix) and leaves the scan "pending".
 * [ClusterRunner] Matrix[] and FullMatrix[] hold the matrices.
 */
class expPackageRegistryClusterCiRunner implements expPackageRegistryCiRunner
{
    public function id()
    {
        return 'cluster';
    }

    public function submit( expPackageRegistryScan $scan, expPackageRegistryPackage $package, expPackageRegistryVersion $version, $workDir )
    {
        $request = array(
            'scan' => (int) $scan->attribute( 'id' ),
            'package' => $package->attribute( 'name' ),
            'version' => $version->attribute( 'version' ),
            'reference' => $version->attribute( 'reference' ),
            'dist' => array( 'url' => expPackageRegistryMetadata::distUrl( $package, $version ), 'sha256' => $version->attribute( 'dist_sha256' ) ),
            'matrix' => array_values( (array) expPackageRegistry::setting( 'ClusterRunner', $package->isPrivate() ? 'FullMatrix' : 'Matrix', array() ) ),
            'requested' => gmdate( 'c' ),
        );
        $dir = expPackageRegistry::dir( 'ci/requests' );
        file_put_contents( $dir . '/' . (int) $scan->attribute( 'id' ) . '.json', json_encode( $request, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );
        return null;
    }
}
