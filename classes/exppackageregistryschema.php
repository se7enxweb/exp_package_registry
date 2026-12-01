<?php
/**
 * File containing the expPackageRegistrySchema class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * The tables of the package registry, defined once here in the kernel's generic schema format (the way expqueue
 * does it). share/db_schema.dba, sql/<engine>/schema.sql and sql/mongodb/schema.json are generated from it
 * (bin/php/install-schema.php --write-files), and ensure() creates what is missing in the current database with the
 * kernel's schema handler of that database (MySQL/MariaDB, PostgreSQL, SQLite, Oracle, MongoDB). An installation of
 * an earlier state gets its missing columns and indexes from ensure() too (ALTER TABLE ADD by the same handlers), so
 * --install is also the upgrade; sql/<engine>/upgrade.sql lists the same statements for a manual upgrade.
 *
 * Every name stays within Oracle's 30 characters and no column is a reserved word of the five engines (hence
 * day_key, hits, dist_size).
 *
 *   exppkg_package      one row per package: name, repository, visibility, state of the last crawl, readme
 *   exppkg_version      one row per version (tag or branch): reference, the composer.json data, the dist zip
 *   exppkg_maintainer   who may maintain a package (user id, role)
 *   exppkg_download     downloads per package, version and day
 *   exppkg_license_key  license keys for private packages (only the SHA-256 of the key is stored)
 *   exppkg_scan         the checks (CI) of a version: runner, state, whether they block the release, results
 */
class expPackageRegistrySchema
{
    const PREFIX = 'exppkg';

