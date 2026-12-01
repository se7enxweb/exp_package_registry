<?php
/**
 * File containing the expPackageRegistryCrawler class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * The crawl of one package, the counterpart of Packagist's Updater: fetch the repository into its mirror, read the
 * composer.json of every tag and branch, add new versions, update changed branches, remove versions whose ref is
 * gone, take the package's description, type, keywords, license and readme from the default branch, then queue the
 * dist builds and the checks of what changed and rewrite the package's Composer metadata.
 *
 * Rules taken over from Packagist:
 * - a tag is a version only when it normalizes (VersionParser) and its composer.json names this package;
 * - a branch becomes dev-<branch>, or <n>.x-dev for a numeric branch;
 * - a stable tag is immutable: when a published tag is moved to another commit, the published reference is kept
 *   and the crawl reports it (Packagist's "stable immutability gate"); pre-releases and branches follow their ref.
 */
class expPackageRegistryCrawler
{
    /**
     * @param array $options sync (build and scan now instead of queueing), log (callable for progress lines)
     * @return array hash added, updated, removed, kept, skipped (lists of versions), warnings, default_branch
     */
    public static function crawl( expPackageRegistryPackage $package, array $options = array() )
    {
        $log = isset( $options['log'] ) && is_callable( $options['log'] ) ? $options['log'] : function () {};
        $sync = !empty( $options['sync'] );
        $report = array( 'added' => array(), 'updated' => array(), 'removed' => array(), 'kept' => array(), 'skipped' => array(), 'warnings' => array() );
        $lock = fopen( expPackageRegistry::dir( 'locks' ) . '/crawl-' . (int) $package->attribute( 'id' ) . '.lock', 'c' );
        if ( !$lock || !flock( $lock, LOCK_EX | LOCK_NB ) )
            throw new expPackageRegistryException( 'A crawl of this package is already running.' );
        try
        {
            $report = self::crawlLocked( $package, $report, $log, $sync );
        }
        catch ( expPackageRegistryException $e )
        {
            $package->setAttribute( 'state', 'failed' );
            $package->setAttribute( 'last_error', mb_substr( $e->getMessage(), 0, 500 ) );
            $package->setAttribute( 'crawled', time() );
            $package->store();
            flock( $lock, LOCK_UN );
            fclose( $lock );
            throw $e;
        }
        flock( $lock, LOCK_UN );
        fclose( $lock );
        return $report;
    }

