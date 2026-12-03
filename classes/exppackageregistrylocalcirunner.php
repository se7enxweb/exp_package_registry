<?php
/**
 * File containing the expPackageRegistryLocalCiRunner class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * The checks of a release, run in the worker that handles the job (expPackageRegistryCiRunner). Each check reports
 * passed, failed, skipped (a tool is missing or the check is switched off) or error (the check itself could not
 * run); a failed check whose id is in [Scan] Blocking[] blocks the release. The checks follow the App Store spec
 * (round 5 and the paid-app follow-ups 12 and 13):
 *
 *   php-lint      php -l of every PHP file on each PHP of [Scan] PhpBinaries[] (the supported versions)
 *   composer-audit  known vulnerable dependencies: composer audit of the release's composer.lock, or of a lock
 *                 resolved for it without installing anything (composer update --no-install)
 *   encoded       obfuscated or encoded code (ionCube, eval of decoded strings, long encoded blobs)
 *   license       a license in composer.json and a LICENSE/COPYING file; GPL-compatible for a public package
 *   docs          a README and a changelog (CHANGELOG* or doc/changelog*)
 *   design-rules  the kernel's design rules on the templates (AdminStylingRulesTest: no <style>, no style="",
 *                 no inline event handlers)
 *   api-rules     the machine-checkable rules drawn from the documented API rules ([StandardsRules] Rules[])
 *   codestyle     the kernel's phpcs rules (phpcs.xml.dist, as bin/php/checkcodestyle.php) when the dev tools exist
 *   phpstan       the kernel's phpstan at [Scan] PhpstanLevel when [Scan] Phpstan=enabled (else on the cluster runner)
 *
 * No AI review is part of it.
 */
class expPackageRegistryLocalCiRunner implements expPackageRegistryCiRunner
{
    /** @var int the most PHP files a check reads */
    const MAX_FILES = 5000;

    public function id()
    {
        return 'local';
    }

    public function submit( expPackageRegistryScan $scan, expPackageRegistryPackage $package, expPackageRegistryVersion $version, $workDir )
    {
        $checks = array();
        $files = self::files( $workDir );
        foreach ( array( 'php-lint', 'composer-audit', 'encoded', 'license', 'docs', 'design-rules', 'api-rules', 'codestyle', 'phpstan' ) as $id )
        {
            $method = 'check' . str_replace( ' ', '', ucwords( str_replace( '-', ' ', $id ) ) );
            $started = microtime( true );
            try
            {
                $result = $this->$method( $workDir, $files, $package, $version );
            }
            catch ( Exception $e )
            {
                $result = array( 'status' => 'error', 'message' => mb_substr( $e->getMessage(), 0, 300 ) );
            }
            $result += array( 'message' => '', 'details' => array() );
            $result['id'] = $id;
            $result['label'] = self::label( $id );
            $result['seconds'] = round( microtime( true ) - $started, 2 );
            $result['details'] = array_slice( array_map( function ( $d ) use ( $workDir ) { return str_replace( $workDir . '/', '', (string) $d ); }, (array) $result['details'] ), 0, 50 );
            $checks[] = $result;
        }
        return array( 'checks' => $checks, 'files' => count( $files ) );
    }

    public static function label( $id )
    {
        $labels = array( 'php-lint' => 'PHP syntax', 'composer-audit' => 'Known vulnerable dependencies', 'encoded' => 'Encoded or obfuscated code',
                         'license' => 'License', 'docs' => 'README and changelog', 'design-rules' => 'Design rules (templates)',
                         'api-rules' => 'API and architecture rules', 'codestyle' => 'Code style (phpcs)', 'phpstan' => 'Static analysis (phpstan)' );
        return isset( $labels[$id] ) ? $labels[$id] : $id;
    }

    /** @return string[] the files of the release (relative paths), at most MAX_FILES * 4 */
    protected static function files( $dir )
    {
        $out = array();
        if ( !is_dir( $dir ) )
            return $out;
        $it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
        foreach ( $it as $file )
        {
            if ( $file->isLink() || !$file->isFile() )
                continue;
            $relative = substr( $file->getPathname(), strlen( $dir ) + 1 );
            if ( strpos( $relative, 'vendor/' ) === 0 || strpos( $relative, '/vendor/' ) !== false || strpos( $relative, 'node_modules/' ) !== false )
                continue;
            $out[] = $relative;
            if ( count( $out ) >= self::MAX_FILES * 4 )
                break;
        }
        sort( $out );
        return $out;
    }

