<?php
/**
 * The database part of a matrix cell: a release's own schema created in a throwaway SQLite database in memory (the
 * registry's own sql/sqlite/schema.sql must pass; a broken statement must fail with its number).
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

class ClusterCiSchemaTest extends PHPUnit\Framework\TestCase
{
    private function apply( $sql )
    {
        $method = new ReflectionMethod( 'expPackageRegistryClusterCi', 'applySchema' );
        return $method->invoke( new expPackageRegistryClusterCi(), new PDO( 'sqlite::memory:' ), $sql, 'sqlite' );
    }

    public function testTheRegistrysOwnSqliteSchemaRuns(): void
    {
        if ( !in_array( 'sqlite', PDO::getAvailableDrivers(), true ) )
            $this->markTestSkipped( 'no PDO SQLite' );
        $r = $this->apply( file_get_contents( dirname( __DIR__, 2 ) . '/sql/sqlite/schema.sql' ) );
        $this->assertSame( 'passed', $r['status'], $r['note'] );
    }

    public function testABrokenStatementFails(): void
    {
        if ( !in_array( 'sqlite', PDO::getAvailableDrivers(), true ) )
            $this->markTestSkipped( 'no PDO SQLite' );
        $r = $this->apply( "CREATE TABLE a ( id INTEGER );\nCREATE TABLE ( broken;\n" );
        $this->assertSame( 'failed', $r['status'] );
        $this->assertStringContainsString( 'statement 2 failed', $r['note'] );
    }

    public function testScopeNamesAreValidUnquotedNames(): void
    {
        $names = array();
        for ( $i = 0; $i < 20; $i++ )
            $names[] = expPackageRegistryClusterCi::scopeName();
        foreach ( $names as $name )
            $this->assertMatchesRegularExpression( '/^ci_[0-9a-f]{12}$/', $name );
        $this->assertCount( 20, array_unique( $names ) );
    }

    public function testEachRegistryAndUserHasAWorkFolderOfItsOwnBesideWorkDir(): void
    {
        $a = expPackageRegistryClusterCi::workBase( '/dev/shm/exp-registry-ci', '/srv/a/registry-data' );
        $b = expPackageRegistryClusterCi::workBase( '/dev/shm/exp-registry-ci', '/srv/b/registry-data' );
        $this->assertNotSame( $a, $b, 'two registries, two folders' );
        $this->assertSame( $a, expPackageRegistryClusterCi::workBase( '/dev/shm/exp-registry-ci', '/srv/a/registry-data' ) );
        $this->assertMatchesRegularExpression( '#^/dev/shm/exp-registry-ci-\d+-[0-9a-f]{12}$#', $a, 'beside WorkDir, never inside a folder another user made' );
    }

    public function testSqliteNeedsNoScope(): void
    {
        if ( !in_array( 'sqlite', PDO::getAvailableDrivers(), true ) )
            $this->markTestSkipped( 'no PDO SQLite' );
        $open = new ReflectionMethod( 'expPackageRegistryClusterCi', 'openScope' );
        $this->assertNull( $open->invoke( new expPackageRegistryClusterCi(), new PDO( 'sqlite::memory:' ) ) );
    }

    /**
     * Against a live test server, when REGISTRY_CI_TEST_<ENGINE>_DSN/_USER/_PASSWORD are set (mysql, postgresql):
     * the same schema runs twice, each time in a scope of its own that is gone afterwards.
     *
     * @return array<string, array{string}>
     */
    public static function engines(): array
    {
        return array( 'mysql' => array( 'mysql' ), 'postgresql' => array( 'postgresql' ) );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('engines')]
    public function testLiveServerRunsTheSameSchemaTwiceAndLeavesNothing( string $engine ): void
    {
        $prefix = 'REGISTRY_CI_TEST_' . strtoupper( $engine ) . '_';
        $dsn = getenv( $prefix . 'DSN' );
        if ( !$dsn )
            $this->markTestSkipped( "no {$prefix}DSN" );
        $connect = function () use ( $dsn, $prefix ) {
            return new PDO( $dsn, getenv( $prefix . 'USER' ) ?: null, getenv( $prefix . 'PASSWORD' ) ?: null,
                            array( PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION ) );
        };
        $ci = new expPackageRegistryClusterCi();
        $open = new ReflectionMethod( $ci, 'openScope' );
        $close = new ReflectionMethod( $ci, 'closeScope' );
        $apply = new ReflectionMethod( $ci, 'applySchema' );
        $sql = "CREATE TABLE ci_probe ( id INTEGER NOT NULL, name VARCHAR(50), PRIMARY KEY ( id ) );\nCREATE INDEX ci_probe_name ON ci_probe ( name );\n";
        foreach ( array( 1, 2 ) as $run )
        {
            $pdo = $connect();
            $scope = $open->invoke( $ci, $pdo );
            $this->assertIsArray( $scope );
            $r = $apply->invoke( $ci, $pdo, $sql, $engine, true );
            $close->invoke( $ci, $pdo, $scope );
            $this->assertSame( 'passed', $r['status'], "run $run: " . $r['note'] );
            $left = $pdo->query( "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = '{$scope[1]}'" )->fetchColumn();
            $this->assertSame( 0, (int) $left, "run $run: the scope {$scope[1]} is gone" );
        }
    }
}
