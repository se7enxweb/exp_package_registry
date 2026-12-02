<?php
/**
 * File containing the expPackageRegistryGit class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * The registry's access to VCS repositories, through the git command (any git host: GitHub, GitLab, Gitea,
 * self-hosted, a private repository over SSH or HTTPS with a token). Packagist reads repositories through Composer's
 * VCS drivers; here every repository is mirrored as a bare clone in <data>/git/<package id>.git (heads and tags only)
 * and read locally, so a crawl costs one fetch and dist zips are built with git archive.
 *
 * Safety: commands run without a shell (proc_open with an argument list) under a timeout, never prompt, never run
 * hooks, and refuse the ext:: transport; file:// and local paths are allowed only for administrators when
 * [Git] AllowLocalRepositories=enabled. Credentials ([Credential_<name>], or a secret of the kernel's secret store)
 * are passed per command (an HTTP header, GIT_SSH_COMMAND) and never written into the mirror's configuration. A
 * credential with no [Credential_<name>] block is the secret of that name: a token, or an SSH private key (a
 * read-only deploy key), which is used from a 0600 file under <data>/home/keys.
 */
class expPackageRegistryGit
{
    /** @var string the stderr of the last failed command, already cleaned of credentials */
    public static $lastError = '';

    /** @throws expPackageRegistryException when the URL is not a repository the registry may read */
    public static function assertAllowedUrl( $url, $admin = false )
    {
        $url = (string) $url;
        if ( $url === '' || strlen( $url ) > 500 || preg_match( '/[\s\x00-\x1f]/', $url ) )
            throw new expPackageRegistryException( 'Enter the URL of a git repository.' );
        if ( $url[0] === '-' || stripos( $url, 'ext::' ) === 0 || preg_match( '/^[a-z]+::/i', $url ) )
            throw new expPackageRegistryException( 'This kind of repository URL is not allowed.' );
        $local = $url[0] === '/' || stripos( $url, 'file://' ) === 0;
        if ( $local )
        {
            if ( !$admin || !expPackageRegistry::enabled( 'Git', 'AllowLocalRepositories', false ) )
                throw new expPackageRegistryException( 'Local repositories are not allowed.' );
            return;
        }
        if ( preg_match( '{^(https?|ssh|git)://([^/@]+@)?([^/:]+)}i', $url, $m ) )
            $host = strtolower( $m[3] );
        elseif ( preg_match( '{^[A-Za-z0-9._-]+@([A-Za-z0-9.-]+):[^/]}', $url, $m ) )
            $host = strtolower( $m[1] );
        else
            throw new expPackageRegistryException( 'Enter the URL of a git repository (https://, ssh:// or git@host:path).' );
        if ( stripos( $url, 'http://' ) === 0 && !expPackageRegistry::enabled( 'Git', 'AllowPlainHttp', false ) )
            throw new expPackageRegistryException( 'Use https:// for the repository.' );
        $denied = array_map( 'strtolower', (array) expPackageRegistry::setting( 'Git', 'DeniedHosts', array( 'localhost', '127.0.0.1', '::1' ) ) );
        if ( in_array( $host, $denied, true ) || preg_match( '/^(10|127|169\.254|192\.168)\.|^172\.(1[6-9]|2\d|3[01])\./', $host ) )
        {
            if ( !$admin )
                throw new expPackageRegistryException( 'This repository host is not allowed.' );
        }
    }

    /** @return string the git binary */
    protected static function binary()
    {
        return (string) expPackageRegistry::setting( 'Git', 'Binary', 'git' );
    }

