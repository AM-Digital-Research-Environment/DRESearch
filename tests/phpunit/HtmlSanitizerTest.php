<?php

declare(strict_types=1);

namespace DRESearch\Test;

use DRESearch\Security\HtmlSanitizer;
use PHPUnit\Framework\TestCase;

final class HtmlSanitizerTest extends TestCase
{
    public function testRemovesScriptsHandlersAndUnsafeLinks(): void
    {
        $html = HtmlSanitizer::sanitize(
            '<div><p onclick="bad()">Intro <span><script>alert(1)</script><em>safe</em></span>'
            . '<a href="javascript:bad()" style="color:red">bad</a></p></div>'
            . '<a href="https://example.test">good</a>',
        );
        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('alert(1)', $html);
        self::assertStringNotContainsString('onclick', $html);
        self::assertStringNotContainsString('javascript:', $html);
        self::assertStringContainsString('<em>safe</em>', $html);
        self::assertStringContainsString('href="https://example.test"', $html);
        self::assertStringContainsString('rel="noopener noreferrer"', $html);
    }

    /** Pasted HTML with an unmatched end tag keeps everything after it. */
    public function testAStrayEndTagTruncatesNothing(): void
    {
        self::assertSame('<p>first</p><p>second</p>', HtmlSanitizer::sanitize('<p>first</p></div><p>second</p>'));
        self::assertSame('<p>Café – “quoted”</p>', HtmlSanitizer::sanitize('<p>Café – “quoted”</p>'));
    }

    public function testOnlySiteRelativePathsCountAsRelative(): void
    {
        self::assertSame('<a href="/s/amira/page/about" rel="noopener noreferrer">ok</a>', HtmlSanitizer::sanitize('<a href="/s/amira/page/about">ok</a>'));
        self::assertSame('<a>a</a>', HtmlSanitizer::sanitize('<a href="//evil.example/x">a</a>'));
        self::assertSame('<a>b</a>', HtmlSanitizer::sanitize('<a href="/\evil.example">b</a>'));
    }

    public function testCommentsAreDropped(): void
    {
        self::assertSame('<p>kept</p>', HtmlSanitizer::sanitize('<!-- a note --><p>kept<!--[if IE]>x<![endif]--></p>'));
    }
}
