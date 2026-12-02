<?php
/**
 * File containing the expPackageRegistryMaintainer class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * A maintainer of a package (table exppkg_maintainer): a user of the site with the role owner (who submitted it)
 * or maintainer. Maintainers may request a crawl and edit the package's settings; Packagist's maintainers relation.
 */
class expPackageRegistryMaintainer extends expPackageRegistryObject
{
    public static function definition()
    {
        return array(
            'fields' => self::fieldsOf( 'exppkg_maintainer' ),
            'keys' => array( 'package_id', 'user_id' ),
            'class_name' => 'expPackageRegistryMaintainer',
            'sort' => array( 'created' => 'asc' ),
            'name' => 'exppkg_maintainer',
            'function_attributes' => array( 'user_name' => 'userName' ),
        );
    }

    public static function add( $packageID, $userID, $role = 'maintainer' )
    {
        $existing = eZPersistentObject::fetchObject( self::definition(), null, array( 'package_id' => (int) $packageID, 'user_id' => (int) $userID ), true );
        if ( $existing )
            return $existing;
        $row = new expPackageRegistryMaintainer( array( 'package_id' => (int) $packageID, 'user_id' => (int) $userID,
                                                        'role' => $role === 'owner' ? 'owner' : 'maintainer', 'created' => time() ) );
        $row->store();
        return $row;
    }

    /** @return expPackageRegistryMaintainer[] */
    public static function fetchForPackage( $packageID )
    {
        return (array) eZPersistentObject::fetchObjectList( self::definition(), null, array( 'package_id' => (int) $packageID ), null, null, true );
    }

    /** @return int[] the ids of the packages a user maintains */
    public static function packageIDsOf( $userID )
    {
        $ids = array();
        foreach ( (array) eZPersistentObject::fetchObjectList( self::definition(), null, array( 'user_id' => (int) $userID ), null, null, true ) as $row )
            $ids[] = (int) $row->attribute( 'package_id' );
        return $ids;
    }

    /** @return bool whether the user maintains the package */
    public static function isMaintainer( $packageID, $userID )
    {
        return (bool) eZPersistentObject::fetchObject( self::definition(), null, array( 'package_id' => (int) $packageID, 'user_id' => (int) $userID ), true );
    }

    /** @return string the user's name, for the package page (the login is not shown) */
    public function userName()
    {
        $object = eZContentObject::fetch( (int) $this->attribute( 'user_id' ) );
        return $object ? (string) $object->attribute( 'name' ) : '#' . (int) $this->attribute( 'user_id' );
    }
}
