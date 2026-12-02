<?php
/**
 * File containing the expPackageRegistryPackage class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * A package of the registry (table exppkg_package), the counterpart of Packagist's Package entity: its name
 * (vendor/name, lower case), the VCS repository it is crawled from, its visibility (public or private), the state of
 * the last crawl and what the default branch's composer.json and readme say.
 *
 * state: new (submitted, never crawled), ok, failed (the last crawl failed: last_error), disabled.
 * visibility: public (metadata and dists for everyone) or private (only with a license key whose scope matches).
 * dist_mode: empty (the site's [Registry] Mode), dist (zips built here) or metadata (code from the VCS host).
 * credential: the name of a secret (expSecrets) or a [Credential_<name>] block for a private repository; never the
 * secret itself.
 */
class expPackageRegistryPackage extends expPackageRegistryObject
{
    const NAME_PATTERN = '{^[a-z0-9]([_.-]?[a-z0-9]+)*/[a-z0-9](([_.]?|-{0,2})[a-z0-9]+)*$}';

    /**
     * The Composer types of an Exponential extension: exponential-extension and the original name
     * ezpublish-legacy-extension (the installer, se7enxweb/exponential-legacy-installer 2.2.6 and later, places both in
     * extension/). A filter by either one lists both.
     */
    const EXTENSION_TYPES = array( 'exponential-extension', 'ezpublish-legacy-extension' );

    /**
     * The types a filter by $type matches: both extension type names for either of them, else $type itself.
     *
     * @return string[]
     */
    public static function typeAliases( $type )
    {
        return in_array( (string) $type, self::EXTENSION_TYPES, true ) ? self::EXTENSION_TYPES : array( (string) $type );
    }

    public static function definition()
    {
        return array(
            'fields' => self::fieldsOf( 'exppkg_package' ),
            'keys' => array( 'id' ),
            'increment_key' => 'id',
            'class_name' => 'expPackageRegistryPackage',
            'sort' => array( 'name' => 'asc' ),
            'name' => 'exppkg_package',
            'function_attributes' => array(
                'short_name' => 'shortName',
                'is_private' => 'isPrivate',
                'keyword_list' => 'keywordList',
                'url' => 'url',
            ),
        );
    }

    /** @return bool whether a string is a valid Composer package name (Packagist's rule) */
    public static function validName( $name )
    {
        return is_string( $name ) && strlen( $name ) <= 191 && preg_match( self::NAME_PATTERN, $name ) === 1;
    }

    /** @return expPackageRegistryPackage|null */
    public static function fetch( $id )
    {
        return eZPersistentObject::fetchObject( self::definition(), null, array( 'id' => (int) $id ), true );
    }

    /** @return expPackageRegistryPackage|null */
    public static function fetchByName( $name )
    {
        $name = strtolower( trim( (string) $name ) );
        if ( !self::validName( $name ) )
            return null;
        return eZPersistentObject::fetchObject( self::definition(), null, array( 'name' => $name ), true );
    }

    /** @return expPackageRegistryPackage|null */
    public static function fetchByRepository( $url )
    {
        return eZPersistentObject::fetchObject( self::definition(), null, array( 'repository' => (string) $url ), true );
    }

    /**
     * @param array $conditions eZPersistentObject conditions
     * @return expPackageRegistryPackage[]
     */
    public static function fetchList( array $conditions = array(), $offset = 0, $limit = 50, array $sort = array( 'name' => 'asc' ) )
    {
        return (array) eZPersistentObject::fetchObjectList( self::definition(), null, $conditions ?: null, $sort,
                                                            $limit ? array( 'offset' => (int) $offset, 'length' => (int) $limit ) : null, true );
    }

    public static function countList( array $conditions = array() )
    {
        return (int) eZPersistentObject::count( self::definition(), $conditions ?: null );
    }

