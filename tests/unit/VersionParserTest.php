<?php

use PHPUnit\Framework\TestCase;

/** The registry and Composer must agree on every version (composer/semver's VersionParser). */
class VersionParserTest extends TestCase
{
    public static function tags(): array
    {
        return array(
            array( 'v6.0.15', '6.0.15.0' ), array( '1.0', '1.0.0.0' ), array( '0.0.4.10', '0.0.4.10' ), array( 'v1.0.0-beta2', '1.0.0.0-beta2' ),
            array( '1.0.0-RC1', '1.0.0.0-RC1' ), array( '2.1.0alpha3', '2.1.0.0-alpha3' ), array( '1.0.0-p1', '1.0.0.0-patch1' ), array( '1.0.0+build.5', '1.0.0.0' ),
            array( '2026.12.01', '2026.12.01.0' ), array( 'not-a-version', null ), array( 'release-1', null ),
        );
    }

    /** @dataProvider tags */
    #[\PHPUnit\Framework\Attributes\DataProvider('tags')]
    public function testTags( string $tag, ?string $normalized ): void
    {
        $this->assertSame( $normalized, expPackageRegistryVersionParser::normalize( $tag ) );
    }

    public function testBranches(): void
    {
        $this->assertSame( array( '1.x-dev', '1.9999999.9999999.9999999-dev' ), expPackageRegistryVersionParser::branchVersion( '1.x' ) );
        $this->assertSame( array( 'dev-main', 'dev-main' ), expPackageRegistryVersionParser::branchVersion( 'main' ) );
        $this->assertSame( array( '6.0.x-dev', '6.0.9999999.9999999-dev' ), expPackageRegistryVersionParser::branchVersion( '6.0' ) );
    }

    public function testOrderAndStability(): void
    {
        $this->assertGreaterThan( 0, expPackageRegistryVersionParser::compare( '0.0.4.10', '0.0.4.9' ) );
        $this->assertLessThan( 0, expPackageRegistryVersionParser::compare( '1.0.0.0-beta2', '1.0.0.0' ) );
        $this->assertLessThan( 0, expPackageRegistryVersionParser::compare( 'dev-main', '0.0.0.1' ) );
        $this->assertSame( 'stable', expPackageRegistryVersionParser::stability( '1.0.0.0' ) );
        $this->assertSame( 'RC', expPackageRegistryVersionParser::stability( '1.0.0.0-RC1' ) );
        $this->assertSame( 'dev', expPackageRegistryVersionParser::stability( 'dev-main' ) );
    }
}