    /** @return array generic schema (without _info) */
    public static function definition()
    {
        $int = array( 'length' => 11, 'type' => 'int', 'not_null' => '1', 'default' => 0 );
        $varchar = function ( $length, $default = '' )
        {
            return array( 'length' => $length, 'type' => 'varchar', 'not_null' => '1', 'default' => $default );
        };
        $text = array( 'type' => 'longtext', 'default' => false );
        $auto = array( 'type' => 'auto_increment', 'default' => false );
        $index = function ()
        {
            return array( 'type' => 'non-unique', 'fields' => func_get_args() );
        };
        return array(
            'exppkg_package' => array(
                'name' => 'exppkg_package',
                'fields' => array(
                    'abandoned' => $int,
                    'crawl_requested' => $int,
                    'crawled' => $int,
                    'created' => $int,
                    'credential' => $varchar( 80 ),
                    'description' => $varchar( 500 ),
                    'dist_mode' => $varchar( 16 ),
                    'downloads' => $int,
                    'dumped' => $int,
                    'homepage' => $varchar( 500 ),
                    'id' => $auto,
                    'keywords' => $varchar( 500 ),
                    'last_error' => $varchar( 500 ),
                    'latest' => $varchar( 64 ),
                    'license' => $varchar( 120 ),
                    'modified' => $int,
                    'name' => $varchar( 191 ),
                    'readme' => $text,
                    'replacement' => $varchar( 191 ),
                    'repository' => $varchar( 500 ),
                    'state' => $varchar( 16, 'new' ),
                    'submitted_by' => $int,
                    'type' => $varchar( 60 ),
                    'vendor' => $varchar( 100 ),
                    'visibility' => $varchar( 16, 'public' ),
                ),
                'indexes' => array(
                    'PRIMARY' => array( 'type' => 'primary', 'fields' => array( 'id' ) ),
                    'exppkg_package_name' => array( 'type' => 'unique', 'fields' => array( 'name' ) ),
                    'exppkg_package_vendor' => $index( 'vendor' ),
                    'exppkg_package_crawl' => $index( 'state', 'crawled' ),
                ),
            ),
            'exppkg_version' => array(
                'name' => 'exppkg_version',
                'fields' => array(
                    'blocked' => $int,
                    'built' => $int,
                    'created' => $int,
                    'data' => $text,
                    'development' => $int,
                    'dist_file' => $varchar( 500 ),
                    'dist_sha1' => $varchar( 40 ),
                    'dist_sha256' => $varchar( 64 ),
                    'dist_size' => $int,
                    'id' => $auto,
                    'is_default' => $int,
                    'license' => $varchar( 120 ),
                    'modified' => $int,
                    'package_id' => $int,
                    'reference' => $varchar( 64 ),
                    'released' => $int,
                    'scan_id' => $int,
                    'scan_state' => $varchar( 16 ),
                    'signature' => $varchar( 200 ),
                    'version' => $varchar( 100 ),
                    'version_normalized' => $varchar( 100 ),
                ),
                'indexes' => array(
                    'PRIMARY' => array( 'type' => 'primary', 'fields' => array( 'id' ) ),
                    'exppkg_version_pkg' => array( 'type' => 'unique', 'fields' => array( 'package_id', 'version_normalized' ) ),
                    'exppkg_version_dev' => $index( 'package_id', 'development' ),
                ),
            ),
            'exppkg_maintainer' => array(
                'name' => 'exppkg_maintainer',
                'fields' => array(
                    'created' => $int,
                    'package_id' => $int,
                    'role' => $varchar( 16, 'maintainer' ),
                    'user_id' => $int,
                ),
                'indexes' => array(
                    'PRIMARY' => array( 'type' => 'primary', 'fields' => array( 'package_id', 'user_id' ) ),
                    'exppkg_maintainer_user' => $index( 'user_id' ),
                ),
            ),
            'exppkg_download' => array(
                'name' => 'exppkg_download',
                'fields' => array(
                    'day_key' => $int,
                    'hits' => $int,
                    'package_id' => $int,
                    'version_id' => $int,
                ),
                'indexes' => array(
                    'PRIMARY' => array( 'type' => 'primary', 'fields' => array( 'package_id', 'version_id', 'day_key' ) ),
                    'exppkg_download_day' => $index( 'day_key' ),
                ),
            ),
            'exppkg_license_key' => array(
                'name' => 'exppkg_license_key',
                'fields' => array(
                    'created' => $int,
                    'expires' => $int,
                    'id' => $auto,
                    'key_hash' => $varchar( 64 ),
                    'key_prefix' => $varchar( 16 ),
                    'label' => $varchar( 255 ),
                    'last_used' => $int,
                    'revoked' => $int,
                    'scope' => $varchar( 1000 ),
                    'user_id' => $int,
                    'uses' => $int,
                ),
                'indexes' => array(
                    'PRIMARY' => array( 'type' => 'primary', 'fields' => array( 'id' ) ),
                    'exppkg_license_key_hash' => array( 'type' => 'unique', 'fields' => array( 'key_hash' ) ),
                    'exppkg_license_key_user' => $index( 'user_id' ),
                ),
            ),
            'exppkg_scan' => array(
                'name' => 'exppkg_scan',
                'fields' => array(
                    'blocking' => $int,
                    'created' => $int,
                    'finished' => $int,
                    'id' => $auto,
                    'package_id' => $int,
                    'results' => $text,
                    'runner' => $varchar( 40 ),
                    'started' => $int,
                    'state' => $varchar( 16, 'queued' ),
                    'summary' => $varchar( 500 ),
                    'version_id' => $int,
                ),
                'indexes' => array(
                    'PRIMARY' => array( 'type' => 'primary', 'fields' => array( 'id' ) ),
                    'exppkg_scan_version' => $index( 'version_id' ),
                    'exppkg_scan_pkg' => $index( 'package_id', 'created' ),
                ),
            ),
        );
    }

    /** @return array the collections and indexes on MongoDB (sql/mongodb/schema.json), from the same definition */
    public static function mongoDescription()
    {
        $collections = array();
        foreach ( self::definition() as $table => $def )
        {
            $indexes = array();
            foreach ( $def['indexes'] as $name => $index )
            {
                $keys = array();
                foreach ( $index['fields'] as $field )
                    $keys[$field] = 1;
                $options = array( 'name' => $table . '_' . strtolower( $name ) );
                if ( $index['type'] === 'primary' || $index['type'] === 'unique' )
                    $options['unique'] = true;
                $indexes[] = array( 'keys' => $keys, 'options' => $options );
            }
            $collections[] = array( 'name' => $table, 'indexes' => $indexes );
        }
        return array(
            'database' => 'exp_package_registry',
            'comment' => 'exp_package_registry on MongoDB: the collections and indexes the kernel\'s MongoDB schema handler (expMongoSchema) creates from share/db_schema.dba; ./console ext:exp_package_registry:install-schema does it in a running installation.',
            'collections' => $collections,
        );
    }

