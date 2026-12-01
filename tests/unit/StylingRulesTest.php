<?php

use PHPUnit\Framework\TestCase;

/**
 * The pages follow the administration's styling rules (Exponential's doc/bc/6.0/admin4-styling.md): no style=""
 * and no <style> in a template, no inline script or event handler; the admin stylesheet takes every colour from the
 * --a4-* tokens; the public stylesheet defines every colour as a token with a dark value.
 */
class StylingRulesTest extends TestCase
{
    private static function files( string $dir, string $suffix ): array
    {
        $out = array();
        $it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__, 2 ) . '/' . $dir, FilesystemIterator::SKIP_DOTS ) );
        foreach ( $it as $file )
            if ( substr( $file->getFilename(), -strlen( $suffix ) ) === $suffix )
                $out[] = $file->getPathname();
        sort( $out );
        return $out;
    }

    public function testTemplatesHaveNoInlineCssOrScript(): void
    {
        $found = array();
        foreach ( self::files( 'design', '.tpl' ) as $path )
        {
            $source = preg_replace( '/\{\*.*?\*\}/s', '', (string) file_get_contents( $path ) );
            if ( preg_match( '/<style\b|\sstyle\s*=|<script\b|\son[a-z]+\s*=/i', $source ) )
                $found[] = basename( $path );
        }
        $this->assertSame( array(), $found );
    }

    public function testAdminStylesheetUsesTokensOnly(): void
    {
        foreach ( self::files( 'design/admin/stylesheets', '.css' ) as $path )
        {
            $css = preg_replace( '{/\*.*?\*/}s', '', (string) file_get_contents( $path ) );
            $this->assertSame( 0, preg_match( '/#[0-9a-f]{3,8}\b|rgba?\(|hsla?\(/i', $css ), basename( $path ) . ' has a colour literal' );
            $this->assertSame( 0, preg_match( '/--(?!a4-)[a-z0-9-]+\s*:/i', $css ), basename( $path ) . ' defines its own custom property' );
        }
    }

    public function testPublicTokensHaveDarkValues(): void
    {
        $css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/design/standard/stylesheets/exp-package-registry.css' );
        preg_match_all( '/(--epr-[a-z0-9-]+)\s*:\s*#/', $css, $m );
        foreach ( array_unique( $m[1] ) as $token )
            $this->assertGreaterThanOrEqual( 3, substr_count( $css, $token . ':' ), "$token needs a dark value (prefers-color-scheme and data-theme)" );
        // colour literals only in token definitions
        foreach ( explode( "\n", $css ) as $line )
            if ( preg_match( '/#[0-9a-f]{3,6}\b/i', $line ) )
                $this->assertMatchesRegularExpression( '/^\s*--epr-[a-z0-9-]+\s*:/', $line );
    }
}
