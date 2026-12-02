<?php
/**
 * File containing the expPackageRegistryCommand class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * The command line of the registry: ./console ext:exp_package_registry:<command> (bin/php/<command>.php). Every
 * command prints PASS/FAIL lines and exits 1 on a failure.
 */
class expPackageRegistryCommand
{
    const COMMANDS = array(
        'install-schema' => array( 'Creates or upgrades the tables of the registry (idempotent); --check, --print=<engine>, --write-files',
                                   '[check][print:][write-files]', array( 'check' => 'only report what is missing', 'print' => 'print the SQL of mysql, postgresql, sqlite or oracle',
                                                                          'write-files' => 'rewrite share/db_schema.dba, sql/*/schema.sql and sql/mongodb/schema.json' ) ),
        'submit' => array( 'Submits a package by the URL of its git repository: submit <url> [--private] [--credential=<name>] [--sync]',
                           '[private][credential:][sync]', array( 'private' => 'a private package (license keys only)', 'credential' => 'the credential of a private repository',
                                                                  'sync' => 'crawl, build and scan now instead of queueing' ) ),
        'crawl' => array( 'Crawls packages: crawl <vendor/name>... | --all [--sync]', '[all][sync]', array( 'all' => 'every package', 'sync' => 'build and scan now' ) ),
        'schedule' => array( 'Queues the crawls that are due (the systemd timer runs this)', '[sync]', array( 'sync' => 'run them here instead of queueing' ) ),
        'build' => array( 'Builds the dist zips of a package: build <vendor/name> [<version>]', '', array() ),
        'scan' => array( 'Runs the checks of a release: scan <vendor/name> <version> [--runner=local|cluster]', '[runner:]', array( 'runner' => 'the CI runner' ) ),
        'release' => array( 'Releases a version a check has blocked: release <vendor/name> <version> --reason=<text>', '[reason:]', array( 'reason' => 'why (recorded)' ) ),
        'dump' => array( 'Rewrites the Composer metadata of every package', '', array() ),
        'key' => array( 'License keys: key create --scope=<a,b> [--label=] [--days=], key list, key revoke <id>', '[scope:][label:][days:]',
                        array( 'scope' => 'package names or vendor/* patterns, comma-separated', 'label' => 'a label', 'days' => 'expires after this many days' ) ),
        'timer' => array( 'The systemd timer of the scheduler: timer install|status|uninstall [--dry-run] [--for-siteaccess=<name>] (root, except status and --dry-run)', '[dry-run][interval:][for-siteaccess:][ci]',
                          array( 'dry-run' => 'show the units and commands only', 'interval' => 'OnUnitActiveSec of the timer (default 15min)',
                                 'for-siteaccess' => 'the siteaccess the scheduler runs in (a leaf site whose siteaccess alone has the extension)',
                                 'ci' => 'the timer of the cluster runner (ext:exp_package_registry:ci) instead of the scheduler' ) ),
        'verify' => array( 'Verifies a dist zip against its signature: verify <zip> <signature> <vendor/name> <version> <reference> [--key=<base64 public key>]',
                           '[key:]', array( 'key' => 'the public key (default: this registry\'s)' ) ),
        'ci' => array( 'Runs the cluster runner\'s CI requests (checks and compatibility matrix in tmpfs): ci [--scan=<id>]', '[scan:]',
                     array( 'scan' => 'only this scan\'s request' ) ),
        'status' => array( 'Packages, versions, keys, scans and the data directory at a glance', '', array() ),
    );

    /** @var eZCLI */
    protected $cli;
    /** @var eZScript */
    protected $script;
    protected $options = array();
    protected $args = array();

    public static function main( $name )
    {
        $command = new self();
        exit( $command->start( $name ) );
    }

