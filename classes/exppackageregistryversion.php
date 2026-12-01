<?php
/**
 * File containing the expPackageRegistryVersion class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * One version of a package (table exppkg_version), the counterpart of Packagist's Version entity: a tag (a release)
 * or a branch (development: dev-<branch> or <n>.x-dev). "data" holds the version's composer.json as the crawler read
 * it at that reference, which is what the Composer v2 metadata is built from; the dist columns describe the zip the
 * registry built (path relative to the data directory, SHA-1 for Composer, SHA-256 and an Ed25519 signature).
 *
 * blocked = 1 when a check of the release blocks it (expPackageRegistryScanner): the version stays visible on its
 * page with the results, and is left out of the metadata until a later scan passes or an administrator releases it.
 */
class expPackageRegistryVersion extends expPackageRegistryObject
{
    public static function definition()
    {
        return array(
            'fields' => self::fieldsOf( 'exppkg_version' ),
            'keys' => array( 'id' ),
            'increment_key' => 'id',
            'class_name' => 'expPackageRegistryVersion',
            'sort' => array( 'id' => 'desc' ),
            'name' => 'exppkg_version',
            'function_attributes' => array(
                'composer' => 'composer',
                'released_text' => 'releasedText',
                'requires' => 'requires',
                'is_dev' => 'isDevelopment',
            ),
        );
    }

    /** @return expPackageRegistryVersion|null */
    public static function fetch( $id )
    {
        return eZPersistentObject::fetchObject( self::definition(), null, array( 'id' => (int) $id ), true );
    }

    /** @return expPackageRegistryVersion|null */
    public static function fetchByNormalized( $packageID, $normalized )
    {
        return eZPersistentObject::fetchObject( self::definition(), null,
                                                array( 'package_id' => (int) $packageID, 'version_normalized' => (string) $normalized ), true );
    }

    /**
     * @param bool|null $development true: branches only, false: tags only, null: both
     * @return expPackageRegistryVersion[] newest first (Composer's order of normalized versions, branches after tags)
     */
    public static function fetchForPackage( $packageID, $development = null )
    {
        $conditions = array( 'package_id' => (int) $packageID );
        if ( $development !== null )
            $conditions['development'] = $development ? 1 : 0;
        $list = (array) eZPersistentObject::fetchObjectList( self::definition(), null, $conditions, null, null, true );
        usort( $list, function ( $a, $b )
        {
            $da = (int) $a->attribute( 'development' );
            $db = (int) $b->attribute( 'development' );
            if ( $da !== $db )
                return $da - $db;
            return expPackageRegistryVersionParser::compare( $b->attribute( 'version_normalized' ), $a->attribute( 'version_normalized' ) );
        } );
        return $list;
    }

    /** @return array the composer.json of this version as stored */
    public function composer()
    {
        $data = json_decode( (string) $this->attribute( 'data' ), true );
        return is_array( $data ) ? $data : array();
    }

    public function isDevelopment()
    {
        return (int) $this->attribute( 'development' ) === 1;
    }

    public function releasedText()
    {
        $t = (int) $this->attribute( 'released' );
        return $t ? gmdate( 'Y-m-d H:i', $t ) . ' UTC' : '';
    }

    /** @return array name => constraint of "require" */
    public function requires()
    {
        $c = $this->composer();
        return isset( $c['require'] ) && is_array( $c['require'] ) ? $c['require'] : array();
    }

    /** @return string the dist file's absolute path ('' when none is built) */
    public function distPath()
    {
        $file = (string) $this->attribute( 'dist_file' );
        return $file === '' ? '' : expPackageRegistry::dataDir() . '/' . $file;
    }

    public function purge()
    {
        $id = (int) $this->attribute( 'id' );
        self::exec( "DELETE FROM exppkg_version WHERE id = $id" );
    }
}
