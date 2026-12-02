<?php

use PHPUnit\Framework\TestCase;

/** License key scopes and dist signatures. */
class LicenseKeyAndSignerTest extends TestCase
{
    public function testScope(): void
    {
        $key = new expPackageRegistryLicenseKey( array( 'scope' => 'se7enx-private/exp_mcp,acme/*', 'revoked' => 0, 'expires' => 0 ) );
        $this->assertTrue( $key->covers( 'se7enx-private/exp_mcp' ) );
        $this->assertTrue( $key->covers( 'acme/anything' ) );
        $this->assertFalse( $key->covers( 'se7enx-private/other' ) );
        $this->assertFalse( $key->covers( 'acmeco/x' ) );
        $this->assertSame( 'active', $key->status() );
        $expired = new expPackageRegistryLicenseKey( array( 'scope' => '*', 'revoked' => 0, 'expires' => time() - 10 ) );
        $this->assertSame( 'expired', $expired->status() );
        $this->assertSame( 'revoked', ( new expPackageRegistryLicenseKey( array( 'scope' => '*', 'revoked' => 1, 'expires' => 0 ) ) )->status() );
    }

    public function testCountsOfTheSellerSide(): void
    {
        $keys = array(
            new expPackageRegistryLicenseKey( array( 'scope' => 'a/b', 'revoked' => 0, 'expires' => 0, 'uses' => 3 ) ),
            new expPackageRegistryLicenseKey( array( 'scope' => 'a/*', 'revoked' => 0, 'expires' => time() - 5, 'uses' => 2 ) ),
            new expPackageRegistryLicenseKey( array( 'scope' => '*', 'revoked' => 1, 'expires' => 0, 'uses' => 0 ) ),
        );
        $this->assertSame( array( 'active' => 1, 'expired' => 1, 'revoked' => 1, 'uses' => 5 ), expPackageRegistryLicenseKey::counts( $keys ) );
    }

    public function testSignatureVerifies(): void
    {
        if ( !function_exists( 'sodium_crypto_sign_keypair' ) )
            $this->markTestSkipped( 'no sodium' );
        $pair = sodium_crypto_sign_keypair();
        $public = base64_encode( sodium_crypto_sign_publickey( $pair ) );
        $sha = hash( 'sha256', 'zip' );
        $sig = 'ed25519:x:' . base64_encode( sodium_crypto_sign_detached( expPackageRegistrySigner::message( $sha, 'a/b', '1.0.0', 'abc' ), sodium_crypto_sign_secretkey( $pair ) ) );
        $this->assertTrue( expPackageRegistrySigner::verify( $sig, $sha, 'a/b', '1.0.0', 'abc', $public ) );
        $this->assertFalse( expPackageRegistrySigner::verify( $sig, $sha, 'a/b', '1.0.1', 'abc', $public ) );
    }
}