    /**
     * Packages whose name, description or keywords contain every word of the query (case-insensitive), the most
     * downloaded first. Private packages are listed only when $includePrivate.
     *
     * @return array( expPackageRegistryPackage[], int total )
     */
    public static function search( $query, $offset = 0, $limit = 15, $includePrivate = false, $type = '', $vendor = '' )
    {
        $db = eZDB::instance();
        $where = array( "state <> 'disabled'" );
        if ( !$includePrivate )
            $where[] = "visibility = 'public'";
        if ( $type !== '' )
        {
            $types = array();
            foreach ( self::typeAliases( $type ) as $one )
                $types[] = "'" . $db->escapeString( $one ) . "'";
            $where[] = 'type IN (' . implode( ', ', $types ) . ')';
        }
        if ( $vendor !== '' )
            $where[] = "vendor = '" . $db->escapeString( strtolower( (string) $vendor ) ) . "'";
        foreach ( preg_split( '/\s+/', strtolower( trim( (string) $query ) ), -1, PREG_SPLIT_NO_EMPTY ) as $word )
        {
            $like = "'%" . $db->escapeString( addcslashes( $word, '%_' ) ) . "%'";
            $where[] = "(name LIKE $like OR LOWER(description) LIKE $like OR LOWER(keywords) LIKE $like)";
        }
        $sqlWhere = implode( ' AND ', $where );
        $count = $db->arrayQuery( "SELECT COUNT(*) AS n FROM exppkg_package WHERE $sqlWhere" );
        $row = $count ? array_change_key_case( $count[0], CASE_LOWER ) : array( 'n' => 0 );
        $rows = $db->arrayQuery( "SELECT * FROM exppkg_package WHERE $sqlWhere ORDER BY downloads DESC, name ASC",
                                 array( 'offset' => (int) $offset, 'limit' => (int) $limit ) );
        $list = array();
        foreach ( (array) $rows as $r )
            $list[] = new expPackageRegistryPackage( array_change_key_case( $r, CASE_LOWER ) );
        return array( $list, (int) $row['n'] );
    }

    /**
     * Creates a package from a submitted repository URL and the name its composer.json declares (crawl first, then
     * create: the crawler reads the name).
     */
    public static function create( $name, $repository, $userID, $visibility = 'public', $credential = '' )
    {
        $name = strtolower( $name );
        $now = time();
        $package = new expPackageRegistryPackage( array(
            'name' => $name,
            'vendor' => substr( $name, 0, strpos( $name, '/' ) ),
            'repository' => $repository,
            'visibility' => $visibility === 'private' ? 'private' : 'public',
            'credential' => (string) $credential,
            'state' => 'new',
            'submitted_by' => (int) $userID,
            'created' => $now,
            'modified' => $now,
            'crawl_requested' => $now,
        ) );
        $package->store();
        if ( $userID )
            expPackageRegistryMaintainer::add( $package->attribute( 'id' ), $userID, 'owner' );
        return $package;
    }

    public function shortName()
    {
        $name = (string) $this->attribute( 'name' );
        return substr( $name, strpos( $name, '/' ) + 1 );
    }

    public function isPrivate()
    {
        return $this->attribute( 'visibility' ) === 'private';
    }

    /** @return string[] */
    public function keywordList()
    {
        return array_values( array_filter( array_map( 'trim', explode( ',', (string) $this->attribute( 'keywords' ) ) ), 'strlen' ) );
    }

    /** @return string the package page (module path, for |ezurl) */
    public function url()
    {
        return 'registry/package/' . $this->attribute( 'name' );
    }

    /** @return string dist (zips built here) or metadata (code from the VCS host) */
    public function effectiveDistMode()
    {
        if ( $this->isPrivate() )
            return 'dist';
        $mode = (string) $this->attribute( 'dist_mode' );
        if ( $mode === 'dist' || $mode === 'metadata' )
            return $mode;
        return expPackageRegistry::mode() === 'metadata' ? 'metadata' : 'dist';
    }

    /** @return expPackageRegistryVersion[] every version, newest first (tags before branches) */
    public function versions( $development = null )
    {
        return expPackageRegistryVersion::fetchForPackage( $this->attribute( 'id' ), $development );
    }

    /** Removes the package and everything that belongs to it (versions, maintainers, downloads, scans), not the files. */
    public function purge()
    {
        $id = (int) $this->attribute( 'id' );
        $db = eZDB::instance();
        $db->begin();
        foreach ( array( 'exppkg_version', 'exppkg_maintainer', 'exppkg_download', 'exppkg_scan' ) as $table )
            self::exec( "DELETE FROM $table WHERE package_id = $id" );
        self::exec( "DELETE FROM exppkg_package WHERE id = $id" );
        $db->commit();
    }
}
