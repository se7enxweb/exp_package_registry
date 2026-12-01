<?php

use PHPUnit\Framework\TestCase;

/** The clean URLs at the host's root map to the registry's module paths. */
class RouterTest extends TestCase
{
    public function testMap(): void
    {
        $this->assertSame( 'registry/serve/packages.json', expPackageRegistryRouter::map( '/packages.json' ) );
        $this->assertSame( 'registry/serve/p2/a/b~dev.json', expPackageRegistryRouter::map( 'p2/a/b~dev.json' ) );
        $this->assertSame( 'registry/serve/dists/a/b/1.0.0.0/abc.zip', expPackageRegistryRouter::map( 'dists/a/b/1.0.0.0/abc.zip' ) );
        $this->assertSame( 'registry/serve/rest/packages', expPackageRegistryRouter::map( 'rest/packages' ) );
        $this->assertSame( 'registry/serve/packages/a/b.json', expPackageRegistryRouter::map( 'packages/a/b.json' ) );
        $this->assertSame( 'registry/package/a/b', expPackageRegistryRouter::map( 'packages/a/b' ) );
        $this->assertNull( expPackageRegistryRouter::map( 'content/view/full/2' ) );
        $this->assertNull( expPackageRegistryRouter::map( 'api/ezp/v1/content' ) );
    }
}