    /**
     * The environment and the extra -c options of a command for a repository's credential.
     * @return array( env, string[] config options, string[] secrets to mask in messages )
     */
    protected static function credentialSetup( $url, $credential )
    {
        $env = array(
            'GIT_TERMINAL_PROMPT' => '0',
            'GIT_ASKPASS' => '/bin/true',
            'SSH_ASKPASS' => '/bin/true',
            'GIT_CONFIG_NOSYSTEM' => '1',
            'HOME' => expPackageRegistry::dir( 'home' ),
            'PATH' => getenv( 'PATH' ) ?: '/usr/local/bin:/usr/bin:/bin',
            'LANG' => 'C',
        );
        $config = array( '-c', 'protocol.ext.allow=never', '-c', 'core.hooksPath=/dev/null', '-c', 'credential.helper=',
                         '-c', 'protocol.file.allow=' . ( expPackageRegistry::enabled( 'Git', 'AllowLocalRepositories', false ) ? 'always' : 'never' ) );
        $secrets = array();
        $knownHosts = expPackageRegistry::dir( 'home' ) . '/known_hosts';
        $ssh = 'ssh -o BatchMode=yes -o StrictHostKeyChecking=accept-new -o UserKnownHostsFile=' . $knownHosts;
        $credential = (string) $credential;
        if ( $credential !== '' )
        {
            $block = 'Credential_' . $credential;
            $ini = expPackageRegistry::ini();
            $type = $ini->hasVariable( $block, 'Type' ) ? $ini->variable( $block, 'Type' ) : 'token';
            $secretName = $ini->hasVariable( $block, 'Secret' ) ? $ini->variable( $block, 'Secret' ) : $credential;
            if ( $type === 'ssh' )
            {
                $keyFile = $ini->hasVariable( $block, 'KeyFile' ) ? $ini->variable( $block, 'KeyFile' ) : '';
                if ( $keyFile !== '' && is_readable( $keyFile ) )
                    $ssh .= ' -o IdentitiesOnly=yes -i ' . escapeshellarg( $keyFile );
            }
            else
            {
                $token = class_exists( 'expSecrets' ) ? expSecrets::get( $secretName ) : null;
                // a secret that holds an SSH private key (a read-only deploy key): written to a 0600 file under the
                // data directory for ssh -i, never into the mirror's configuration
                if ( is_string( $token ) && strpos( $token, '-----BEGIN OPENSSH PRIVATE KEY-----' ) !== false )
                {
                    $keyFile = expPackageRegistry::dir( 'home/keys' ) . '/' . preg_replace( '/[^A-Za-z0-9_.-]/', '', $credential ) . '.key';
                    $old = umask( 0077 );
                    if ( !is_file( $keyFile ) || hash_file( 'sha256', $keyFile ) !== hash( 'sha256', rtrim( $token ) . "\n" ) )
                        file_put_contents( $keyFile, rtrim( $token ) . "\n", LOCK_EX );
                    umask( $old );
                    chmod( $keyFile, 0600 );
                    $ssh .= ' -o IdentitiesOnly=yes -i ' . escapeshellarg( $keyFile );
                    $token = null;
                }
                if ( ( $token === null || $token === '' ) && $ini->hasVariable( $block, 'TokenFile' ) && is_readable( $ini->variable( $block, 'TokenFile' ) ) )
                    $token = trim( (string) file_get_contents( $ini->variable( $block, 'TokenFile' ) ) );
                if ( $token !== null && $token !== '' )
                {
                    $user = $ini->hasVariable( $block, 'User' ) ? $ini->variable( $block, 'User' ) : 'x-access-token';
                    $basic = base64_encode( $user . ':' . $token );
                    $config[] = '-c';
                    $config[] = 'http.extraHeader=Authorization: Basic ' . $basic;
                    $secrets[] = $token;
                    $secrets[] = $basic;
                }
            }
        }
        $env['GIT_SSH_COMMAND'] = $ssh;
        return array( $env, $config, $secrets );
    }

