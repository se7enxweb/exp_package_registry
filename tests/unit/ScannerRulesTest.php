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
}