    protected static function php( array $files )
    {
        return array_slice( array_values( array_filter( $files, function ( $f ) { return preg_match( '/\.(php|phtml|inc)$/i', $f ); } ) ), 0, self::MAX_FILES );
    }

    /** Runs a command without a shell, at nice 15, under a timeout. @return array( exit code, output ) */
    public static function exec( array $command, $cwd = null, $timeout = 120, array $env = array() )
    {
        $command = array_merge( array( 'nice', '-n', '15', 'timeout', (string) (int) $timeout ), $command );
        $env += array( 'PATH' => getenv( 'PATH' ) ?: '/usr/local/bin:/usr/bin:/bin', 'LANG' => 'C', 'HOME' => expPackageRegistry::dir( 'home' ) );
        $out = tempnam( expPackageRegistry::dir( 'tmp' ), 'ci-' );
        $pipes = array();
        $proc = proc_open( $command, array( 0 => array( 'file', '/dev/null', 'r' ), 1 => array( 'file', $out, 'w' ), 2 => array( 'file', $out, 'a' ) ), $pipes, $cwd, $env );
        if ( !is_resource( $proc ) )
            return array( 127, 'could not start ' . $command[5] );
        $code = proc_close( $proc );
        $text = (string) file_get_contents( $out );
        @unlink( $out );
        return array( $code, $text );
    }