    /**
     * Runs git with arguments (no shell) under a timeout.
     * @return array( int exit code, string stdout, string stderr )
     */
    public static function run( array $args, $cwd = null, $url = '', $credential = '', $timeout = null )
    {
        list( $env, $config, $secrets ) = self::credentialSetup( $url, $credential );
        $timeout = $timeout ?: (int) expPackageRegistry::setting( 'Git', 'Timeout', 300 );
        $command = array_merge( array( 'timeout', (string) (int) $timeout, self::binary() ), $config, $args );
        $pipes = array();
        $errFile = tempnam( expPackageRegistry::dir( 'tmp' ), 'git-err-' );
        $proc = proc_open( $command, array( 0 => array( 'file', '/dev/null', 'r' ), 1 => array( 'pipe', 'w' ), 2 => array( 'file', $errFile, 'w' ) ), $pipes, $cwd ?: null, $env );
        if ( !is_resource( $proc ) )
            return array( 127, '', 'git could not be started' );
        $out = stream_get_contents( $pipes[1] );
        fclose( $pipes[1] );
        $code = proc_close( $proc );
        $err = (string) file_get_contents( $errFile );
        @unlink( $errFile );
        foreach ( $secrets as $secret )
            $err = str_replace( $secret, '***', $err );
        return array( $code, (string) $out, (string) $err );
    }

    /** @return string the mirror directory of a package */
    public static function mirrorDir( expPackageRegistryPackage $package )
    {
        return expPackageRegistry::dir( 'git' ) . '/' . (int) $package->attribute( 'id' ) . '.git';
    }

    /**
     * Fetches the package's repository into its mirror (heads and tags, pruned).
     * @return string the default branch name
     * @throws expPackageRegistryException
     */
    public static function fetch( expPackageRegistryPackage $package )
    {
        $url = (string) $package->attribute( 'repository' );
        $credential = (string) $package->attribute( 'credential' );
        $dir = self::mirrorDir( $package );
        if ( !is_dir( $dir . '/objects' ) )
        {
            list( $code, , $err ) = self::run( array( 'init', '--bare', '--quiet', $dir ) );
            if ( $code !== 0 )
                throw new expPackageRegistryException( 'The mirror could not be created.' );
        }
        list( $code, , $err ) = self::run( array( '--git-dir=' . $dir, 'fetch', '--quiet', '--prune', '--force', '--no-recurse-submodules', '--', $url,
                                                  '+refs/heads/*:refs/heads/*', '+refs/tags/*:refs/tags/*' ), null, $url, $credential );
        if ( $code !== 0 )
        {
            self::$lastError = self::cleanError( $err, $url );
            throw new expPackageRegistryException( 'The repository could not be read: ' . self::$lastError );
        }
        $default = self::remoteDefaultBranch( $url, $credential );
        if ( $default === '' || !self::refExists( $dir, 'refs/heads/' . $default ) )
        {
            foreach ( array( 'main', 'master', 'trunk' ) as $guess )
                if ( self::refExists( $dir, 'refs/heads/' . $guess ) )
                {
                    $default = $guess;
                    break;
                }
        }
        if ( $default === '' )
        {
            $branches = array_keys( self::refs( $dir, 'heads' ) );
            $default = $branches ? $branches[0] : '';
        }
        if ( $default !== '' )
            self::run( array( '--git-dir=' . $dir, 'symbolic-ref', 'HEAD', 'refs/heads/' . $default ) );
        return $default;
    }

    /** @return string the branch the remote's HEAD points at ('' when the remote does not say) */
    public static function remoteDefaultBranch( $url, $credential = '' )
    {
        list( $code, $out ) = self::run( array( 'ls-remote', '--symref', '--', $url, 'HEAD' ), null, $url, $credential, 60 );
        if ( $code === 0 && preg_match( '{^ref: refs/heads/(\S+)\s+HEAD}m', $out, $m ) )
            return $m[1];
        return '';
    }

    public static function refExists( $dir, $ref )
    {
        list( $code ) = self::run( array( '--git-dir=' . $dir, 'show-ref', '--verify', '--quiet', $ref ) );
        return $code === 0;
    }

