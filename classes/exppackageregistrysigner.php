<?php
/**
 * File containing the expPackageRegistrySigner class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * Ed25519 signatures of the dist zips (PHP's sodium extension). The key pair lives in <data>/keys: registry.key
 * (the secret key, mode 0600, never served) and registry.pub (served at /keys/registry.pub). The registry signs the
 * text "exp-dist-v1:<sha256 of the zip>:<package>:<version>:<reference>", so a signature cannot be moved to another
 * file or version. Clients (the App Store, git_manager) verify it with the public key before they install.
 *
 * The key id is the first 16 hex characters of the SHA-256 of the public key; a key rotation keeps the old public
 * key in keys/retired/ so older signatures can still be checked.
 */
class expPackageRegistrySigner
{
    public static function available()
    {
        return function_exists( 'sodium_crypto_sign_detached' );
    }

    protected static function keyDir()
    {
        return expPackageRegistry::dir( 'keys' );
    }

    /** Creates the key pair when there is none. @return string the public key (base64) */
    public static function ensureKey()
    {
        if ( !self::available() )
            throw new RuntimeException( 'exp_package_registry: the sodium extension is needed to sign dists' );
        $dir = self::keyDir();
        if ( !is_file( "$dir/registry.key" ) )
        {
            $pair = sodium_crypto_sign_keypair();
            $old = umask( 0077 );
            file_put_contents( "$dir/registry.key", base64_encode( sodium_crypto_sign_secretkey( $pair ) ) . "\n", LOCK_EX );
            umask( $old );
            chmod( "$dir/registry.key", 0600 );
            file_put_contents( "$dir/registry.pub", base64_encode( sodium_crypto_sign_publickey( $pair ) ) . "\n", LOCK_EX );
        }
        return trim( (string) file_get_contents( "$dir/registry.pub" ) );
    }

    /** @return string the public key (base64), '' when none was made yet */
    public static function publicKey()
    {
        $file = self::keyDir() . '/registry.pub';
        return is_file( $file ) ? trim( (string) file_get_contents( $file ) ) : '';
    }

    public static function keyId( $publicKey = null )
    {
        $publicKey = $publicKey === null ? self::publicKey() : $publicKey;
        return $publicKey === '' ? '' : substr( hash( 'sha256', base64_decode( $publicKey ) ), 0, 16 );
    }

    public static function message( $sha256, $package, $version, $reference )
    {
        return 'exp-dist-v1:' . $sha256 . ':' . strtolower( $package ) . ':' . $version . ':' . $reference;
    }

    /** @return string "ed25519:<key id>:<base64 signature>" */
    public static function sign( $sha256, $package, $version, $reference )
    {
        self::ensureKey();
        $secret = base64_decode( trim( (string) file_get_contents( self::keyDir() . '/registry.key' ) ) );
        $signature = sodium_crypto_sign_detached( self::message( $sha256, $package, $version, $reference ), $secret );
        sodium_memzero( $secret );
        return 'ed25519:' . self::keyId() . ':' . base64_encode( $signature );
    }

    /** @return bool whether a signature made by sign() is valid for the public key (base64) */
    public static function verify( $signature, $sha256, $package, $version, $reference, $publicKey = null )
    {
        $publicKey = $publicKey === null ? self::publicKey() : $publicKey;
        $parts = explode( ':', (string) $signature, 3 );
        if ( count( $parts ) !== 3 || $parts[0] !== 'ed25519' || $publicKey === '' )
            return false;
        $raw = base64_decode( $parts[2], true );
        $key = base64_decode( $publicKey, true );
        if ( $raw === false || $key === false || strlen( $raw ) !== SODIUM_CRYPTO_SIGN_BYTES || strlen( $key ) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES )
            return false;
        return sodium_crypto_sign_verify_detached( $raw, self::message( $sha256, $package, $version, $reference ), $key );
    }
}
