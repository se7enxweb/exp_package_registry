<?php

use PHPUnit\Framework\TestCase;

/** The encoded-code and API checks look at code, not at comments or strings that name a pattern. */
class ScannerRulesTest extends TestCase
{
    public function testCodeOnlyBlanksCommentsAndStrings(): void
    {
        $src = "<?php\n// eval(base64_decode(x))\n\$rule = 'eval(base64_decode(';\neval(base64_decode(\$x));\n";
        $code = expPackageRegistryLocalCiRunner::codeOnly( $src );
        $this->assertSame( 1, preg_match_all( '/eval\s*\(\s*base64_decode/', $code ) );
        $this->assertSame( substr_count( $src, "\n" ), substr_count( $code, "\n" ) );
    }

    private function encoded( array $files ): array
    {
        $dir = sys_get_temp_dir() . '/exp-registry-encoded-' . bin2hex( random_bytes( 4 ) );
        mkdir( $dir );
        foreach ( $files as $name => $text )
            file_put_contents( "$dir/$name", $text );
        $method = new ReflectionMethod( 'expPackageRegistryLocalCiRunner', 'checkEncoded' );
        $result = $method->invoke( new expPackageRegistryLocalCiRunner(), $dir, array_keys( $files ) );
        foreach ( array_keys( $files ) as $name )
            unlink( "$dir/$name" );
        rmdir( $dir );
        return $result;
    }

    public function testAFileThatNamesTheEncodersIsNotEncoded(): void
    {
        // the registry's own runner: it names ionCube and SourceGuardian in its rules (scan of dev-main, 2026-12-03)
        $own = file_get_contents( dirname( __DIR__, 2 ) . '/classes/exppackageregistrylocalcirunner.php' );
        $r = $this->encoded( array( 'runner.php' => $own, 'doc.php' => "<?php\n// needs the ionCube Loader? No.\n\$a = 'ionCube Loader';\n" ) );
        $this->assertSame( 'passed', $r['status'], implode( '; ', $r['details'] ?? array() ) );
    }

    public function testEncodedFilesAreFound(): void
    {
        $r = $this->encoded( array(
            'ic.php' => "<?php //0046a\nif(!extension_loaded('ionCube Loader')){die('x');}\n",
            'sg.php' => "<?php\n\$x = sg_load('ABCD');\n",
            'plain.php' => "<?php\necho 1;\n",
        ) );
        $this->assertSame( 'failed', $r['status'] );
        $this->assertCount( 2, $r['details'] );
    }
}