    /**
     * The heads or tags of a mirror with the commit each points at (annotated tags peeled) and its commit time.
     * @return array name => hash(sha, time)
     */
    public static function refs( $dir, $kind )
    {
        list( $code, $out ) = self::run( array( '--git-dir=' . $dir, 'for-each-ref', '--format=%(refname:strip=2)%09%(objectname)%09%(*objectname)%09%(committerdate:unix)%09%(*committerdate:unix)',
                                                'refs/' . ( $kind === 'tags' ? 'tags' : 'heads' ) ) );
        $refs = array();
        if ( $code !== 0 )
            return $refs;
        // only the newlines are trimmed: an empty last field ends the line in a tab
        foreach ( explode( "\n", trim( $out, "\n" ) ) as $line )
        {
            $f = explode( "\t", $line );
            if ( count( $f ) < 5 || $f[0] === '' )
                continue;
            $sha = $f[2] !== '' ? $f[2] : $f[1];
            $time = $f[4] !== '' ? (int) $f[4] : (int) $f[3];
            $refs[$f[0]] = array( 'sha' => $sha, 'time' => $time );
        }
        return $refs;
    }

    /** @return string|null a file's content at a commit, null when it is not there */
    public static function show( $dir, $sha, $path )
    {
        if ( !preg_match( '/^[0-9a-f]{40,64}$/', $sha ) )
            return null;
        list( $code, $out ) = self::run( array( '--git-dir=' . $dir, 'show', $sha . ':' . $path ) );
        return $code === 0 ? $out : null;
    }

    /** @return string[] the names at the top of the tree of a commit */
    public static function topLevel( $dir, $sha )
    {
        list( $code, $out ) = self::run( array( '--git-dir=' . $dir, 'ls-tree', '--name-only', $sha ) );
        return $code === 0 ? array_values( array_filter( explode( "\n", $out ), 'strlen' ) ) : array();
    }

    /** Writes a zip of the commit (export-ignore of .gitattributes honoured, as in GitHub's zipballs). */
    public static function archive( $dir, $sha, $file )
    {
        list( $code, , $err ) = self::run( array( '--git-dir=' . $dir, 'archive', '--format=zip', '-o', $file, $sha ) );
        if ( $code !== 0 )
            throw new expPackageRegistryException( 'git archive failed: ' . self::cleanError( $err, '' ) );
    }

    /**
     * Reads the composer.json of a repository's default branch without keeping anything (for a submission, before
     * the package exists): a shallow clone into a temporary directory under the data directory.
     * @return array
     */
    public static function peekComposerJson( $url, $credential = '' )
    {
        $tmp = expPackageRegistry::dir( 'tmp' ) . '/peek-' . bin2hex( random_bytes( 6 ) );
        list( $code, , $err ) = self::run( array( 'clone', '--quiet', '--bare', '--depth=1', '--no-tags', '--', $url, $tmp ), null, $url, $credential, 120 );
        if ( $code !== 0 )
        {
            self::removeTree( $tmp );
            throw new expPackageRegistryException( 'The repository could not be read: ' . self::cleanError( $err, $url ) );
        }
        list( , $out ) = self::run( array( '--git-dir=' . $tmp, 'show', 'HEAD:composer.json' ) );
        self::removeTree( $tmp );
        $data = json_decode( (string) $out, true );
        if ( !is_array( $data ) )
            throw new expPackageRegistryException( 'The default branch has no readable composer.json.' );
        return $data;
    }

    /** A git error for a message: the first line, without the data directory or credentials. */
    public static function cleanError( $err, $url )
    {
        $line = trim( (string) strtok( trim( (string) $err ), "\n" ) );
        $line = str_replace( expPackageRegistry::dataDir(), '<data>', $line );
        $line = preg_replace( '{://[^/@\s]+@}', '://***@', $line );
        return mb_substr( $line, 0, 300 );
    }

    /** Removes a directory tree the registry created below its data directory (temporary clones, CI work dirs). */
    public static function removeTree( $dir )
    {
        $data = expPackageRegistry::dataDir();
        $real = realpath( $dir );
        if ( $real === false || strpos( $real, $data . '/' ) !== 0 || !is_dir( $real ) )
            return;
        $it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $real, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
        foreach ( $it as $file )
        {
            if ( $file->isDir() && !$file->isLink() )
                @rmdir( $file->getPathname() );
            else
                @unlink( $file->getPathname() );
        }
        @rmdir( $real );
    }
}
