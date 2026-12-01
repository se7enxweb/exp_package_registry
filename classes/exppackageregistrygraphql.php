<?php
/**
 * File containing the expPackageRegistryGraphQL class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * The GraphQL API of the registry (POST {"query": ..., "variables": ...} to /graphql, or GET ?query=), built on
 * webonyx/graphql-php, which the kernel's vendor directory carries. Read only, the same visibility rules as the
 * REST API (private packages only for a license key that opens them).
 *
 *   type Query {
 *     registry: Registry
 *     package(name: String!): Package
 *     packages(query: String, type: String, vendor: String, limit: Int = 15, offset: Int = 0): PackageList
 *   }
 *   type Package { name description type visibility repository homepage license keywords latest abandoned state
 *                  readme downloads: Downloads maintainers: [String] versions(development: Boolean): [Version] }
 *   type Version { version versionNormalized development reference released license published blocked scanState
 *                  require: [Link] dist: Dist scan: Scan }
 *   type Dist { url sha1 sha256 size signature }    type Scan { state runner blocking summary finished checks: [Check] }
 *   type Check { id label status blocking message }   type Link { name constraint }   type Downloads { total monthly daily }
 */
class expPackageRegistryGraphQL
{
    public static function available()
    {
        return class_exists( 'GraphQL\GraphQL' );
    }

    public static function handle( $method, array $query )
    {
        if ( !self::available() )
            throw new expPackageRegistryException( 'GraphQL needs webonyx/graphql-php in the installation.', 501 );
        if ( $method === 'POST' )
        {
            $body = json_decode( (string) file_get_contents( 'php://input', false, null, 0, 262144 ), true );
            $text = isset( $body['query'] ) ? (string) $body['query'] : '';
            $variables = isset( $body['variables'] ) && is_array( $body['variables'] ) ? $body['variables'] : null;
        }
        else
        {
            $text = isset( $query['query'] ) && is_string( $query['query'] ) ? $query['query'] : '';
            $variables = isset( $query['variables'] ) && is_string( $query['variables'] ) ? json_decode( $query['variables'], true ) : null;
        }
        if ( $text === '' )
            throw new expPackageRegistryException( 'Send a GraphQL query ({"query": "{ registry { name } }"}).', 400 );
        return self::execute( $text, $variables );
    }

    /** @return array the GraphQL result (data, errors) */
    public static function execute( $text, $variables = null )
    {
        $result = \GraphQL\GraphQL::executeQuery( self::schema(), $text, null, null, $variables );
        $result->setErrorsHandler( function ( array $errors, callable $formatter )
        {
            return array_map( function ( $e ) { return array( 'message' => $e->getMessage() ); }, $errors );
        } );
        return $result->toArray();
    }

