<?php
/**
 * File containing the expPackageRegistryMarkdown class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x. All rights reserved.
 * @license GNU General Public License v2.0 (or any later version)
 * @package exp_package_registry
 */

/**
 * A small, safe Markdown renderer for the readmes on the package pages: every character is escaped first, then
 * headings, fenced and indented code, lists, block quotes, rules, paragraphs, links (http, https and relative to
 * the repository only), emphasis and inline code are turned into HTML. Raw HTML in a readme is shown as text, never
 * passed through, so a readme cannot carry a script or a style.
 */
class expPackageRegistryMarkdown
{
    public static function toHtml( $text, $linkBase = '' )
    {
        $lines = preg_split( '/\r\n|\r|\n/', (string) $text );
        $html = array();
        $paragraph = array();
        $list = null;
        $quote = array();
        $code = null;
        $flushParagraph = function () use ( &$paragraph, &$html, $linkBase )
        {
            if ( $paragraph )
                $html[] = '<p>' . self::inline( implode( ' ', $paragraph ), $linkBase ) . '</p>';
            $paragraph = array();
        };
        $flushList = function () use ( &$list, &$html )
        {
            if ( $list )
                $html[] = '<' . $list['tag'] . '>' . implode( '', $list['items'] ) . '</' . $list['tag'] . '>';
            $list = null;
        };
        $flushQuote = function () use ( &$quote, &$html, $linkBase )
        {
            if ( $quote )
                $html[] = '<blockquote><p>' . self::inline( implode( ' ', $quote ), $linkBase ) . '</p></blockquote>';
            $quote = array();
        };
        foreach ( $lines as $line )
        {
            if ( $code !== null )
            {
                if ( preg_match( '/^\s*(```|~~~)\s*$/', $line ) )
                {
                    $html[] = '<pre><code>' . htmlspecialchars( implode( "\n", $code ), ENT_QUOTES, 'UTF-8' ) . '</code></pre>';
                    $code = null;
                }
                else
                    $code[] = $line;
                continue;
            }
            if ( preg_match( '/^\s*(```|~~~)/', $line ) )
            {
                $flushParagraph();
                $flushList();
                $flushQuote();
                $code = array();
                continue;
            }
            if ( trim( $line ) === '' )
            {
                $flushParagraph();
                $flushList();
                $flushQuote();
                continue;
            }
            if ( preg_match( '/^(#{1,6})\s+(.*?)\s*#*\s*$/', $line, $m ) )
            {
                $flushParagraph();
                $flushList();
                $flushQuote();
                $level = min( 6, strlen( $m[1] ) + 1 );
                $html[] = "<h$level>" . self::inline( $m[2], $linkBase ) . "</h$level>";
                continue;
            }
            if ( preg_match( '/^\s{0,3}([-*_])(\s*\1){2,}\s*$/', $line ) )
            {
                $flushParagraph();
                $flushList();
                $html[] = '<hr>';
                continue;
            }
            if ( preg_match( '/^\s*>\s?(.*)$/', $line, $m ) )
            {
                $flushParagraph();
                $flushList();
                $quote[] = $m[1];
                continue;
            }
            if ( preg_match( '/^\s{0,3}([-*+]|\d+[.)])\s+(.*)$/', $line, $m ) )
            {
                $flushParagraph();
                $tag = ctype_digit( $m[1][0] ) ? 'ol' : 'ul';
                if ( $list && $list['tag'] !== $tag )
                    $flushList();
                if ( !$list )
                    $list = array( 'tag' => $tag, 'items' => array() );
                $list['items'][] = '<li>' . self::inline( $m[2], $linkBase ) . '</li>';
                continue;
            }
            if ( preg_match( '/^( {4}|\t)(.*)$/', $line, $m ) && !$paragraph && !$list )
            {
                $html[] = '<pre><code>' . htmlspecialchars( $m[2], ENT_QUOTES, 'UTF-8' ) . '</code></pre>';
                continue;
            }
            if ( $list && preg_match( '/^\s{2,}(.*)$/', $line, $m ) )
            {
                $last = array_pop( $list['items'] );
                $list['items'][] = substr( $last, 0, -5 ) . ' ' . self::inline( $m[1], $linkBase ) . '</li>';
                continue;
            }
            $flushList();
            $flushQuote();
            $paragraph[] = trim( $line );
        }
        if ( $code !== null )
            $html[] = '<pre><code>' . htmlspecialchars( implode( "\n", $code ), ENT_QUOTES, 'UTF-8' ) . '</code></pre>';
        $flushParagraph();
        $flushList();
        $flushQuote();
        // adjacent one-line code blocks belong together
        return str_replace( "</code></pre>\n<pre><code>", "\n", implode( "\n", $html ) );
    }

    /** Inline Markdown of one escaped line. */
    public static function inline( $text, $linkBase = '' )
    {
        $codes = array();
        $text = preg_replace_callback( '/`([^`]+)`/', function ( $m ) use ( &$codes )
        {
            $codes[] = '<code>' . htmlspecialchars( $m[1], ENT_QUOTES, 'UTF-8' ) . '</code>';
            return "\x01" . ( count( $codes ) - 1 ) . "\x01";
        }, (string) $text );
        $text = htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
        // images become links: a readme does not load pictures from elsewhere into the page
        $text = preg_replace_callback( '/!?\[([^\]]*)\]\(([^)\s]+)(?:\s+&quot;[^&]*&quot;)?\)/', function ( $m ) use ( $linkBase )
        {
            $url = html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' );
            if ( !preg_match( '{^https?://}i', $url ) )
            {
                if ( $linkBase === '' || preg_match( '{^[a-z][a-z0-9+.-]*:}i', $url ) || strpos( $url, '//' ) === 0 )
                    return $m[1];
                $url = rtrim( $linkBase, '/' ) . '/' . ltrim( $url, '/' );
            }
            $label = $m[1] !== '' ? $m[1] : htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' );
            return '<a href="' . htmlspecialchars( $url, ENT_QUOTES, 'UTF-8' ) . '" rel="nofollow noopener">' . $label . '</a>';
        }, $text );
        $text = preg_replace( '/\*\*(.+?)\*\*|__(.+?)__/', '<strong>$1$2</strong>', $text );
        $text = preg_replace( '/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/', '<em>$1</em>', $text );
        return preg_replace_callback( "/\x01(\d+)\x01/", function ( $m ) use ( $codes ) { return $codes[(int) $m[1]]; }, $text );
    }
}