    protected static function crawlLocked( expPackageRegistryPackage $package, array $report, $log, $sync )
    {
        $name = (string) $package->attribute( 'name' );
        $dir = expPackageRegistryGit::mirrorDir( $package );
        $default = expPackageRegistryGit::fetch( $package );
        $report['default_branch'] = $default;
        $log( "fetched $name (default branch $default)" );
        $max = max( 1, (int) expPackageRegistry::setting( 'Crawler', 'MaxVersions', 500 ) );

        // what the repository has now: normalized version => hash(pretty, sha, time, development, branch)
        $found = array();
        foreach ( expPackageRegistryGit::refs( $dir, 'tags' ) as $tag => $ref )
        {
            $normalized = expPackageRegistryVersionParser::normalize( $tag );
            if ( $normalized === null || strpos( $normalized, 'dev-' ) === 0 )
            {
                $report['skipped'][] = "$tag (not a version)";
                continue;
            }
            // two tags for one version (v1.0.0 and 1.0.0): the first wins, as in Composer
            if ( isset( $found[$normalized] ) )
                continue;
            $found[$normalized] = array( 'pretty' => $tag, 'sha' => $ref['sha'], 'time' => $ref['time'], 'development' => 0, 'branch' => '' );
        }
        foreach ( expPackageRegistryGit::refs( $dir, 'heads' ) as $branch => $ref )
        {
            list( $pretty, $normalized ) = expPackageRegistryVersionParser::branchVersion( $branch );
            if ( isset( $found[$normalized] ) )
                continue;
            $found[$normalized] = array( 'pretty' => $pretty, 'sha' => $ref['sha'], 'time' => $ref['time'], 'development' => 1, 'branch' => $branch );
        }
        if ( count( $found ) > $max )
        {
            uasort( $found, function ( $a, $b ) { return $b['time'] - $a['time']; } );
            $found = array_slice( $found, 0, $max, true );
            $report['warnings'][] = "only the newest $max versions are read ([Crawler] MaxVersions)";
        }

        $existing = array();
        foreach ( $package->versions() as $version )
            $existing[$version->attribute( 'version_normalized' )] = $version;

        $changed = array();
        $defaultComposer = null;
        $defaultSha = '';
        foreach ( $found as $normalized => $ref )
        {
            $old = isset( $existing[$normalized] ) ? $existing[$normalized] : null;
            if ( $old && $old->attribute( 'reference' ) === $ref['sha'] )
            {
                if ( $ref['development'] && $ref['branch'] === $default )
                {
                    $defaultComposer = $old->composer();
                    $defaultSha = $ref['sha'];
                    self::markDefault( $old, true );
                }
                continue;
            }
            if ( $old && !$ref['development'] && expPackageRegistryVersionParser::stability( $normalized ) === 'stable'
                 && expPackageRegistry::enabled( 'Crawler', 'ImmutableStableTags', true ) )
            {
                $report['kept'][] = $ref['pretty'];
                $report['warnings'][] = "the tag {$ref['pretty']} was moved to " . substr( $ref['sha'], 0, 12 ) . '; the published reference '
                                      . substr( $old->attribute( 'reference' ), 0, 12 ) . ' is kept (a stable tag is immutable)';
                continue;
            }
            $json = expPackageRegistryGit::show( $dir, $ref['sha'], 'composer.json' );
            $composer = $json === null ? null : json_decode( $json, true );
            if ( !is_array( $composer ) )
            {
                $report['skipped'][] = $ref['pretty'] . ( $json === null ? ' (no composer.json)' : ' (composer.json is not valid JSON)' );
                continue;
            }
            if ( !isset( $composer['name'] ) || strtolower( (string) $composer['name'] ) !== $name )
            {
                $report['skipped'][] = $ref['pretty'] . ' (composer.json names ' . ( isset( $composer['name'] ) ? $composer['name'] : 'no package' ) . ')';
                continue;
            }
            $now = time();
            $version = $old ?: new expPackageRegistryVersion( array( 'package_id' => (int) $package->attribute( 'id' ), 'created' => $now ) );
            $version->setAttribute( 'version', mb_substr( $ref['pretty'], 0, 100 ) );
            $version->setAttribute( 'version_normalized', $normalized );
            $version->setAttribute( 'development', $ref['development'] );
            $version->setAttribute( 'reference', $ref['sha'] );
            $version->setAttribute( 'released', $ref['time'] );
            $version->setAttribute( 'data', json_encode( self::cleanComposer( $composer ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
            $version->setAttribute( 'license', mb_substr( implode( ', ', (array) ( isset( $composer['license'] ) ? $composer['license'] : array() ) ), 0, 120 ) );
            $version->setAttribute( 'is_default', $ref['development'] && $ref['branch'] === $default ? 1 : 0 );
            // a new reference needs a new dist and a new scan
            $version->setAttribute( 'dist_file', '' );
            $version->setAttribute( 'dist_sha1', '' );
            $version->setAttribute( 'dist_sha256', '' );
            $version->setAttribute( 'dist_size', 0 );
            $version->setAttribute( 'signature', '' );
            $version->setAttribute( 'built', 0 );
            $version->setAttribute( 'scan_state', '' );
            $version->setAttribute( 'scan_id', 0 );
            $version->setAttribute( 'blocked', 0 );
            $version->setAttribute( 'modified', $now );
            $version->store();
            $report[$old ? 'updated' : 'added'][] = $ref['pretty'];
            $changed[] = $version;
            if ( $ref['development'] && $ref['branch'] === $default )
            {
                $defaultComposer = $composer;
                $defaultSha = $ref['sha'];
            }
        }

        // versions whose tag or branch is gone
        foreach ( $existing as $normalized => $version )
        {
            if ( isset( $found[$normalized] ) )
                continue;
            if ( !$version->isDevelopment() && expPackageRegistry::enabled( 'Crawler', 'KeepDeletedTags', true ) )
            {
                $report['warnings'][] = 'the tag ' . $version->attribute( 'version' ) . ' is gone from the repository; the published version is kept';
                continue;
            }
            $report['removed'][] = $version->attribute( 'version' );
            $version->purge();
        }

        // the package's own data comes from the default branch, else from the newest version
        if ( $defaultComposer === null )
        {
            $versions = $package->versions();
            if ( $versions )
                $defaultComposer = $versions[0]->composer();
        }
        $now = time();
        if ( is_array( $defaultComposer ) )
        {
            $package->setAttribute( 'description', mb_substr( (string) ( isset( $defaultComposer['description'] ) ? $defaultComposer['description'] : '' ), 0, 500 ) );
            $package->setAttribute( 'type', mb_substr( (string) ( isset( $defaultComposer['type'] ) ? $defaultComposer['type'] : 'library' ), 0, 60 ) );
            $package->setAttribute( 'keywords', mb_substr( implode( ',', array_map( 'strval', (array) ( isset( $defaultComposer['keywords'] ) ? $defaultComposer['keywords'] : array() ) ) ), 0, 500 ) );
            $package->setAttribute( 'homepage', mb_substr( (string) ( isset( $defaultComposer['homepage'] ) ? $defaultComposer['homepage'] : '' ), 0, 500 ) );
            $package->setAttribute( 'license', mb_substr( implode( ', ', (array) ( isset( $defaultComposer['license'] ) ? $defaultComposer['license'] : array() ) ), 0, 120 ) );
            $abandoned = isset( $defaultComposer['abandoned'] ) ? $defaultComposer['abandoned'] : false;
            $package->setAttribute( 'abandoned', $abandoned ? 1 : 0 );
            $package->setAttribute( 'replacement', is_string( $abandoned ) ? mb_substr( $abandoned, 0, 191 ) : '' );
        }
        if ( $defaultSha !== '' )
            $package->setAttribute( 'readme', self::readme( $dir, $defaultSha ) );
        $package->setAttribute( 'latest', self::latestStable( $package ) );
        $package->setAttribute( 'state', 'ok' );
        $package->setAttribute( 'last_error', $report['warnings'] ? mb_substr( implode( '; ', $report['warnings'] ), 0, 500 ) : '' );
        $package->setAttribute( 'crawled', $now );
        $package->setAttribute( 'modified', $now );
        $package->store();
        $log( sprintf( '%s: %d added, %d updated, %d removed, %d skipped', $name, count( $report['added'] ), count( $report['updated'] ), count( $report['removed'] ), count( $report['skipped'] ) ) );

        foreach ( $changed as $version )
        {
            if ( $package->effectiveDistMode() === 'dist' )
                expPackageRegistry::requestBuild( $version, $sync );
            elseif ( !$version->isDevelopment() )
                expPackageRegistry::requestScan( $version, $sync );
        }
        expPackageRegistryMetadata::dumpPackage( $package );
        return $report;
    }

    /** Sets or clears the default-branch mark of a version (one default per package). */
    protected static function markDefault( expPackageRegistryVersion $version, $isDefault )
    {
        if ( (int) $version->attribute( 'is_default' ) === ( $isDefault ? 1 : 0 ) )
            return;
        $version->setAttribute( 'is_default', $isDefault ? 1 : 0 );
        $version->store();
    }

    /** The keys of a composer.json the metadata carries (Packagist's Version entity); everything else is dropped. */
    public static function cleanComposer( array $composer )
    {
        $keep = array( 'name', 'description', 'keywords', 'homepage', 'license', 'authors', 'type', 'support', 'funding',
                       'require', 'require-dev', 'conflict', 'provide', 'replace', 'suggest', 'autoload', 'autoload-dev',
                       'extra', 'bin', 'target-dir', 'include-path', 'abandoned', 'php-ext' );
        $out = array();
        foreach ( $keep as $key )
            if ( array_key_exists( $key, $composer ) && $composer[$key] !== array() && $composer[$key] !== null )
                $out[$key] = $composer[$key];
        if ( isset( $out['name'] ) )
            $out['name'] = strtolower( (string) $out['name'] );
        return $out;
    }

    /** @return string the readme of a commit (README.md, README, readme.md ... at the top), at most 512 KB */
    protected static function readme( $dir, $sha )
    {
        foreach ( expPackageRegistryGit::topLevel( $dir, $sha ) as $file )
        {
            if ( preg_match( '/^readme(\.(md|markdown|txt))?$/i', $file ) )
            {
                $text = (string) expPackageRegistryGit::show( $dir, $sha, $file );
                return substr( $text, 0, 524288 );
            }
        }
        return '';
    }

    /** @return string the newest stable version's pretty name, else the newest tag's, else '' */
    public static function latestStable( expPackageRegistryPackage $package )
    {
        $tags = $package->versions( false );
        foreach ( $tags as $version )
            if ( !(int) $version->attribute( 'blocked' ) && expPackageRegistryVersionParser::stability( $version->attribute( 'version_normalized' ) ) === 'stable' )
                return (string) $version->attribute( 'version' );
        return $tags ? (string) $tags[0]->attribute( 'version' ) : '';
    }
}
