<?php
/**
 * File containing the expPackageRegistryObject class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * The base of the registry's persistent objects: the eZPersistentObject field list of a table is built from
 * expPackageRegistrySchema::definition(), so the schema has one source.
 */
abstract class expPackageRegistryObject extends eZPersistentObject
{
    /** @return array eZPersistentObject "fields" of a registry table */
    protected static function fieldsOf( $table )
    {
        static $cache = array();
        if ( isset( $cache[$table] ) )
            return $cache[$table];
        $schema = expPackageRegistrySchema::definition();
        $fields = array();
        foreach ( $schema[$table]['fields'] as $name => $def )
        {
            $integer = in_array( $def['type'], array( 'int', 'auto_increment' ), true );
            $fields[$name] = array(
                'name' => $name,
                'datatype' => $integer ? 'integer' : 'string',
                'default' => $integer ? 0 : ( isset( $def['default'] ) && $def['default'] !== false ? $def['default'] : '' ),
                'required' => false,
            );
        }
        return $cache[$table] = $fields;
    }

    /** @return array the attribute values as a plain hash */
    public function toArray()
    {
        $out = array();
        foreach ( $this->attributes() as $name )
            $out[$name] = $this->attribute( $name );
        return $out;
    }

    /** Runs an SQL statement and throws when the driver reports a failure. */
    public static function exec( $sql )
    {
        $db = eZDB::instance();
        if ( $db->query( $sql ) === false )
            throw new RuntimeException( 'exp_package_registry: the query failed: ' . substr( $sql, 0, 160 ) );
    }
}
