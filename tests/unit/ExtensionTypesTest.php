<?php

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/classes/exppackageregistrypackage.php';

/** The two names of the extension type are one type for every filter: exponential-extension and ezpublish-legacy-extension. */
class ExtensionTypesTest extends TestCase
{
    public function testEitherExtensionTypeMatchesBoth(): void
    {
        $both = array( 'exponential-extension', 'ezpublish-legacy-extension' );
        $this->assertSame( $both, expPackageRegistryPackage::typeAliases( 'exponential-extension' ) );
        $this->assertSame( $both, expPackageRegistryPackage::typeAliases( 'ezpublish-legacy-extension' ) );
    }

    public function testOtherTypesMatchOnlyThemselves(): void
    {
        $this->assertSame( array( 'library' ), expPackageRegistryPackage::typeAliases( 'library' ) );
        $this->assertSame( array( 'ezpublish-legacy' ), expPackageRegistryPackage::typeAliases( 'ezpublish-legacy' ) );
    }
}
