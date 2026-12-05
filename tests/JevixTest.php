<?php

declare(strict_types=1);

namespace Imaginaria\Jevix\Tests;

use Imaginaria\Jevix\Jevix;
use Imaginaria\Jevix\JevixInterface;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class JevixTest extends TestCase
{
    private function makeJevix(): Jevix
    {
        $jevix = new Jevix();
        $jevix->cfgAllowTags([
            'a', 'img', 'i', 'b', 'u', 'em', 'strong', 'nobr', 'li', 'ol', 'ul',
            'sup', 'abbr', 'pre', 'acronym', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
            'br', 'code',
        ]);
        $jevix->cfgSetTagShort(['br', 'img']);
        $jevix->cfgSetTagPreformatted(['pre']);
        $jevix->cfgSetTagCutWithContent(['script', 'object', 'iframe', 'style']);
        $jevix->cfgAllowTagParams('a', ['title', 'href']);
        $jevix->cfgAllowTagParams('img', [
            'src', 'alt' => '#text', 'title',
            'align' => ['right', 'left', 'center'],
            'width' => '#int', 'height' => '#int',
        ]);
        $jevix->cfgSetTagParamsRequired('img', 'src');
        $jevix->cfgSetTagParamsRequired('a', 'href');
        $jevix->cfgSetTagParamDefault('a', 'rel', 'nofollow', false);
        $jevix->cfgSetTagNoTypography('code');
        $jevix->cfgSetXHTMLMode(true);

        return $jevix;
    }

    private function parse(Jevix $jevix, string $text, ?array &$errors = null): string
    {
        $errors = null;

        return $jevix->parse($text, $errors);
    }

    public static function parseProvider(): iterable
    {
        yield 'empty input' => ['', ''];
        yield 'plain text' => ['hello', 'hello'];
        yield 'typography quotes' => [
            'Обработка "кавычек" и "вложенных "друг в друга" кавычек".',
            'Обработка «кавычек» и «вложенных „друг в друга“ кавычек».',
        ];
        yield 'typography dash' => ['слово - слово', 'слово — слово'];
        yield 'hyphen is not a dash' => ['от-дефиса', 'от-дефиса'];
        yield 'punctuation spacing' => [
            'запятая,двоеточие:вопрос ?восклицание !слово',
            'запятая, двоеточие: вопрос? восклицание! слово',
        ];
        yield 'ellipsis' => ['многоточие.....', 'многоточие…'];
        yield 'autolink' => [
            'ссылка http://example.com и www.example.org',
            'ссылка <a href="http://example.com" rel="nofollow">example.com</a>'
            . ' и <a href="http://www.example.org" rel="nofollow">www.example.org</a>',
        ];
        yield 'allowed image' => [
            '<img src="x.png" width="10" height="20">',
            '<img src="x.png" width="10" height="20"/>',
        ];
        yield 'allowed link' => [
            '<a href="http://example.com" title="t">link</a>',
            '<a href="http://example.com" title="t" rel="nofollow">link</a>',
        ];
        yield 'preformatted escapes markup' => [
            '<pre><b>x</b> & y</pre>',
            '<pre>&lt;b&gt;x&lt;/b&gt; & y</pre>',
        ];
        yield 'no typography in code' => [
            '<code>"code" - x</code>',
            '<code>&quot;code&quot; - x</code>',
        ];
        yield 'auto br' => ["line1\nline2", "line1<br/>\nline2"];
        yield 'br tag' => ['a<br>b', "a<br/>\nb"];
        yield 'entities' => ['a &amp; b &lt; c', 'a & b &lt; c'];
        yield 'nested tags' => ['<b><i>x</i></b>', '<b><i>x</i></b>'];
        yield 'uppercase tags' => ['<B>X</B>', '<b>X</b>'];
        yield 'percent is kept' => ['2,35%', '2,35%'];
        yield 'zero attribute value is kept' => [
            '<img src="x.png" width="0">',
            '<img src="x.png" width="0"/>',
        ];
        yield 'mailto is added' => [
            '<a href="mail@example.com">m</a>',
            '<a href="mailto:mail@example.com" rel="nofollow">m</a>',
        ];
        yield 'domain gets protocol-relative url' => [
            '<a href="example.com">d</a>',
            '<a href="//example.com" rel="nofollow">d</a>',
        ];
        yield 'relative url is kept' => [
            '<a href="/path/">r</a>',
            '<a href="/path/" rel="nofollow">r</a>',
        ];
    }

    #[DataProvider('parseProvider')]
    public function testParse(string $input, string $expected): void
    {
        $this->assertSame($expected, $this->parse($this->makeJevix(), $input));
    }

    public function testEmptyNonShortTagIsRemoved(): void
    {
        $this->assertSame('', $this->parse($this->makeJevix(), '<b></b>'));
    }

    public function testScriptIsCutWithContent(): void
    {
        $this->assertSame('ab', $this->parse($this->makeJevix(), 'a<script>alert("XSS")</script>b'));
    }

    public function testJavascriptHrefIsRejected(): void
    {
        $jevix = $this->makeJevix();
        $errors = null;
        $result = $jevix->parse('<a href="javascript:alert(1)">XSS</a>', $errors);

        $this->assertSame('XSS', $result);
        $this->assertSame(
            [['Attempting to insert JavaScript into %2$s attribute of %1$s tag', 'a', 'href']],
            $errors
        );
    }

    public function testUnknownImageAttributeIsRejected(): void
    {
        $jevix = $this->makeJevix();
        $errors = null;
        $result = $jevix->parse('<img src="x.png" onload="alert(1)">', $errors);

        $this->assertSame('<img src="x.png"/>', $result);
        $this->assertSame(
            [['%2$s attribute is not allowed in %1$s tag', 'img', 'onload']],
            $errors
        );
    }

    public function testRequiredAttributeIsReported(): void
    {
        $jevix = $this->makeJevix();
        $errors = null;
        $result = $jevix->parse('<img width="10">', $errors);

        $this->assertSame('', $result);
        $this->assertSame(
            [['Missing required %2$s attribute in %1$s tag', 'img', 'src']],
            $errors
        );
    }

    public function testInvalidClosingTagIsRepaired(): void
    {
        $jevix = $this->makeJevix();
        $errors = null;
        $result = $jevix->parse('<b>x</i>', $errors);

        $this->assertSame('<b>x</b>', $result);
        $this->assertSame(
            [['Invalid closing %1$s tag. Expected closing %2$s tag', 'i', 'b']],
            $errors
        );
    }

    public function testTagCallback(): void
    {
        $jevix = new Jevix();
        $jevix->cfgAllowTags(['h6']);
        $jevix->cfgSetTagCallback('h6', static fn (string $content): string => mb_strtoupper($content, 'UTF-8'));

        $this->assertSame('<h6>ТЕКСТ</h6>', $this->parse($jevix, '<h6>текст</h6>'));
    }

    public function testAutoReplace(): void
    {
        $jevix = new Jevix();
        $jevix->cfgSetAutoReplace(['+/-', '(c)'], ['±', '©']);

        $this->assertSame('© ±', $this->parse($jevix, '(c) +/-'));
    }

    public function testAutoLinkModeCanBeDisabled(): void
    {
        $jevix = $this->makeJevix();
        $jevix->cfgSetAutoLinkMode(false);

        $this->assertSame('http://example.com', $this->parse($jevix, 'http://example.com'));
    }

    public function testAutoBrModeCanBeDisabled(): void
    {
        $jevix = $this->makeJevix();
        $jevix->cfgSetAutoBrMode(false);

        $this->assertSame('ab', $this->parse($jevix, "a\nb"));
    }

    public function testXhtmlModeCanBeDisabled(): void
    {
        $jevix = new Jevix();
        $jevix->cfgAllowTags(['b']);
        $jevix->cfgSetXHTMLMode(false);

        $this->assertSame("<b>x</b><br>\ny", $this->parse($jevix, "<b>x</b>\ny"));
    }

    public function testTagIsEmpty(): void
    {
        $jevix = new Jevix();
        $jevix->cfgAllowTags(['iframe']);
        $jevix->cfgSetTagIsEmpty(['iframe']);

        $this->assertSame('<iframe></iframe>', $this->parse($jevix, '<iframe></iframe>'));
    }

    public function testAllowedValueList(): void
    {
        $jevix = new Jevix();
        $jevix->cfgAllowTags(['a']);
        $jevix->cfgAllowTagParams('a', ['target' => ['_blank']]);

        $this->assertSame('<a target="_blank">y</a>', $this->parse($jevix, '<a target="_blank">y</a>'));
        $this->assertSame('<a>y</a>', $this->parse($jevix, '<a target="evil">y</a>'));
    }

    public function testDomainRestrictionsForIframe(): void
    {
        $jevix = new Jevix();
        $jevix->cfgSetAllowedProtocols(['', 'http', 'https'], false, '#domain');
        $jevix->cfgAllowTags(['iframe']);
        $jevix->cfgSetTagIsEmpty(['iframe']);
        $jevix->cfgAllowTagParams('iframe', [
            'src' => ['#domain' => ['youtube.com', 'test.com' => 'embed/[\w\d\-_]+$']],
            'width' => '#int',
            'height' => '#int',
        ]);

        $this->assertSame(
            '<iframe src="https://youtube.com/embed/abc" width="100" height="100"></iframe>',
            $this->parse($jevix, '<iframe src="https://youtube.com/embed/abc" width="100" height="100"></iframe>')
        );

        $errors = null;
        $result = $jevix->parse('<iframe src="https://evil.com/embed/abc" width="100" height="100"></iframe>', $errors);

        $this->assertSame('<iframe width="100" height="100"></iframe>', $result);
        $this->assertCount(1, $errors);
    }

    public function testCfgSetNl(): void
    {
        $jevix = $this->makeJevix();
        $jevix->cfgSetNL("\r\n");

        $this->assertSame("a<br/>\r\nb", $this->parse($jevix, "a\nb"));

        $this->expectException(InvalidArgumentException::class);
        $jevix->cfgSetNL("\n\r");
    }

    public function testUnknownTagThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Tag nope is missing in allowed tags list');

        (new Jevix())->cfgSetTagShort('nope');
    }

    public function testNonStringProtocolsDoNotEmitWarnings(): void
    {
        $warnings = [];
        set_error_handler(static function (int $errno, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });

        try {
            (new Jevix())->cfgSetAllowedProtocols([123, 'http'], true, [456]);
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $warnings);
    }

    public function testEntities1CanBeUnsetWithoutDeprecation(): void
    {
        $deprecations = [];
        set_error_handler(static function (int $errno, string $message) use (&$deprecations): bool {
            if ($errno === E_DEPRECATED || $errno === E_USER_DEPRECATED) {
                $deprecations[] = $message;
            }

            return true;
        });

        try {
            $jevix = new Jevix();
            unset($jevix->entities1['&']);
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $deprecations);
    }

    public function testGetRules(): void
    {
        $jevix = new Jevix();
        $jevix->cfgAllowTags(['b']);

        $rules = $jevix->getRules();

        $this->assertArrayHasKey('b', $rules);
        $this->assertSame(true, $rules['b'][Jevix::TR_TAG_ALLOWED]);
    }

    public function testImplementsInterface(): void
    {
        $this->assertInstanceOf(JevixInterface::class, new Jevix());
    }
}