    public static function schema()
    {
        static $schema = null;
        if ( $schema !== null )
            return $schema;
        $T = '\GraphQL\Type\Definition\Type';
        $Obj = '\GraphQL\Type\Definition\ObjectType';
        $s = $T::string();
        $i = $T::int();
        $b = $T::boolean();
        $attr = function ( $name ) { return function ( $o ) use ( $name ) { return $o[$name]; }; };

        $downloads = new $Obj( array( 'name' => 'Downloads', 'fields' => array( 'total' => $i, 'monthly' => $i, 'daily' => $i ) ) );
        $link = new $Obj( array( 'name' => 'Link', 'fields' => array( 'name' => $s, 'constraint' => $s ) ) );
        $dist = new $Obj( array( 'name' => 'Dist', 'fields' => array( 'url' => $s, 'sha1' => $s, 'sha256' => $s, 'size' => $i, 'signature' => $s ) ) );
        $check = new $Obj( array( 'name' => 'Check', 'fields' => array( 'id' => $s, 'label' => $s, 'status' => $s, 'blocking' => $b, 'message' => $s ) ) );
        $scan = new $Obj( array( 'name' => 'Scan', 'fields' => array( 'state' => $s, 'runner' => $s, 'blocking' => $b, 'summary' => $s, 'finished' => $s,
                                                                      'checks' => $T::listOf( $check ) ) ) );
        $version = new $Obj( array( 'name' => 'Version', 'fields' => array(
            'version' => $s, 'versionNormalized' => array( 'type' => $s, 'resolve' => $attr( 'version_normalized' ) ),
            'development' => $b, 'reference' => $s, 'released' => $s, 'license' => $s, 'published' => $b, 'blocked' => $b,
            'scanState' => array( 'type' => $s, 'resolve' => $attr( 'scan_state' ) ),
            'require' => array( 'type' => $T::listOf( $link ), 'resolve' => function ( $o )
            {
                $out = array();
                foreach ( (array) $o['require'] as $name => $constraint )
                    $out[] = array( 'name' => $name, 'constraint' => $constraint );
                return $out;
            } ),
            'dist' => $dist,
            'scan' => $scan,
        ) ) );
        $package = new $Obj( array( 'name' => 'Package', 'fields' => array(
            'name' => $s, 'description' => $s, 'type' => $s, 'visibility' => $s, 'repository' => $s, 'homepage' => $s, 'license' => $s,
            'keywords' => $T::listOf( $s ), 'latest' => $s, 'state' => $s,
            'abandoned' => array( 'type' => $b, 'resolve' => function ( $o ) { return (bool) $o['abandoned']; } ),
            'downloads' => $downloads,
            'readme' => array( 'type' => $s, 'resolve' => function ( $o )
            {
                $p = expPackageRegistryPackage::fetchByName( $o['name'] );
                return $p ? $p->attribute( 'readme' ) : null;
            } ),
            'maintainers' => array( 'type' => $T::listOf( $s ), 'resolve' => function ( $o )
            {
                $p = expPackageRegistryPackage::fetchByName( $o['name'] );
                return $p ? array_map( function ( $m ) { return $m->attribute( 'user_name' ); }, expPackageRegistryMaintainer::fetchForPackage( $p->attribute( 'id' ) ) ) : array();
            } ),
            'versions' => array( 'type' => $T::listOf( $version ), 'args' => array( 'development' => $b ), 'resolve' => function ( $o, $args )
            {
                $p = expPackageRegistryPackage::fetchByName( $o['name'] );
                if ( !$p )
                    return array();
                $dev = array_key_exists( 'development', $args ) ? $args['development'] : null;
                $out = array();
                foreach ( $p->versions( $dev ) as $v )
                    $out[] = expPackageRegistryApi::versionDetail( $p, $v );
                return $out;
            } ),
        ) ) );
        $list = new $Obj( array( 'name' => 'PackageList', 'fields' => array( 'total' => $i, 'packages' => $T::listOf( $package ) ) ) );
        $registry = new $Obj( array( 'name' => 'Registry', 'fields' => array( 'name' => $s, 'mode' => $s, 'packages' => $i,
                                                                               'publicKey' => array( 'type' => $s, 'resolve' => $attr( 'public_key' ) ),
                                                                               'keyId' => array( 'type' => $s, 'resolve' => $attr( 'key_id' ) ) ) ) );
        $queryType = new $Obj( array( 'name' => 'Query', 'fields' => array(
            'registry' => array( 'type' => $registry, 'resolve' => function () { return expPackageRegistryApi::registry(); } ),
            'package' => array( 'type' => $package, 'args' => array( 'name' => $T::nonNull( $s ) ), 'resolve' => function ( $root, $args )
            {
                try
                {
                    return expPackageRegistryApi::rest( 'packages/' . strtolower( $args['name'] ), 'GET', array() );
                }
                catch ( expPackageRegistryException $e )
                {
                    return null;
                }
            } ),
            'packages' => array( 'type' => $list, 'args' => array( 'query' => $s, 'type' => $s, 'vendor' => $s,
                                                                   'limit' => array( 'type' => $i, 'defaultValue' => 15 ), 'offset' => array( 'type' => $i, 'defaultValue' => 0 ) ),
                                 'resolve' => function ( $root, $args )
            {
                $license = expPackageRegistryAuth::requestLicense();
                list( $found, $total ) = expPackageRegistryPackage::search( isset( $args['query'] ) ? $args['query'] : '', max( 0, (int) $args['offset'] ),
                                                                            max( 1, min( 100, (int) $args['limit'] ) ), (bool) $license,
                                                                            isset( $args['type'] ) ? $args['type'] : '', isset( $args['vendor'] ) ? $args['vendor'] : '' );
                $packages = array();
                foreach ( $found as $p )
                    if ( !$p->isPrivate() || ( $license && $license->covers( $p->attribute( 'name' ) ) ) )
                        $packages[] = expPackageRegistryApi::packageSummary( $p );
                return array( 'total' => $total, 'packages' => $packages );
            } ),
        ) ) );
        return $schema = new \GraphQL\Type\Schema( array( 'query' => $queryType ) );
    }
}
