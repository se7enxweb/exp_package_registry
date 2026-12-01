<?php
/**
 * File containing the expPackageRegistryDownloads class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * Download statistics (table exppkg_download): one counter per package, version and day (day_key = YYYYMMDD in
 * UTC). Packagist keeps these in Redis and rolls them up; here they are rows, counted when a dist is served or when
 * Composer reports an install through notify-batch (metadata mode, where the code comes from the VCS host).
 */
class expPackageRegistryDownloads
{
    public static function dayKey( $time = null )
    {
        return (int) gmdate( 'Ymd', $time === null ? time() : (int) $time );
    }

    /** Counts one download of a version. */
    public static function count( $packageID, $versionID, $hits = 1 )
    {
        $db = eZDB::instance();
        $packageID = (int) $packageID;
        $versionID = (int) $versionID;
        $hits = max( 1, (int) $hits );
        $day = self::dayKey();
        $db->begin();
        $rows = $db->arrayQuery( "SELECT hits FROM exppkg_download WHERE package_id = $packageID AND version_id = $versionID AND day_key = $day" );
        if ( $rows )
            $db->query( "UPDATE exppkg_download SET hits = hits + $hits WHERE package_id = $packageID AND version_id = $versionID AND day_key = $day" );
        else
            $db->query( "INSERT INTO exppkg_download ( package_id, version_id, day_key, hits ) VALUES ( $packageID, $versionID, $day, $hits )" );
        $db->query( "UPDATE exppkg_package SET downloads = downloads + $hits WHERE id = $packageID" );
        $db->commit();
    }

    /** @return array total, monthly (30 days), daily (today) of a package, or of the whole registry when $packageID is 0 */
    public static function summary( $packageID = 0 )
    {
        $db = eZDB::instance();
        $where = $packageID ? 'package_id = ' . (int) $packageID . ' AND ' : '';
        $sum = function ( $since ) use ( $db, $where )
        {
            $rows = $db->arrayQuery( "SELECT SUM(hits) AS n FROM exppkg_download WHERE {$where}day_key >= " . (int) $since );
            $row = $rows ? array_change_key_case( $rows[0], CASE_LOWER ) : array();
            return isset( $row['n'] ) ? (int) $row['n'] : 0;
        };
        return array(
            'total' => $sum( 0 ),
            'monthly' => $sum( self::dayKey( time() - 29 * 86400 ) ),
            'daily' => $sum( self::dayKey() ),
        );
    }

    /** @return array list of hash(day, label, hits) for the last $days days, oldest first */
    public static function daily( $packageID = 0, $days = 30 )
    {
        $db = eZDB::instance();
        $since = self::dayKey( time() - ( $days - 1 ) * 86400 );
        $where = $packageID ? 'package_id = ' . (int) $packageID . ' AND ' : '';
        $counts = array();
        foreach ( (array) $db->arrayQuery( "SELECT day_key, SUM(hits) AS n FROM exppkg_download WHERE {$where}day_key >= $since GROUP BY day_key" ) as $row )
        {
            $row = array_change_key_case( $row, CASE_LOWER );
            $counts[(int) $row['day_key']] = (int) $row['n'];
        }
        $max = $counts ? max( $counts ) : 0;
        $out = array();
        for ( $i = $days - 1; $i >= 0; $i-- )
        {
            $t = time() - $i * 86400;
            $key = self::dayKey( $t );
            $n = isset( $counts[$key] ) ? $counts[$key] : 0;
            $out[] = array( 'day' => $key, 'label' => gmdate( 'M j', $t ), 'hits' => $n, 'pct' => $max ? (int) round( 100 * $n / $max ) : 0 );
        }
        return $out;
    }

    /** @return array version_id => total hits */
    public static function perVersion( $packageID )
    {
        $db = eZDB::instance();
        $out = array();
        foreach ( (array) $db->arrayQuery( 'SELECT version_id, SUM(hits) AS n FROM exppkg_download WHERE package_id = ' . (int) $packageID . ' GROUP BY version_id' ) as $row )
        {
            $row = array_change_key_case( $row, CASE_LOWER );
            $out[(int) $row['version_id']] = (int) $row['n'];
        }
        return $out;
    }
}
