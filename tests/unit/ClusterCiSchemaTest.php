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
}