    public function start( $name )
    {
        if ( !isset( self::COMMANDS[$name] ) )
        {
            fwrite( STDERR, "FAIL unknown command $name\n" );
            return 1;
        }
        list( $description, $spec, $help ) = self::COMMANDS[$name];
        $this->cli = eZCLI::instance();
        $this->script = eZScript::instance( array( 'description' => "exp_package_registry: $description\n", 'use-session' => false,
                                                   'use-modules' => true, 'use-extensions' => true ) );
        $this->script->startup();
        $this->options = $this->script->getOptions( $spec, '', $help );
        $this->script->initialize();
        $this->args = isset( $this->options['arguments'] ) ? array_values( $this->options['arguments'] ) : array();
        if ( !in_array( $name, array( 'install-schema', 'timer' ), true ) && !expPackageRegistrySchema::installed() )
        {
            $this->cli->error( 'FAIL the tables of the registry are missing: run ./console ext:exp_package_registry:install-schema' );
            $this->script->shutdown( 1 );
            return 1;
        }
        $method = 'cmd' . str_replace( ' ', '', ucwords( str_replace( '-', ' ', $name ) ) );
        try
        {
            $code = (int) $this->$method();
        }
        catch ( expPackageRegistryException $e )
        {
            $this->cli->error( 'FAIL ' . $e->getMessage() );
            $code = 1;
        }
        $this->script->shutdown( $code );
        return $code;
    }

    protected function package( $name )
    {
        $package = expPackageRegistryPackage::fetchByName( $name );
        if ( !$package )
            throw new expPackageRegistryException( "no package $name" );
        return $package;
    }

    protected function version( expPackageRegistryPackage $package, $wanted )
    {
        foreach ( $package->versions() as $version )
            if ( $version->attribute( 'version' ) === $wanted || $version->attribute( 'version_normalized' ) === $wanted )
                return $version;
        throw new expPackageRegistryException( 'no version ' . $wanted . ' of ' . $package->attribute( 'name' ) );
    }

    protected function cmdInstallSchema()
    {
        $o = $this->options;
        if ( !empty( $o['write-files'] ) )
            return $this->writeSchemaFiles();
        if ( !empty( $o['print'] ) )
        {
            foreach ( expPackageRegistrySchema::sqlStatements( $o['print'] ) as $s )
                $this->cli->output( $s . ';' );
            return 0;
        }
        $db = eZDB::instance();
        $this->cli->output( 'database engine: ' . expPackageRegistrySchema::engineOf( $db ) );
        $missing = array_merge( expPackageRegistrySchema::missingTables( $db ), expPackageRegistrySchema::missingColumns( $db ) );
        if ( !empty( $o['check'] ) )
        {
            $this->cli->output( $missing ? 'FAIL missing: ' . implode( ', ', $missing ) : 'PASS every table, column and index is there' );
            return $missing ? 1 : 0;
        }
        list( $created, $errors ) = expPackageRegistrySchema::ensure( $db );
        foreach ( $created as $c )
            $this->cli->output( "PASS created $c" );
        foreach ( $errors as $e )
            $this->cli->error( "FAIL $e" );
        $left = expPackageRegistrySchema::missingTables( $db );
        $this->cli->output( $left ? 'FAIL still missing: ' . implode( ', ', $left ) : 'PASS the registry tables are in place' );
        return $errors || $left ? 1 : 0;
    }

