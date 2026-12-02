<?php
/**
 * File containing the expPackageRegistryScan class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * The checks (CI) of one version (table exppkg_scan): which runner ran them, the state (queued, running, passed,
 * failed, error, pending: handed to a runner that has not answered yet), whether a failure blocks the release, a
 * one-line summary and the results of every check as JSON (expPackageRegistryScanner::run()).
 */
class expPackageRegistryScan extends expPackageRegistryObject
{
    public static function definition()
    {
        return array(
            'fields' => self::fieldsOf( 'exppkg_scan' ),
            'keys' => array( 'id' ),
            'increment_key' => 'id',
            'class_name' => 'expPackageRegistryScan',
            'sort' => array( 'id' => 'desc' ),
            'name' => 'exppkg_scan',
            'function_attributes' => array(
                'checks' => 'checks',
                'matrix' => 'matrix',
                'finished_text' => 'finishedText',
                'version_text' => 'versionText',
                'package_name' => 'packageName',
            ),
        );
    }

    /** @return expPackageRegistryScan|null */
    public static function fetch( $id )
    {
        return eZPersistentObject::fetchObject( self::definition(), null, array( 'id' => (int) $id ), true );
    }

    /** @return expPackageRegistryScan[] newest first */
    public static function fetchList( array $conditions = array(), $offset = 0, $limit = 50 )
    {
        return (array) eZPersistentObject::fetchObjectList( self::definition(), null, $conditions ?: null, array( 'id' => 'desc' ),
                                                            array( 'offset' => (int) $offset, 'length' => (int) $limit ), true );
    }

    public static function create( expPackageRegistryVersion $version, $runner )
    {
        $scan = new expPackageRegistryScan( array(
            'package_id' => (int) $version->attribute( 'package_id' ),
            'version_id' => (int) $version->attribute( 'id' ),
            'runner' => (string) $runner,
            'state' => 'queued',
            'created' => time(),
        ) );
        $scan->store();
        return $scan;
    }

    /** @return array list of hash(id, label, status, blocking, message, details) */
    public function checks()
    {
        $results = json_decode( (string) $this->attribute( 'results' ), true );
        return isset( $results['checks'] ) && is_array( $results['checks'] ) ? $results['checks'] : array();
    }

    /** @return array the compatibility matrix of the cluster runner: exponential, php, database, status, notes per cell */
    public function matrix()
    {
        $results = json_decode( (string) $this->attribute( 'results' ), true );
        return isset( $results['matrix'] ) && is_array( $results['matrix'] ) ? $results['matrix'] : array();
    }

    public function finishedText()
    {
        $t = (int) $this->attribute( 'finished' );
        return $t ? gmdate( 'Y-m-d H:i', $t ) . ' UTC' : '';
    }

    public function versionText()
    {
        $version = expPackageRegistryVersion::fetch( $this->attribute( 'version_id' ) );
        return $version ? (string) $version->attribute( 'version' ) : '';
    }

    public function packageName()
    {
        $package = expPackageRegistryPackage::fetch( $this->attribute( 'package_id' ) );
        return $package ? (string) $package->attribute( 'name' ) : '';
    }
}
