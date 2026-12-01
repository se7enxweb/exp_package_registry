<?php
/**
 * File containing the expPackageRegistryDistBuilder class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * Builds the dist zip of a version from the package's mirror (git archive of the version's commit) into
 * <data>/dists/<vendor>/<name>/<normalized version>-<reference>.zip, outside the web root, with its SHA-1 (what
 * Composer checks, "shasum"), its SHA-256 and an Ed25519 signature (expPackageRegistrySigner). A zip is built once
 * per reference: a rebuild of the same reference keeps the published file. A tag's build is followed by its checks.
 */
class expPackageRegistryDistBuilder
{
    /** @return array hash file, sha1, sha256, size, signature */
    public static function build( expPackageRegistryVersion $version )
    {
        $package = expPackageRegistryPackage::fetch( $version->attribute( 'package_id' ) );
        if ( !$package )
            throw new expPackageRegistryException( 'The package of this version is gone.', 404 );
        $reference = (string) $version->attribute( 'reference' );
        if ( !preg_match( '/^[0-9a-f]{40,64}$/', $reference ) )
            throw new expPackageRegistryException( 'The version has no commit reference.' );
        $name = (string) $package->attribute( 'name' );
        $relative = 'dists/' . $name . '/' . self::fileName( $version );
        $file = expPackageRegistry::dataDir() . '/' . $relative;
        if ( (string) $version->attribute( 'dist_file' ) === $relative && is_file( $file ) && $version->attribute( 'dist_sha256' ) !== '' )
            return self::info( $version );
        expPackageRegistry::dir( dirname( $relative ) );
        $dir = expPackageRegistryGit::mirrorDir( $package );
        if ( !is_dir( $dir . '/objects' ) )
            expPackageRegistryGit::fetch( $package );
        $tmp = $file . '.part-' . getmypid();
        expPackageRegistryGit::archive( $dir, $reference, $tmp );
        if ( !is_file( $tmp ) || filesize( $tmp ) === 0 )
            throw new expPackageRegistryException( 'The dist zip is empty.' );
        rename( $tmp, $file );
        $sha1 = sha1_file( $file );
        $sha256 = hash_file( 'sha256', $file );
        $signature = '';
        if ( expPackageRegistry::enabled( 'Registry', 'SignDists', true ) && expPackageRegistrySigner::available() )
            $signature = expPackageRegistrySigner::sign( $sha256, $name, $version->attribute( 'version' ), $reference );
        file_put_contents( $file . '.sha256', $sha256 . '  ' . basename( $file ) . "\n" );
        if ( $signature !== '' )
            file_put_contents( $file . '.sig', $signature . "\n" );
        $version->setAttribute( 'dist_file', $relative );
        $version->setAttribute( 'dist_sha1', $sha1 );
        $version->setAttribute( 'dist_sha256', $sha256 );
        $version->setAttribute( 'dist_size', (int) filesize( $file ) );
        $version->setAttribute( 'signature', $signature );
        $version->setAttribute( 'built', time() );
        $version->setAttribute( 'modified', time() );
        $version->store();
        expPackageRegistryMetadata::dumpPackage( $package );
        if ( !$version->isDevelopment() )
            expPackageRegistry::requestScan( $version, !expPackageRegistry::useQueue() );
        return self::info( $version );
    }

    public static function fileName( expPackageRegistryVersion $version )
    {
        $normalized = preg_replace( '/[^A-Za-z0-9._-]/', '_', (string) $version->attribute( 'version_normalized' ) );
        return $normalized . '-' . substr( (string) $version->attribute( 'reference' ), 0, 40 ) . '.zip';
    }

    public static function info( expPackageRegistryVersion $version )
    {
        return array(
            'file' => $version->attribute( 'dist_file' ),
            'sha1' => $version->attribute( 'dist_sha1' ),
            'sha256' => $version->attribute( 'dist_sha256' ),
            'size' => (int) $version->attribute( 'dist_size' ),
            'signature' => $version->attribute( 'signature' ),
        );
    }
}