    public static function tables()
    {
        return array_keys( self::definition() );
    }

    /** @return string the share/db_schema.dba file content */
    public static function dbaText()
    {
        $schema = self::definition();
        ksort( $schema );
        $schema['_info'] = array( 'format' => 'generic' );
        return "<?php\n"
             . "// The database schema of exp_package_registry: generated from expPackageRegistrySchema::definition() by\n"
             . "// extension/exp_package_registry/bin/php/install-schema.php --write-files. Do not edit by hand.\n"
             . '$schema = ' . var_export( $schema, true ) . ";\n\n?>\n";
    }

    /**
     * The schema handler for an engine (mysql, postgresql, sqlite, oracle, mongodb).
     * @return eZDBSchemaInterface|null
     */
    public static function handler( $engine, array $schema, $db = null )
    {
        $classes = array( 'mysql' => 'eZMysqlSchema', 'postgresql' => 'eZPgsqlSchema', 'sqlite' => 'eZSQLiteSchema',
                          'oracle' => 'eZOracleSchema', 'mongodb' => 'expMongoSchema' );
        if ( !isset( $classes[$engine] ) )
            return null;
        $class = $classes[$engine];
        if ( !class_exists( $class ) && $engine === 'oracle' )
        {
            $file = eZExtension::baseDirectory() . '/ezoracle/ezdb/dbms-schema/ezoracleschema.php';
            if ( is_file( $file ) )
                require_once $file;
        }
        if ( !class_exists( $class ) )
            return null;
        return new $class( array( 'schema' => $schema, 'instance' => $db, 'type' => $engine ) );
    }

    /** @return string[] SQL statements of the engine for the given tables (all when empty) */
    public static function sqlStatements( $engine, array $tables = array() )
    {
        $schema = self::definition();
        $handler = self::handler( $engine, $schema );
        if ( !$handler )
            return array();
        $local = $schema;
        $local['_info'] = array( 'format' => 'generic' );
        $handler->transformSchema( $local, true );
        unset( $local['_info'] );
        $out = array();
        foreach ( $local as $table => $def )
        {
            if ( $tables && !in_array( $table, $tables, true ) )
                continue;
            foreach ( $handler->generateTableSQLList( $table, $def, array( 'format' => 'local', 'table_type' => $engine === 'mysql' ? 'innodb' : '' ), false ) as $statement )
            {
                $statement = trim( $statement );
                // PL/SQL blocks (Oracle sequences and triggers) end in "END;", which belongs to them
                if ( !preg_match( '/^(BEGIN\b|CREATE OR REPLACE TRIGGER\b)/i', $statement ) )
                    $statement = rtrim( $statement, ';' );
                if ( $statement !== '' )
                    $out[] = $statement;
            }
        }
        return $out;
    }

    /** @return string engine name of a database connection */
    public static function engineOf( eZDBInterface $db )
    {
        $name = strtolower( (string) $db->databaseName() );
        if ( $name === 'postgresql' || $name === 'pgsql' )
            return 'postgresql';
        if ( strpos( $name, 'sqlite' ) === 0 )
            return 'sqlite';
        if ( strpos( $name, 'mongo' ) === 0 )
            return 'mongodb';
        return $name;
    }

    /** @return string[] the registry tables missing in the database */
    public static function missingTables( $db = null )
    {
        $db = $db ?: eZDB::instance();
        return array_values( array_diff( self::tables(), self::existingTables( $db ) ) );
    }

