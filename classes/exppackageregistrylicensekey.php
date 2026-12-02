<?php
/**
 * File containing the expPackageRegistryLicenseKey class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * A license key (table exppkg_license_key): what a buyer puts into Composer's auth.json to install private packages
 * from the registry, as http-basic (any user name, the key as password) or as a bearer token:
 *
 *   composer config http-basic.packages.exponential.earth <account> <key>
 *   composer config bearer.packages.exponential.earth <key>
 *
 * Only the SHA-256 of the key is stored (key_hash) with its first characters for display (key_prefix); the key itself
 * is shown once, when it is created. scope lists the packages the key opens, comma-separated, each a package name or
 * a vendor pattern ("vendor/*"); "*" opens every private package. A key expires (expires, 0: never) and can be
 * revoked; every use is counted (uses, last_used). In wave 3 exp_app_market creates the keys of purchases here.
 */
class expPackageRegistryLicenseKey extends expPackageRegistryObject
{
    const KEY_PREFIX = 'exp_';

    public static function definition()
    {
        return array(
            'fields' => self::fieldsOf( 'exppkg_license_key' ),
            'keys' => array( 'id' ),
            'increment_key' => 'id',
            'class_name' => 'expPackageRegistryLicenseKey',
            'sort' => array( 'id' => 'desc' ),
            'name' => 'exppkg_license_key',
            'function_attributes' => array(
                'scope_list' => 'scopeList',
                'status' => 'status',
            ),
        );
    }

    public static function hash( $key )
    {
        return hash( 'sha256', (string) $key );
    }

    /**
     * Creates a key; returns array( key object, the key in clear text, shown once ).
     * @param string[] $scope package names or vendor/* patterns
     */
    public static function create( array $scope, $label = '', $userID = 0, $expires = 0 )
    {
        $key = self::KEY_PREFIX . rtrim( strtr( base64_encode( random_bytes( 30 ) ), '+/', '-_' ), '=' );
        $scope = array_values( array_filter( array_map( function ( $s ) { return strtolower( trim( (string) $s ) ); }, $scope ), 'strlen' ) );
        $row = new expPackageRegistryLicenseKey( array(
            'key_hash' => self::hash( $key ),
            'key_prefix' => substr( $key, 0, 10 ),
            'label' => mb_substr( (string) $label, 0, 255 ),
            'user_id' => (int) $userID,
            'scope' => implode( ',', $scope ),
            'expires' => (int) $expires,
            'revoked' => 0,
            'created' => time(),
            'last_used' => 0,
            'uses' => 0,
        ) );
        $row->store();
        return array( $row, $key );
    }

    /** @return expPackageRegistryLicenseKey|null the key whose clear text is given, whatever its state */
    public static function fetchByKey( $key )
    {
        $key = trim( (string) $key );
        if ( $key === '' || strlen( $key ) > 200 )
            return null;
        return eZPersistentObject::fetchObject( self::definition(), null, array( 'key_hash' => self::hash( $key ) ), true );
    }

    /** @return expPackageRegistryLicenseKey|null */
    public static function fetch( $id )
    {
        return eZPersistentObject::fetchObject( self::definition(), null, array( 'id' => (int) $id ), true );
    }

    /** @return expPackageRegistryLicenseKey[] */
    public static function fetchList( $offset = 0, $limit = 100 )
    {
        return (array) eZPersistentObject::fetchObjectList( self::definition(), null, null, array( 'id' => 'desc' ),
                                                            array( 'offset' => (int) $offset, 'length' => (int) $limit ), true );
    }

    /**
     * The keys that open a package (exactly, by vendor/* or *), newest first: the seller side of the package page.
     * @return expPackageRegistryLicenseKey[]
     */
    public static function fetchCovering( $packageName, $limit = 500 )
    {
        $out = array();
        foreach ( self::fetchList( 0, 5000 ) as $key )
        {
            if ( $key->covers( $packageName ) && count( $out ) < (int) $limit )
                $out[] = $key;
        }
        return $out;
    }

    /** @return array active, expired and revoked: how many of the keys are in each state, and their uses */
    public static function counts( array $keys )
    {
        $out = array( 'active' => 0, 'expired' => 0, 'revoked' => 0, 'uses' => 0 );
        foreach ( $keys as $key )
        {
            $out[$key->status()]++;
            $out['uses'] += (int) $key->attribute( 'uses' );
        }
        return $out;
    }

    /** @return string[] */
    public function scopeList()
    {
        return array_values( array_filter( array_map( 'trim', explode( ',', (string) $this->attribute( 'scope' ) ) ), 'strlen' ) );
    }

    /** @return string active, expired or revoked */
    public function status()
    {
        if ( (int) $this->attribute( 'revoked' ) )
            return 'revoked';
        $expires = (int) $this->attribute( 'expires' );
        if ( $expires && $expires < time() )
            return 'expired';
        return 'active';
    }

    public function isActive()
    {
        return $this->status() === 'active';
    }

    /** @return bool whether the key opens the package */
    public function covers( $packageName )
    {
        $packageName = strtolower( (string) $packageName );
        foreach ( $this->scopeList() as $pattern )
        {
            if ( $pattern === '*' || $pattern === $packageName )
                return true;
            if ( substr( $pattern, -2 ) === '/*' && strpos( $packageName, substr( $pattern, 0, -1 ) ) === 0 )
                return true;
        }
        return false;
    }

    /** Counts a use (at most one write a minute per key, so a Composer run with many files stays cheap). */
    public function touch()
    {
        if ( time() - (int) $this->attribute( 'last_used' ) < 60 )
            return;
        $id = (int) $this->attribute( 'id' );
        eZDB::instance()->query( 'UPDATE exppkg_license_key SET uses = uses + 1, last_used = ' . time() . " WHERE id = $id" );
    }

    public function revoke()
    {
        $this->setAttribute( 'revoked', time() );
        $this->store();
    }
}