    protected function writeSchemaFiles()
    {
        $base = dirname( __DIR__ );
        $failed = false;
        $write = function ( $file, $text ) use ( &$failed )
        {
            if ( !is_dir( dirname( $file ) ) )
                mkdir( dirname( $file ), 0755, true );
            if ( file_put_contents( $file, $text ) === false )
            {
                $this->cli->error( "FAIL could not write $file" );
                $failed = true;
                return false;
            }
            return true;
        };
        if ( $write( "$base/share/db_schema.dba", expPackageRegistrySchema::dbaText() ) )
            $this->cli->output( 'PASS wrote share/db_schema.dba' );
        $upgradeHead = "-- exp_package_registry upgrade statements for tables that exist already, cumulative, oldest first;\n"
                     . "-- ./console ext:exp_package_registry:install-schema runs the ones whose column or index is missing (new tables\n"
                     . "-- come from schema.sql). Never edit a released statement; add the next release's below it.\n\n"
                     . "-- 1.0.0: the first schema; nothing to upgrade.\n";
        foreach ( array( 'mysql', 'postgresql', 'sqlite', 'oracle' ) as $engine )
        {
            $statements = expPackageRegistrySchema::sqlStatements( $engine );
            if ( !$statements )
            {
                $this->cli->error( "FAIL no schema handler for $engine" );
                $failed = true;
                continue;
            }
            $text = '-- exp_package_registry: the tables ' . implode( ', ', expPackageRegistrySchema::tables() ) . " ($engine).\n"
                  . "-- Generated from expPackageRegistrySchema::definition() by bin/php/install-schema.php --write-files with the kernel's\n"
                  . "-- schema handler; ./console ext:exp_package_registry:install-schema creates the same tables in a running installation.\n\n";
            foreach ( $statements as $statement )
                $text .= $statement . ( substr( $statement, -1 ) === ';' ? "\n" : ";\n" ) . ( preg_match( '/^CREATE (TABLE|OR REPLACE TRIGGER)/i', $statement ) ? "\n" : '' );
            if ( $engine === 'oracle' )
                $text = preg_replace( '/^(END;)$/m', "$1\n/", $text );
            if ( $write( "$base/sql/$engine/schema.sql", $text ) )
                $this->cli->output( "PASS wrote sql/$engine/schema.sql (" . count( $statements ) . ' statements)' );
            if ( !is_file( "$base/sql/$engine/upgrade.sql" ) && $write( "$base/sql/$engine/upgrade.sql", $upgradeHead ) )
                $this->cli->output( "PASS wrote sql/$engine/upgrade.sql" );
        }
        if ( $write( "$base/sql/mongodb/schema.json", json_encode( expPackageRegistrySchema::mongoDescription(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" ) )
            $this->cli->output( 'PASS wrote sql/mongodb/schema.json' );
        if ( !is_file( "$base/sql/mongodb/upgrade.json" )
             && $write( "$base/sql/mongodb/upgrade.json", json_encode( array( 'comment' => 'exp_package_registry upgrades on MongoDB, cumulative: fields need no migration (documents take new fields as they are written); new indexes are listed per release and created by install-schema.',
                                                                         'releases' => array( '1.0.0' => array( 'indexes' => array() ) ) ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" ) )
            $this->cli->output( 'PASS wrote sql/mongodb/upgrade.json' );
        return $failed ? 1 : 0;
    }

    protected function cmdSubmit()
    {
        if ( !$this->args )
            throw new expPackageRegistryException( 'say the URL of the repository' );
        $admin = eZUser::fetchByName( 'admin' );
        $package = expPackageRegistry::submit( $this->args[0], $admin ? $admin->id() : 0, array(
            'visibility' => !empty( $this->options['private'] ) ? 'private' : 'public',
            'credential' => isset( $this->options['credential'] ) ? (string) $this->options['credential'] : '',
            'sync' => !empty( $this->options['sync'] ), 'admin' => true ) );
        $package = expPackageRegistryPackage::fetch( $package->attribute( 'id' ) );
        $this->cli->output( 'PASS submitted ' . $package->attribute( 'name' ) . ' (' . $package->attribute( 'visibility' ) . ', id ' . $package->attribute( 'id' ) . ', state ' . $package->attribute( 'state' ) . ')' );
        return 0;
    }

    protected function cmdCrawl()
    {
        $packages = array();
        if ( !empty( $this->options['all'] ) )
            $packages = expPackageRegistryPackage::fetchList( array(), 0, 0 );
        foreach ( $this->args as $name )
            $packages[] = $this->package( $name );
        if ( !$packages )
            throw new expPackageRegistryException( 'say a package or --all' );
        $failed = 0;
        foreach ( $packages as $package )
        {
            try
            {
                $report = expPackageRegistryCrawler::crawl( $package, array( 'sync' => !empty( $this->options['sync'] ),
                                                                             'log' => function ( $line ) { $this->cli->output( "  $line" ); } ) );
                $this->cli->output( 'PASS crawled ' . $package->attribute( 'name' ) . ': ' . count( $report['added'] ) . ' added, ' . count( $report['updated'] ) . ' updated, '
                                    . count( $report['removed'] ) . ' removed, ' . count( $report['skipped'] ) . ' skipped' );
                foreach ( $report['warnings'] as $w )
                    $this->cli->output( "  warning: $w" );
            }
            catch ( expPackageRegistryException $e )
            {
                $this->cli->error( 'FAIL ' . $package->attribute( 'name' ) . ': ' . $e->getMessage() );
                $failed++;
            }
        }
        return $failed ? 1 : 0;
    }

    protected function cmdSchedule()
    {
        $n = expPackageRegistry::schedule( !empty( $this->options['sync'] ) );
        $this->cli->output( "PASS $n crawls " . ( !empty( $this->options['sync'] ) || !expPackageRegistry::useQueue() ? 'run' : 'queued (expqueue)' ) );
        return 0;
    }

    protected function cmdBuild()
    {
        if ( !$this->args )
            throw new expPackageRegistryException( 'say a package' );
        $package = $this->package( $this->args[0] );
        $versions = isset( $this->args[1] ) ? array( $this->version( $package, $this->args[1] ) ) : $package->versions();
        foreach ( $versions as $version )
        {
            $info = expPackageRegistryDistBuilder::build( $version );
            $this->cli->output( 'PASS ' . $version->attribute( 'version' ) . ': ' . $info['file'] . ' sha256 ' . $info['sha256'] . ' ' . ( $info['signature'] !== '' ? 'signed' : 'not signed' ) );
        }
        return 0;
    }

    protected function cmdScan()
    {
        if ( count( $this->args ) < 2 )
            throw new expPackageRegistryException( 'say a package and a version' );
        $package = $this->package( $this->args[0] );
        $version = $this->version( $package, $this->args[1] );
        $scan = expPackageRegistryScanner::scan( $version, isset( $this->options['runner'] ) ? $this->options['runner'] : null );
        foreach ( $scan->checks() as $c )
            $this->cli->output( sprintf( '  %-8s %-34s %s', strtoupper( $c['status'] ), $c['label'], $c['message'] ) . ( $c['blocking'] ? '  [blocks the release]' : '' ) );
        $this->cli->output( ( $scan->attribute( 'state' ) === 'failed' ? 'FAIL ' : 'PASS ' ) . 'scan ' . $scan->attribute( 'id' ) . ' (' . $scan->attribute( 'runner' ) . '): '
                            . $scan->attribute( 'state' ) . ' - ' . $scan->attribute( 'summary' ) );
        return 0;
    }

    protected function cmdRelease()
    {
        if ( count( $this->args ) < 2 || empty( $this->options['reason'] ) )
            throw new expPackageRegistryException( 'say a package, a version and --reason' );
        $package = $this->package( $this->args[0] );
        $version = $this->version( $package, $this->args[1] );
        $admin = eZUser::fetchByName( 'admin' );
        expPackageRegistryScanner::release( $version, $admin ? $admin->id() : 0, $this->options['reason'] );
        $this->cli->output( 'PASS released ' . $package->attribute( 'name' ) . ' ' . $version->attribute( 'version' ) );
        return 0;
    }

    protected function cmdDump()
    {
        $this->cli->output( 'PASS rewrote the metadata of ' . expPackageRegistryMetadata::dumpAll() . ' packages' );
        return 0;
    }

    protected function cmdKey()
    {
        $action = $this->args ? $this->args[0] : 'list';
        if ( $action === 'create' )
        {
            $scope = isset( $this->options['scope'] ) ? explode( ',', (string) $this->options['scope'] ) : array();
            if ( !$scope )
                throw new expPackageRegistryException( 'say --scope=<package or vendor/*>' );
            $days = isset( $this->options['days'] ) ? (int) $this->options['days'] : 0;
            list( $row, $key ) = expPackageRegistryLicenseKey::create( $scope, isset( $this->options['label'] ) ? $this->options['label'] : '', 0, $days ? time() + $days * 86400 : 0 );
            $this->cli->output( 'PASS key ' . $row->attribute( 'id' ) . ' for ' . $row->attribute( 'scope' ) . ' (shown once, store it now):' );
            $this->cli->output( $key );
            return 0;
        }
        if ( $action === 'revoke' )
        {
            $row = expPackageRegistryLicenseKey::fetch( isset( $this->args[1] ) ? $this->args[1] : 0 );
            if ( !$row )
                throw new expPackageRegistryException( 'no such key' );
            $row->revoke();
            $this->cli->output( 'PASS revoked key ' . $row->attribute( 'id' ) );
            return 0;
        }
        foreach ( expPackageRegistryLicenseKey::fetchList() as $row )
            $this->cli->output( sprintf( '%5d  %-12s %-8s %-40s uses %d  %s', $row->attribute( 'id' ), $row->attribute( 'key_prefix' ) . '...', $row->status(),
                                         $row->attribute( 'scope' ), $row->attribute( 'uses' ), $row->attribute( 'label' ) ) );
        return 0;
    }

    protected function cmdTimer()
    {
        $action = $this->args ? $this->args[0] : 'status';
        $root = expPackageRegistry::root();
        $siteaccess = isset( $this->options['for-siteaccess'] ) ? preg_replace( '/[^A-Za-z0-9_.-]/', '', (string) $this->options['for-siteaccess'] ) : '';
        $unit = 'exp-package-registry-' . substr( md5( $root . '|' . $siteaccess ), 0, 8 );
        $interval = isset( $this->options['interval'] ) ? preg_replace( '/[^0-9a-z]/', '', (string) $this->options['interval'] ) : '15min';
        $user = function_exists( 'posix_getpwuid' ) ? posix_getpwuid( fileowner( $root ) ) : array( 'name' => 'root' );
        $php = PHP_BINARY;
        $service = "[Unit]\nDescription=Exponential package registry: the crawls that are due ($root" . ( $siteaccess !== '' ? ", siteaccess $siteaccess" : '' ) . ")\nAfter=network-online.target\n\n"
                 . "[Service]\nType=oneshot\nUser={$user['name']}\nWorkingDirectory=$root\nNice=15\nIOSchedulingClass=idle\n"
                 . "ExecStart=$php $root/bin/php/console ext:exp_package_registry:schedule" . ( $siteaccess !== '' ? " -s $siteaccess" : '' ) . "\n";
        $timer = "[Unit]\nDescription=Exponential package registry scheduler ($root)\n\n[Timer]\nOnBootSec=5min\nOnUnitActiveSec=$interval\nRandomizedDelaySec=60\nPersistent=true\n\n"
               . "[Install]\nWantedBy=timers.target\n";
        if ( !empty( $this->options['ci'] ) )
        {
            // the cluster runner (ci): lowest CPU and I/O priority, never two at once (oneshot), tmpfs work directory
            $unit = 'exp-package-registry-ci-' . substr( md5( $root . '|' . $siteaccess ), 0, 8 );
            $service = "[Unit]\nDescription=Exponential package registry: the cluster runner's CI requests ($root" . ( $siteaccess !== '' ? ", siteaccess $siteaccess" : '' ) . ")\nAfter=network-online.target\n\n"
                     . "[Service]\nType=oneshot\nUser={$user['name']}\nWorkingDirectory=$root\nNice=19\nIOSchedulingClass=idle\nCPUWeight=10\nTimeoutStartSec=3600\n"
                     . "ExecStart=$php $root/bin/php/console ext:exp_package_registry:ci" . ( $siteaccess !== '' ? " -s $siteaccess" : '' ) . "\n";
            $timer = str_replace( 'scheduler', 'cluster runner', $timer );
        }
        $dir = '/etc/systemd/system';
        if ( $action === 'status' )
        {
            $this->cli->output( "unit $unit.timer: " . ( is_file( "$dir/$unit.timer" ) ? 'installed' : 'not installed' ) );
            return 0;
        }
        if ( !empty( $this->options['dry-run'] ) || $action === 'show' )
        {
            $this->cli->output( "# $dir/$unit.service\n$service\n# $dir/$unit.timer\n$timer" );
            $this->cli->output( $action === 'install' ? "would run: systemctl daemon-reload; systemctl enable --now $unit.timer" : "would run: systemctl disable --now $unit.timer" );
            return 0;
        }
        if ( !function_exists( 'posix_geteuid' ) || posix_geteuid() !== 0 )
            throw new expPackageRegistryException( 'installing a systemd timer needs root (or use --dry-run)' );
        if ( $action === 'install' )
        {
            file_put_contents( "$dir/$unit.service", $service );
            file_put_contents( "$dir/$unit.timer", $timer );
            exec( 'systemctl daemon-reload && systemctl enable --now ' . escapeshellarg( "$unit.timer" ) . ' 2>&1', $out, $code );
            exec( 'logger -t 7x-change ' . escapeshellarg( "exp_package_registry: installed $unit.timer for $root" ) );
            $this->cli->output( ( $code === 0 ? 'PASS' : 'FAIL' ) . " $unit.timer " . implode( ' ', $out ) );
            return $code === 0 ? 0 : 1;
        }
        if ( $action === 'uninstall' )
        {
            exec( 'systemctl disable --now ' . escapeshellarg( "$unit.timer" ) . ' 2>&1', $out, $code );
            $this->cli->output( "PASS disabled $unit.timer; the unit files stay in $dir (remove them with 7x-rm)" );
            return 0;
        }
        throw new expPackageRegistryException( 'say install, status or uninstall' );
    }

    protected function cmdVerify()
    {
        if ( count( $this->args ) < 5 || !is_file( $this->args[0] ) )
            throw new expPackageRegistryException( 'say <zip> <signature> <vendor/name> <version> <reference>' );
        list( $file, $signature, $name, $version, $reference ) = $this->args;
        $sha256 = hash_file( 'sha256', $file );
        $key = isset( $this->options['key'] ) && $this->options['key'] ? (string) $this->options['key'] : null;
        $ok = expPackageRegistrySigner::verify( $signature, $sha256, $name, $version, $reference, $key );
        $this->cli->output( ( $ok ? 'PASS' : 'FAIL' ) . " signature of $name $version (sha256 $sha256)" );
        return $ok ? 0 : 1;
    }

    protected function cmdCi()
    {
        $ci = new expPackageRegistryClusterCi();
        $ci->say = function ( $text ) { $this->cli->output( $text ); };
        return $ci->run( isset( $this->options['scan'] ) ? (int) $this->options['scan'] : 0 ) ? 1 : 0;
    }

    protected function cmdStatus()
    {
        $db = eZDB::instance();
        $count = function ( $sql ) use ( $db )
        {
            $rows = $db->arrayQuery( $sql );
            $row = $rows ? array_change_key_case( $rows[0], CASE_LOWER ) : array( 'n' => 0 );
            return (int) $row['n'];
        };
        $this->cli->output( 'registry: ' . expPackageRegistry::name() . ', mode ' . expPackageRegistry::mode() . ', queue ' . ( expPackageRegistry::useQueue() ? 'expqueue' : 'inline' ) );
        $this->cli->output( 'data directory: ' . expPackageRegistry::dataDir() );
        $this->cli->output( 'packages: ' . $count( 'SELECT COUNT(*) AS n FROM exppkg_package' ) . ' (private ' . $count( "SELECT COUNT(*) AS n FROM exppkg_package WHERE visibility = 'private'" )
                            . ', failed ' . $count( "SELECT COUNT(*) AS n FROM exppkg_package WHERE state = 'failed'" ) . ')' );
        $this->cli->output( 'versions: ' . $count( 'SELECT COUNT(*) AS n FROM exppkg_version' ) . ' (dists built ' . $count( "SELECT COUNT(*) AS n FROM exppkg_version WHERE built > 0" )
                            . ', blocked ' . $count( 'SELECT COUNT(*) AS n FROM exppkg_version WHERE blocked = 1' ) . ')' );
        $this->cli->output( 'scans: ' . $count( 'SELECT COUNT(*) AS n FROM exppkg_scan' ) . ', license keys: ' . $count( 'SELECT COUNT(*) AS n FROM exppkg_license_key' ) );
        $this->cli->output( 'signing key: ' . ( expPackageRegistrySigner::publicKey() !== '' ? expPackageRegistrySigner::keyId() : 'none yet (made with the first dist)' ) );
        return 0;
    }
}
