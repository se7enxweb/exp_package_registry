<?php

use PHPUnit\Framework\TestCase;

/** composer/metadata-minifier's format: minify() and expand() are inverses, "__unset" marks a removed key. */
class MetadataTest extends TestCase
{
    public function testMinifyRoundTrip(): void
    {
        $versions = array(
            array( 'name' => 'a/b', 'version' => '2.0.0', 'require' => array( 'php' => '>=8.1' ), 'license' => array( 'MIT' ), 'extra' => array( 'x' => 1 ) ),
            array( 'name' => 'a/b', 'version' => '1.1.0', 'require' => array( 'php' => '>=8.1' ), 'license' => array( 'MIT' ) ),
            array( 'name' => 'a/b', 'version' => '1.0.0', 'require' => array( 'php' => '>=7.4' ), 'license' => array( 'MIT' ) ),
        );
        $min = expPackageRegistryMetadata::minify( $versions );
        $this->assertSame( array( 'version' => '1.1.0', 'extra' => '__unset' ), $min[1] );
        $this->assertSame( array( 'version' => '1.0.0', 'require' => array( 'php' => '>=7.4' ) ), $min[2] );
        $this->assertSame( $versions, expPackageRegistryMetadata::expand( $min ) );
    }
}
