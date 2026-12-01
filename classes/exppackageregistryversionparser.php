<?php
/**
 * File containing the expPackageRegistryVersionParser class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version); the normalization follows composer/semver's
 *          VersionParser (MIT, Copyright (c) 2015 Composer), so the registry and Composer agree on every version.
 * @package exp_package_registry
 */

/**
 * Version strings the way Composer reads them: tags normalize to four numbers plus a stability suffix
 * (v6.0.15 -> 6.0.15.0, 1.0.0-beta2 -> 1.0.0.0-beta2), numeric branches to a dev version (1.x -> 1.9999999.9999999.9999999-dev,
 * shown as 1.x-dev) and every other branch to dev-<name>. A tag that does not normalize is not a version and is
 * skipped by the crawler, as on Packagist.
 */
class expPackageRegistryVersionParser
{
    const MODIFIER = '[._-]?(?:(stable|beta|b|RC|alpha|a|patch|pl|p)((?:[.-]?\d+)*+)?)?([.-]?dev)?';

    /** @return string|null the normalized version, null when the string is not a version */
    public static function normalize( $version )
    {
        $version = trim( (string) $version );
        if ( in_array( $version, array( 'master', 'trunk', 'default' ), true ) )
            $version = 'dev-' . $version;
        if ( stripos( $version, 'dev-' ) === 0 )
            return 'dev-' . substr( $version, 4 );
        if ( preg_match( '{^([^,\s+]++)\+[^\s]++$}', $version, $m ) )
            $version = $m[1];
        $index = null;
        if ( preg_match( '{^v?(\d{1,5}+)(\.\d++)?(\.\d++)?(\.\d++)?' . self::MODIFIER . '$}i', $version, $matches ) )
        {
            $version = $matches[1]
                . ( !empty( $matches[2] ) ? $matches[2] : '.0' )
                . ( !empty( $matches[3] ) ? $matches[3] : '.0' )
                . ( !empty( $matches[4] ) ? $matches[4] : '.0' );
            $index = 5;
        }
        elseif ( preg_match( '{^v?(\d{4}(?:[.:-]?\d{2}){1,6}(?:[.:-]?\d{1,3}){0,2})' . self::MODIFIER . '$}i', $version, $matches ) )
        {
            $version = (string) preg_replace( '{\D}', '.', $matches[1] );
            $index = 2;
        }
        if ( $index !== null )
        {
            if ( !empty( $matches[$index] ) )
            {
                if ( $matches[$index] === 'stable' )
                    return $version;
                $version .= '-' . self::expandStability( $matches[$index] )
                          . ( isset( $matches[$index + 1] ) && $matches[$index + 1] !== '' ? ltrim( $matches[$index + 1], '.-' ) : '' );
            }
            if ( !empty( $matches[$index + 2] ) )
                $version .= '-dev';
            return $version;
        }
        if ( preg_match( '{(.*?)[.-]?dev$}i', $version, $m ) )
        {
            $normalized = self::normalizeBranch( $m[1] );
            if ( strpos( $normalized, 'dev-' ) === false )
                return $normalized;
        }
        return null;
    }

    /** @return string 1.x -> 1.9999999.9999999.9999999-dev; any other name -> dev-<name> */
    public static function normalizeBranch( $name )
    {
        $name = trim( (string) $name );
        if ( preg_match( '{^v?(\d++)(\.(?:\d++|[xX*]))?(\.(?:\d++|[xX*]))?(\.(?:\d++|[xX*]))?$}i', $name, $matches ) )
        {
            $version = '';
            for ( $i = 1; $i < 5; ++$i )
                $version .= isset( $matches[$i] ) ? str_replace( array( '*', 'X' ), 'x', $matches[$i] ) : '.x';
            return str_replace( 'x', '9999999', $version ) . '-dev';
        }
        return 'dev-' . $name;
    }

    /**
     * The version a branch is published as, and its normalized form, the way Composer's VcsRepository names them.
     * @return array( pretty, normalized )
     */
    public static function branchVersion( $branch )
    {
        $normalized = self::normalizeBranch( $branch );
        if ( strpos( $normalized, 'dev-' ) === 0 )
            return array( 'dev-' . $branch, 'dev-' . $branch );
        return array( (string) preg_replace( '{(\.9{7})+}', '.x', $normalized ), $normalized );
    }

    public static function expandStability( $stability )
    {
        $stability = strtolower( $stability );
        switch ( $stability )
        {
            case 'a':
                return 'alpha';
            case 'b':
                return 'beta';
            case 'p':
            case 'pl':
                return 'patch';
            case 'rc':
                return 'RC';
            default:
                return $stability;
        }
    }

    /** @return string stable, RC, beta, alpha or dev */
    public static function stability( $normalized )
    {
        $normalized = (string) $normalized;
        if ( strpos( $normalized, 'dev-' ) === 0 || substr( $normalized, -4 ) === '-dev' )
            return 'dev';
        if ( preg_match( '{-(alpha|beta|RC)}i', $normalized, $m ) )
            return $m[1] === 'rc' ? 'RC' : $m[1];
        return 'stable';
    }

    /** @return int <0, 0, >0 like strcmp, for normalized versions (dev-<branch> sorts below every number) */
    public static function compare( $a, $b )
    {
        $a = (string) $a;
        $b = (string) $b;
        $devA = strpos( $a, 'dev-' ) === 0;
        $devB = strpos( $b, 'dev-' ) === 0;
        if ( $devA || $devB )
            return $devA && $devB ? strcmp( $a, $b ) : ( $devA ? -1 : 1 );
        return version_compare( $a, $b );
    }
}