    /** @return bool whether every table exists */
    public static function installed( $db = null )
    {
        static $cache = array();
        $db = $db ?: eZDB::instance();
        $key = spl_object_hash( $db );
        if ( !empty( $cache[$key] ) )
            return true;
        return $cache[$key] = !self::missingTables( $db );
    }

    /**
     * The registry tables that exist. eZTableList() of the drivers lists only tables named ez*, so each engine is
     * asked directly.
     * @return string[]
     */
    public static function existingTables( $db = null )
    {
        $db = $db ?: eZDB::instance();
        $engine = self::engineOf( $db );
        if ( $engine === 'mongodb' && method_exists( $db, 'listCollectionNames' ) )
            $names = $db->listCollectionNames();
        else
        {
            switch ( $engine )
            {
                case 'sqlite':
                    $sql = "SELECT name FROM sqlite_master WHERE type='table' AND name LIKE 'exppkg%'";
                    break;
                case 'mysql':
                    $sql = "SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'exppkg%'";
                    break;
                case 'postgresql':
                    $sql = "SELECT relname AS name FROM pg_class WHERE relkind = 'r' AND relname LIKE 'exppkg%'";
                    break;
                case 'oracle':
                    $sql = "SELECT LOWER(table_name) AS name FROM user_tables WHERE table_name LIKE 'EXPPKG%'";
                    break;
                default:
                    return array_values( array_intersect( self::tables(), array_map( 'strtolower', array_keys( (array) $db->eZTableList() ) ) ) );
            }
            $names = array();
            foreach ( (array) $db->arrayQuery( $sql ) as $row )
            {
                $row = array_change_key_case( $row, CASE_LOWER );
                $names[] = isset( $row['name'] ) ? $row['name'] : reset( $row );
            }
        }
        return array_values( array_intersect( self::tables(), array_map( 'strtolower', (array) $names ) ) );
    }

    /**
     * The columns of a registry table in the database.
     * @return string[]|null lower-case names, null when the engine cannot tell (MongoDB: no fixed columns)
     */
    public static function existingColumns( $table, $db = null )
    {
        $db = $db ?: eZDB::instance();
        $table = preg_replace( '/[^a-z_]/', '', (string) $table );
        switch ( self::engineOf( $db ) )
        {
            case 'sqlite':
                $rows = $db->arrayQuery( "PRAGMA table_info($table)" );
                break;
            case 'mysql':
                $rows = $db->arrayQuery( "SELECT column_name AS name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = '$table'" );
                break;
            case 'postgresql':
                $rows = $db->arrayQuery( "SELECT column_name AS name FROM information_schema.columns WHERE table_name = '$table'" );
                break;
            case 'oracle':
                $rows = $db->arrayQuery( "SELECT LOWER(column_name) AS name FROM user_tab_columns WHERE table_name = '" . strtoupper( $table ) . "'" );
                break;
            default:
                return null;
        }
        $out = array();
        foreach ( (array) $rows as $row )
        {
            $row = array_change_key_case( $row, CASE_LOWER );
            if ( isset( $row['name'] ) )
                $out[] = strtolower( (string) $row['name'] );
        }
        return $out;
    }

    /** @return string[]|null the index names of a registry table in the database (lower case), null when unknown */
    public static function existingIndexes( $table, $db = null )
    {
        $db = $db ?: eZDB::instance();
        $table = preg_replace( '/[^a-z_]/', '', (string) $table );
        switch ( self::engineOf( $db ) )
        {
            case 'sqlite':
                $sql = "SELECT name FROM sqlite_master WHERE type = 'index' AND tbl_name = '$table'";
                break;
            case 'mysql':
                $sql = "SELECT DISTINCT index_name AS name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = '$table'";
                break;
            case 'postgresql':
                $sql = "SELECT indexname AS name FROM pg_indexes WHERE tablename = '$table'";
                break;
            case 'oracle':
                $sql = "SELECT LOWER(index_name) AS name FROM user_indexes WHERE table_name = '" . strtoupper( $table ) . "'";
                break;
            default:
                return null;
        }
        $out = array();
        foreach ( (array) $db->arrayQuery( $sql ) as $row )
        {
            $row = array_change_key_case( $row, CASE_LOWER );
            $out[] = strtolower( (string) $row['name'] );
        }
        return $out;
    }

