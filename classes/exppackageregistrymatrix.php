<?php
/**
 * File containing the expPackageRegistryMatrix class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * The CI matrix of a release (spec follow-ups 16 and 17): [ClusterRunner] Matrix[] (every release: the latest
 * Exponential, PHP 8.1 and the newest, MySQL, PostgreSQL, SQLite) and FullMatrix[] (paid apps: five databases,
 * PHP 7.4 to 8.5). A line reads "exponential=6.0.x;php=8.1,8.5;database=mysql,postgresql"; php also takes a range
 * "7.4..8.5" over [ClusterRunner] PhpVersions[]. cells() makes the cells; satisfies() checks a version against a
 * Composer constraint (what the release's composer.json requires of PHP and of the Exponential kernel). Pure PHP, no
 * database and no network: the unit tests run it as it is.
 */
class expPackageRegistryMatrix
{
    const DATABASES = array( 'mysql', 'postgresql', 'sqlite', 'oracle', 'mongodb' );

    /**
     * @param string[] $lines matrix lines
     * @param string[] $phpVersions the known PHP versions, oldest first (for ranges)
     * @return array list of array( exponential, php, database ), each once, in the order of the lines
     */
    public static function cells( array $lines, array $phpVersions )
    {
        $out = array();
        foreach ( $lines as $line )
        {
            $parts = array( 'exponential' => array( '6.0.x' ), 'php' => array(), 'database' => array() );
            foreach ( explode( ';', (string) $line ) as $pair )
            {
                if ( strpos( $pair, '=' ) === false )
                    continue;
                list( $name, $value ) = array_map( 'trim', explode( '=', $pair, 2 ) );
                if ( !isset( $parts[$name] ) || $value === '' )
                    continue;
                $values = array();
                foreach ( explode( ',', $value ) as $v )
                {
                    $v = trim( $v );
                    if ( $name === 'php' && preg_match( '/^(\d+\.\d+)\.\.(\d+\.\d+)$/', $v, $m ) )
                    {
                        foreach ( $phpVersions as $known )
                            if ( version_compare( $known, $m[1], '>=' ) && version_compare( $known, $m[2], '<=' ) )
                                $values[] = $known;
                    }
                    elseif ( $name === 'database' && !in_array( $v, self::DATABASES, true ) )
                        continue;
                    elseif ( $v !== '' )
                        $values[] = $v;
                }
                $parts[$name] = array_values( array_unique( $values ) );
            }
            foreach ( $parts['exponential'] as $e )
                foreach ( $parts['php'] as $p )
                    foreach ( $parts['database'] as $d )
                        $out["$e|$p|$d"] = array( 'exponential' => $e, 'php' => $p, 'database' => $d );
        }
        return array_values( $out );
    }

    /** @return string passed when every part passed, failed when one failed, else skipped */
    public static function cellStatus( array $parts )
    {
        $statuses = array_map( function ( $p ) { return $p['status']; }, $parts );
        if ( in_array( 'failed', $statuses, true ) )
            return 'failed';
        if ( in_array( 'error', $statuses, true ) )
            return 'error';
        if ( in_array( 'skipped', $statuses, true ) )
            return 'skipped';
        return 'passed';
    }

    /**
     * Whether a version satisfies a Composer constraint: "||" alternatives, conjunctions by "," or spaces, >=, <=, >,
     * <, =, !=, ~ and ^, wildcards (6.0.*, 6.x, *) and exact versions; stability flags are ignored.
     * @return bool|null null when the constraint cannot be read
     */
    public static function satisfies( $version, $constraint )
    {
        // a line ("6.0.x", the matrix's latest Exponential): supported when a release of the line satisfies the
        // constraint (^6.0.14 allows 6.0.x), not only its .0
        if ( preg_match( '/^v?(\d+(?:\.\d+)*)\.(x|\*)$/i', trim( (string) $version ), $m ) )
        {
            for ( $patch = 0; $patch < 200; $patch++ )
            {
                $r = self::satisfies( $m[1] . '.' . $patch, $constraint );
                if ( $r === null )
                    return null;
                if ( $r )
                    return true;
            }
            return false;
        }
        $version = self::normalize( $version );
        if ( $version === null )
            return null;
        $constraint = trim( preg_replace( '/@[a-z]+/i', '', (string) $constraint ) );
        if ( $constraint === '' || $constraint === '*' )
            return true;
        foreach ( preg_split( '/\s*\|\|?\s*/', $constraint ) as $alternative )
        {
            $all = true;
            foreach ( preg_split( '/\s*,\s*|\s+/', trim( $alternative ), -1, PREG_SPLIT_NO_EMPTY ) as $part )
            {
                $r = self::single( $version, $part );
                if ( $r === null )
                    return null;
                $all = $all && $r;
            }
            if ( $all )
                return true;
        }
        return false;
    }

    /** "6.0.x" or "8.1": a version to test a constraint with (x and * become 0) */
    public static function normalize( $version )
    {
        $version = ltrim( trim( (string) $version ), 'vV' );
        $version = preg_replace( '/\.(x|\*)$/i', '.0', $version );
        return preg_match( '/^\d+(\.\d+){0,3}$/', $version ) ? $version : null;
    }

    protected static function single( $version, $part )
    {
        if ( preg_match( '/^(>=|<=|>|<|==|=|!=)\s*(.+)$/', $part, $m ) )
        {
            $other = self::normalize( $m[2] );
            return $other === null ? null : version_compare( $version, $other, $m[1] === '=' ? '==' : $m[1] );
        }
        if ( $part[0] === '~' || $part[0] === '^' )
        {
            $given = explode( '.', ltrim( substr( $part, 1 ), 'vV' ) );
            $base = self::normalize( substr( $part, 1 ) );
            if ( $base === null )
                return null;
            $pieces = array_map( 'intval', $given );
            if ( $part[0] === '~' )
            {
                if ( count( $pieces ) > 1 )
                    array_pop( $pieces );
                $pieces[count( $pieces ) - 1]++;
            }
            else
            {
                $i = 0;
                while ( $i < count( $pieces ) - 1 && $pieces[$i] === 0 )
                    $i++;
                $pieces = array_slice( $pieces, 0, $i + 1 );
                $pieces[$i]++;
            }
            return version_compare( $version, $base, '>=' ) && version_compare( $version, implode( '.', $pieces ), '<' );
        }
        if ( preg_match( '/^v?(\d+(?:\.\d+)*)\.(?:\*|x)$/i', $part, $m ) )
        {
            $pieces = explode( '.', $m[1] );
            $low = implode( '.', $pieces );
            $pieces[count( $pieces ) - 1]++;
            return version_compare( $version, $low, '>=' ) && version_compare( $version, implode( '.', $pieces ), '<' );
        }
        $exact = self::normalize( $part );
        return $exact === null ? null : version_compare( $version, $exact, '==' ) || strpos( $version . '.', $exact . '.' ) === 0;
    }
}
