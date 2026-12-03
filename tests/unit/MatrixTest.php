<?php
/**
 * The CI matrix: the cells of [ClusterRunner] Matrix[] and FullMatrix[] (PHP ranges, unknown databases dropped, each
 * cell once), a cell's state from its parts, and Composer constraints against the matrix's PHP and Exponential.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 */

class MatrixTest extends PHPUnit\Framework\TestCase
{
    public function testTheCoreMatrixHasSixCells(): void
    {
        $cells = expPackageRegistryMatrix::cells( array( 'exponential=6.0.x;php=8.1,8.5;database=mysql,postgresql,sqlite' ), array( '8.1', '8.5' ) );
        $this->assertCount( 6, $cells );
        $this->assertSame( array( 'exponential' => '6.0.x', 'php' => '8.1', 'database' => 'mysql' ), $cells[0] );
    }

    public function testAPhpRangeAndUnknownDatabases(): void
    {
        $cells = expPackageRegistryMatrix::cells( array( 'php=7.4..8.1;database=sqlite,db2', 'php=8.0;database=sqlite' ),
                                                  array( '7.4', '8.0', '8.1', '8.2' ) );
        $this->assertSame( array( '7.4', '8.0', '8.1' ), array_column( $cells, 'php' ), 'db2 dropped, 8.0 + sqlite once' );
        $this->assertSame( '6.0.x', $cells[0]['exponential'] );
    }

    public function testCellStatus(): void
    {
        $this->assertSame( 'passed', expPackageRegistryMatrix::cellStatus( array( array( 'status' => 'passed' ), array( 'status' => 'passed' ) ) ) );
        $this->assertSame( 'skipped', expPackageRegistryMatrix::cellStatus( array( array( 'status' => 'passed' ), array( 'status' => 'skipped' ) ) ) );
        $this->assertSame( 'failed', expPackageRegistryMatrix::cellStatus( array( array( 'status' => 'skipped' ), array( 'status' => 'failed' ) ) ) );
    }

    public function testConstraints(): void
    {
        $this->assertTrue( expPackageRegistryMatrix::satisfies( '8.1', '>=8.1 <8.6' ) );
        $this->assertFalse( expPackageRegistryMatrix::satisfies( '7.4', '>=8.1' ) );
        $this->assertTrue( expPackageRegistryMatrix::satisfies( '8.5', '^8.1' ) );
        $this->assertFalse( expPackageRegistryMatrix::satisfies( '7.4', '^8.1' ) );
        $this->assertTrue( expPackageRegistryMatrix::satisfies( '7.4', '^7.4 || ^8.0' ) );
        $this->assertTrue( expPackageRegistryMatrix::satisfies( '6.0.x', '^6.0' ) );
        $this->assertFalse( expPackageRegistryMatrix::satisfies( '6.0.x', '~5.4' ) );
        $this->assertTrue( expPackageRegistryMatrix::satisfies( '6.0.x', '6.0.*' ) );
        // a line is supported when a release of it is (the matrix's latest 6.0.x and a kernel requirement ^6.0.14)
        $this->assertTrue( expPackageRegistryMatrix::satisfies( '6.0.x', '^6.0.14' ) );
        $this->assertTrue( expPackageRegistryMatrix::satisfies( '6.0.x', '>=6.0.10 <6.0.20' ) );
        $this->assertFalse( expPackageRegistryMatrix::satisfies( '6.0.x', '^6.1' ) );
        $this->assertFalse( expPackageRegistryMatrix::satisfies( '6.0.x', '^5.4.2' ) );
        $this->assertNull( expPackageRegistryMatrix::satisfies( '6.0.x', 'dev-main' ) );
        $this->assertTrue( expPackageRegistryMatrix::satisfies( '8.3', '*' ) );
        $this->assertNull( expPackageRegistryMatrix::satisfies( '8.3', 'dev-main' ) );
    }
}