    /**
     * PHP source with comments, strings and inline HTML blanked out (newlines kept, so line numbers stay): patterns
     * about code (eval of decoded strings, the API rules) must not match a rule list or a comment that names them.
     */
    public static function codeOnly( $source )
    {
        if ( strpos( $source, '<?' ) === false )
            return '';
        $out = '';
        foreach ( @token_get_all( $source ) as $token )
        {
            if ( is_array( $token ) )
            {
                if ( in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT, T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML ), true ) )
                    $out .= str_repeat( "\n", substr_count( $token[1], "\n" ) ) . ' ';
                else
                    $out .= $token[1];
            }
            else
                $out .= $token;
        }
        return $out;
    }

    protected function checkPhpLint( $dir, array $files )
    {
        $php = self::php( $files );
        if ( !$php )
            return array( 'status' => 'passed', 'message' => 'no PHP files' );
        $binaries = array();
        foreach ( (array) expPackageRegistry::setting( 'Scan', 'PhpBinaries', array( PHP_BINARY ) ) as $label => $binary )
            if ( is_string( $binary ) && is_executable( $binary ) )
                $binaries[is_string( $label ) ? $label : $binary] = $binary;
        if ( !$binaries )
            return array( 'status' => 'skipped', 'message' => 'no PHP binary of [Scan] PhpBinaries[] exists here' );
        $errors = array();
        $versions = array();
        foreach ( $binaries as $label => $binary )
        {
            list( , $v ) = self::exec( array( $binary, '-n', '-v' ), null, 20 );
            $v = preg_match( '/^PHP (\d+\.\d+)/', $v, $m ) ? $m[1] : (string) $label;
            $versions[] = $v;
            foreach ( $php as $file )
            {
                list( $code, $out ) = self::exec( array( $binary, '-n', '-l', $dir . '/' . $file ), $dir, 30 );
                if ( $code !== 0 )
                    $errors[] = "PHP $v: " . trim( preg_replace( '/\s+/', ' ', str_replace( 'Errors parsing ' . $dir . '/' . $file, '', $out ) ) );
            }
        }
        $message = count( $php ) . ' PHP files on PHP ' . implode( ', ', $versions );
        return $errors ? array( 'status' => 'failed', 'message' => count( $errors ) . ' syntax errors; ' . $message, 'details' => $errors )
                       : array( 'status' => 'passed', 'message' => $message );
    }

    protected function checkComposerAudit( $dir, array $files, expPackageRegistryPackage $package )
    {
        if ( !expPackageRegistry::enabled( 'Scan', 'ComposerAudit', true ) )
            return array( 'status' => 'skipped', 'message' => 'switched off ([Scan] ComposerAudit)' );
        $composer = (string) expPackageRegistry::setting( 'Scan', 'Composer', '' );
        if ( $composer === '' || !is_file( $composer ) )
            return array( 'status' => 'skipped', 'message' => 'no Composer binary ([Scan] Composer)' );
        $json = json_decode( (string) @file_get_contents( "$dir/composer.json" ), true );
        if ( !is_array( $json ) )
            return array( 'status' => 'failed', 'message' => 'composer.json is missing or not valid JSON' );
        $require = isset( $json['require'] ) ? (array) $json['require'] : array();
        $require = array_filter( $require, function ( $name ) { return strpos( $name, '/' ) !== false; }, ARRAY_FILTER_USE_KEY );
        if ( !$require && !is_file( "$dir/composer.lock" ) )
            return array( 'status' => 'passed', 'message' => 'no package dependencies' );
        $audit = expPackageRegistry::dir( 'ci/audit-' . getmypid() . '-' . bin2hex( random_bytes( 4 ) ) );
        $env = array( 'COMPOSER_HOME' => expPackageRegistry::dir( 'ci/composer-home' ), 'COMPOSER_CACHE_DIR' => expPackageRegistry::dir( 'ci/composer-cache' ),
                      'COMPOSER_NO_INTERACTION' => '1', 'COMPOSER_ALLOW_SUPERUSER' => '1', 'COMPOSER_ROOT_VERSION' => '1.0.0' );
        $timeout = (int) expPackageRegistry::setting( 'Scan', 'AuditTimeout', 300 );
        $resolved = 'the release\'s composer.lock';
        if ( is_file( "$dir/composer.lock" ) )
            copy( "$dir/composer.lock", "$audit/composer.lock" );
        $project = array( 'name' => 'exp-registry/audit', 'require' => $require ?: new stdClass(), 'minimum-stability' => 'dev', 'prefer-stable' => true,
                          'config' => array( 'allow-plugins' => false ) );
        $repositories = array();
        foreach ( (array) expPackageRegistry::setting( 'Scan', 'AuditRepositories', array() ) as $url )
            $repositories[] = array( 'type' => 'composer', 'url' => $url );
        if ( $repositories )
        {
            $project['repositories'] = $repositories;
            foreach ( $repositories as $r )
                if ( stripos( $r['url'], 'http://' ) === 0 )
                    $project['config']['secure-http'] = false;
        }
        if ( !is_file( "$audit/composer.lock" ) || isset( $json['require'] ) )
        {
            file_put_contents( "$audit/composer.json", json_encode( $project, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
            if ( !is_file( "$audit/composer.lock" ) )
            {
                list( $code, $out ) = self::exec( array( PHP_BINARY, $composer, 'update', '--no-install', '--no-scripts', '--no-plugins', '--ignore-platform-reqs',
                                                         '--no-progress', '--no-interaction', '--working-dir=' . $audit ), $audit, $timeout, $env );
                if ( $code !== 0 )
                {
                    expPackageRegistryGit::removeTree( $audit );
                    return array( 'status' => 'error', 'message' => 'the dependencies could not be resolved for the audit', 'details' => array_slice( explode( "\n", trim( $out ) ), -8 ) );
                }
                $resolved = 'a lock resolved for its requirements';
            }
        }
        list( $code, $out ) = self::exec( array( PHP_BINARY, $composer, 'audit', '--locked', '--format=json', '--abandoned=ignore', '--no-interaction', '--working-dir=' . $audit ), $audit, $timeout, $env );
        expPackageRegistryGit::removeTree( $audit );
        $start = strpos( $out, '{' );
        $end = strrpos( $out, '}' );
        $report = $start !== false && $end !== false ? json_decode( substr( $out, $start, $end - $start + 1 ), true ) : null;
        if ( !is_array( $report ) )
            return array( 'status' => 'error', 'message' => 'composer audit gave no report', 'details' => array_slice( explode( "\n", trim( $out ) ), -5 ) );
        $details = array();
        foreach ( isset( $report['advisories'] ) ? (array) $report['advisories'] : array() as $name => $list )
            foreach ( (array) $list as $a )
                $details[] = $name . ': ' . ( isset( $a['title'] ) ? $a['title'] : '' ) . ( isset( $a['cve'] ) && $a['cve'] ? ' (' . $a['cve'] . ')' : '' );
        return $details ? array( 'status' => 'failed', 'message' => count( $details ) . ' known vulnerabilities in ' . $resolved, 'details' => $details )
                        : array( 'status' => 'passed', 'message' => 'no known vulnerabilities in ' . $resolved );
    }

    protected function checkEncoded( $dir, array $files )
    {
        $patterns = array(
            // what an encoded file does (its loader check, header or loader call), not a file that names the encoder
            '/extension_loaded\s*\(\s*[\'"]ionCube Loader|\bsg_load\s*\(|\b_il_exec\s*\(|^<\?php\s*\/\/0[0-9a-f]{2}/im' => 'ionCube or SourceGuardian encoded file',
            '/\beval\s*\(\s*(base64_decode|gzinflate|gzuncompress|gzdecode|str_rot13|strrev|hex2bin|convert_uudecode)\s*\(/i' => 'eval of decoded code',
            '/\b(assert|create_function)\s*\(\s*(base64_decode|gzinflate|str_rot13)\s*\(/i' => 'code built from a decoded string',
            '/[A-Za-z0-9+\/=]{4000,}/' => 'a long encoded blob in PHP code',
            '/(\\\\x[0-9a-f]{2}){60,}/i' => 'a long hex-escaped string in PHP code',
        );
        $found = array();
        foreach ( self::php( $files ) as $file )
        {
            $text = (string) @file_get_contents( $dir . '/' . $file, false, null, 0, 4194304 );
            $code = self::codeOnly( $text );
            foreach ( $patterns as $pattern => $what )
                if ( preg_match( $pattern, strpos( $what, 'eval' ) !== false || strpos( $what, 'decoded' ) !== false ? $code : $text ) )
                {
                    $found[] = "$file: $what";
                    break;
                }
        }
        return $found ? array( 'status' => 'failed', 'message' => count( $found ) . ' files look encoded or obfuscated', 'details' => $found )
                      : array( 'status' => 'passed', 'message' => 'no encoded or obfuscated code found' );
    }

    protected function checkLicense( $dir, array $files, expPackageRegistryPackage $package )
    {
        $json = json_decode( (string) @file_get_contents( "$dir/composer.json" ), true );
        $licenses = is_array( $json ) && isset( $json['license'] ) ? (array) $json['license'] : array();
        $file = '';
        foreach ( $files as $f )
            if ( preg_match( '{^(LICENSE|LICENCE|COPYING)(\.(md|txt))?$}i', $f ) )
            {
                $file = $f;
                break;
            }
        $problems = array();
        if ( !$licenses )
            $problems[] = 'composer.json has no "license"';
        if ( $file === '' )
            $problems[] = 'no LICENSE or COPYING file at the top';
        if ( $problems )
            return array( 'status' => 'failed', 'message' => implode( '; ', $problems ), 'details' => $problems );
        $compatible = array_map( 'strtolower', (array) expPackageRegistry::setting( 'Scan', 'CompatibleLicenses', array() ) );
        $odd = array_filter( $licenses, function ( $l ) use ( $compatible ) { return !in_array( strtolower( $l ), $compatible, true ); } );
        if ( $odd && !$package->isPrivate() )
            return array( 'status' => 'failed', 'message' => 'not GPL-compatible: ' . implode( ', ', $odd ), 'details' => array( 'license file: ' . $file ) );
        return array( 'status' => 'passed', 'message' => implode( ', ', $licenses ) . " ($file)" );
    }

    protected function checkDocs( $dir, array $files )
    {
        $readme = '';
        $changelog = '';
        foreach ( $files as $f )
        {
            if ( $readme === '' && preg_match( '{^readme(\.(md|markdown|txt|rst))?$}i', $f ) )
                $readme = $f;
            if ( $changelog === '' && preg_match( '{^((doc|docs)/)?(changelog|changes|history)[^/]*$|^doc/changelogs?/}i', $f ) )
                $changelog = $f;
        }
        $missing = array();
        if ( $readme === '' )
            $missing[] = 'no README at the top';
        if ( $changelog === '' )
            $missing[] = 'no changelog (CHANGELOG.md, or doc/changelog*)';
        return $missing ? array( 'status' => 'failed', 'message' => implode( '; ', $missing ), 'details' => $missing )
                        : array( 'status' => 'passed', 'message' => "$readme, $changelog" );
    }

    protected function checkDesignRules( $dir, array $files )
    {
        $found = array();
        $templates = 0;
        foreach ( $files as $f )
        {
            if ( !preg_match( '/\.tpl$/', $f ) )
                continue;
            $templates++;
            $source = preg_replace( '/\{\*.*?\*\}/s', '', (string) file_get_contents( $dir . '/' . $f ) );
            if ( preg_match_all( '/<style\b|\sstyle\s*=/i', $source, $m ) )
                $found[] = "$f: inline CSS (" . count( $m[0] ) . ')';
            if ( preg_match( '{(^|/)design/admin[^/]*/}', $f ) && preg_match_all( '/\son(click|change|submit|load|input|keyup|keydown|mouseover|focus|blur)\s*=/i', $source, $m ) )
                $found[] = "$f: inline event handler (" . count( $m[0] ) . ')';
        }
        if ( !$templates )
            return array( 'status' => 'passed', 'message' => 'no templates' );
        return $found ? array( 'status' => 'failed', 'message' => count( $found ) . " of $templates templates break the design rules", 'details' => $found )
                      : array( 'status' => 'passed', 'message' => "$templates templates follow the design rules" );
    }

    protected function checkApiRules( $dir, array $files )
    {
        $rules = array();
        foreach ( (array) expPackageRegistry::setting( 'StandardsRules', 'Rules', array() ) as $id => $line )
        {
            // <glob>|/<regex>/<flags>|<message>: the regex may hold | itself
            if ( preg_match( '{^([^|]+)\|(/.*/[a-zA-Z]*)\|([^|]*)$}', (string) $line, $parts ) && @preg_match( $parts[2], '' ) !== false )
                $rules[$id] = array( 'glob' => $parts[1], 'pattern' => $parts[2], 'message' => $parts[3] );
        }
        if ( !$rules )
            return array( 'status' => 'skipped', 'message' => 'no rules in [StandardsRules] Rules[]' );
        $found = array();
        foreach ( $files as $f )
            foreach ( $rules as $id => $rule )
            {
                if ( !fnmatch( $rule['glob'], $f ) )
                    continue;
                $text = (string) @file_get_contents( $dir . '/' . $f, false, null, 0, 2097152 );
                if ( preg_match( '/\.php$/i', $f ) )
                    $text = self::codeOnly( $text );
                foreach ( explode( "\n", $text ) as $n => $line )
                    if ( preg_match( $rule['pattern'], $line ) )
                    {
                        $found[] = "$f:" . ( $n + 1 ) . " [$id] " . $rule['message'];
                        break;
                    }
            }
        return $found ? array( 'status' => 'failed', 'message' => count( $found ) . ' places break the API rules (' . count( $rules ) . ' rules)', 'details' => $found )
                      : array( 'status' => 'passed', 'message' => count( $rules ) . ' rules, no finding' );
    }

    protected function checkCodestyle( $dir, array $files )
    {
        $root = expPackageRegistry::root();
        $phpcs = $root . '/.devtools/vendor/bin/phpcs';
        if ( !is_file( $phpcs ) || !is_file( $root . '/phpcs.xml.dist' ) )
            return array( 'status' => 'skipped', 'message' => 'the kernel\'s dev tools are not installed here (make devtools); the cluster runner runs it' );
        $php = self::php( $files );
        if ( !$php )
            return array( 'status' => 'passed', 'message' => 'no PHP files' );
        list( $code, $out ) = self::exec( array( PHP_BINARY, $phpcs, '--standard=' . $root . '/phpcs.xml.dist', '--report=summary', '-q', $dir ), $dir, 300 );
        $lines = array_slice( array_filter( explode( "\n", trim( $out ) ) ), -10 );
        $blocking = expPackageRegistry::enabled( 'Scan', 'CodestyleBlocking', false );
        return $code === 0 ? array( 'status' => 'passed', 'message' => 'no violations of phpcs.xml.dist' )
                           : array( 'status' => $blocking ? 'failed' : 'warning', 'message' => 'phpcs reports violations', 'details' => $lines );
    }

    protected function checkPhpstan( $dir, array $files )
    {
        if ( !expPackageRegistry::enabled( 'Scan', 'Phpstan', false ) )
            return array( 'status' => 'skipped', 'message' => 'runs on the cluster runner ([Scan] Phpstan=disabled here)' );
        $root = expPackageRegistry::root();
        $phpstan = $root . '/vendor/bin/phpstan';
        if ( !is_file( $phpstan ) )
            return array( 'status' => 'skipped', 'message' => 'phpstan is not installed here' );
        $level = (int) expPackageRegistry::setting( 'Scan', 'PhpstanLevel', 0 );
        list( $code, $out ) = self::exec( array( PHP_BINARY, $phpstan, 'analyse', '--no-progress', '--error-format=raw', '--memory-limit=1G', '-l', (string) $level,
                                                 '-a', $root . '/autoload.php', $dir ), $root, 600 );
        $lines = array_slice( array_filter( explode( "\n", trim( $out ) ) ), 0, 50 );
        return $code === 0 ? array( 'status' => 'passed', 'message' => "level $level, no errors" )
                           : array( 'status' => 'failed', 'message' => "level $level: " . count( $lines ) . ' errors', 'details' => $lines );
    }
}
