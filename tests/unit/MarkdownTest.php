<?php

use PHPUnit\Framework\TestCase;

/** Readmes are rendered safely: no raw HTML, no script, only http(s) and relative links. */
class MarkdownTest extends TestCase
{
    public function testEscapesHtmlAndScripts(): void
    {
        $html = expPackageRegistryMarkdown::toHtml( "# Title\n\n<script>alert(1)</script> and <b onclick=\"x\">bold</b>\n\n[x](javascript:alert(1))" );
        $this->assertStringNotContainsString( '<script', $html );
        $this->assertStringNotContainsString( '<b ', $html );
        $this->assertStringNotContainsString( 'javascript:', strip_tags( $html ) === $html ? '' : preg_replace( '/>[^<]*</', '><', $html ) );
        $this->assertStringContainsString( '<h2>Title</h2>', $html );
    }

    public function testBlocks(): void
    {
        $html = expPackageRegistryMarkdown::toHtml( "Text with `code` and **bold**.\n\n- one\n- two\n\n```\n<?php echo 1;\n```\n\n[Docs](doc/install.md)", 'https://github.com/a/b/blob/HEAD' );
        $this->assertStringContainsString( '<code>code</code>', $html );
        $this->assertStringContainsString( '<strong>bold</strong>', $html );
        $this->assertStringContainsString( '<ul><li>one</li><li>two</li></ul>', $html );
        $this->assertStringContainsString( '&lt;?php echo 1;', $html );
        $this->assertStringContainsString( 'href="https://github.com/a/b/blob/HEAD/doc/install.md"', $html );
    }
}