    /** @return string[] "table.column" and "table index name" the existing tables lack */
    public static function missingColumns( $db = null )
    {
        $db = $db ?: eZDB::instance();
        $out = array();
        $existing = self::existingTables( $db );
        foreach ( self::definition() as $table => $def )
        {
            if ( !in_array( $table, $existing, true ) )
                continue;
            $columns = self::existingColumns( $table, $db );
            if ( $columns !== null )
                foreach ( array_keys( $def['fields'] ) as $field )
                    if ( !in_array( $field, $columns, true ) )
                        $out[] = "$table.$field";
            $indexes = self::existingIndexes( $table, $db );
            if ( $indexes !== null )
                foreach ( $def['indexes'] as $name => $index )
                    if ( $name !== 'PRIMARY' && !in_array( strtolower( $name ), $indexes, true ) )
                        $out[] = "$table index $name";
        }
        return $out;
    }

    /** @return string[] ALTER TABLE ADD / CREATE INDEX statements for what missingColumns() reports */
    public static function upgradeStatements( $db = null )
    {
        $db = $db ?: eZDB::instance();
        $schema = self::definition();
        $handler = self::handler( self::engineOf( $db ), $schema );
        if ( !$handler )
            return array();
        $local = $schema;
        $local['_info'] = array( 'format' => 'generic' );
        $handler->transformSchema( $local, true );
        $statements = array();
        foreach ( self::missingColumns( $db ) as $missing )
        {
            if ( preg_match( '/^(\w+)\.(\w+)$/', $missing, $m ) )
                $sql = $handler->generateAddFieldSql( $m[1], $m[2], $local[$m[1]]['fields'][$m[2]], array( 'format' => 'local' ) );
            elseif ( preg_match( '/^(\w+) index (\w+)$/', $missing, $m ) )
                $sql = $handler->generateAddIndexSql( $m[1], $m[2], $local[$m[1]]['indexes'][$m[2]], array( 'format' => 'local' ) );
            else
                continue;
            foreach ( preg_split( '/;\s*\n/', (string) $sql ) as $statement )
                if ( trim( $statement ) !== '' )
                    $statements[] = rtrim( trim( $statement ), ';' );
        }
        return $statements;
    }

    /**
     * Creates the missing tables, columns and indexes (idempotent).
     * @return array( string[] created, string[] errors )
     */
    public static function ensure( $db = null )
    {
        $db = $db ?: eZDB::instance();
        $engine = self::engineOf( $db );
        $created = array();
        $errors = array();
        if ( $engine !== 'mongodb' )
            foreach ( self::upgradeStatements( $db ) as $statement )
            {
                if ( $db->query( $statement ) === false )
                    $errors[] = $engine . ': ' . substr( $statement, 0, 120 );
                else
                    $created[] = 'upgrade: ' . substr( $statement, 0, 120 );
            }
        $missing = self::missingTables( $db );
        if ( !$missing )
            return array( $created, $errors );
        if ( $engine === 'mongodb' )
        {
            $schema = array_intersect_key( self::definition(), array_flip( $missing ) );
            $handler = self::handler( 'mongodb', $schema, $db );
            if ( $handler && method_exists( $handler, 'insertSchema' ) && $handler->insertSchema( array( 'schema' => true, 'data' => false ) ) )
                $created = array_merge( $created, $missing );
            else
                $errors[] = 'mongodb: the schema handler could not create ' . implode( ', ', $missing );
            return array( $created, $errors );
        }
        $statements = self::sqlStatements( $engine, $missing );
        if ( !$statements )
            return array( array(), array( "no schema handler for the engine $engine" ) );
        foreach ( $statements as $statement )
        {
            if ( $db->query( $statement ) === false )
                $errors[] = $engine . ': ' . substr( $statement, 0, 80 );
        }
        $remaining = self::missingTables( $db );
        return array( array_merge( $created, array_values( array_diff( $missing, $remaining ) ) ), $errors );
    }
}
