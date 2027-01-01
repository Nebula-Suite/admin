<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Test\Unit\Model\Preview;

use Nebula\EmailTemplateEditor\Model\Preview\PreviewStyles;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PreviewStylesTest extends TestCase
{
    private PreviewStyles $styles;

    protected function setUp(): void
    {
        $this->styles = new PreviewStyles();
    }

    #[DataProvider('keptCss')]
    public function testKeepsOrdinaryRules(string $css): void
    {
        self::assertSame('<style>' . $css . '</style>', $this->styles->tag($css));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function keptCss(): array
    {
        return [
            'link states' => ['a:hover,a:visited{color:#b4560f!important}'],
            'media query' => ['@media only screen and (max-width:639px){.main > td{width:100%}}'],
            'dark scheme' => ['@media (prefers-color-scheme:dark){body{background:#111;color:#eee}}'],
            'braces and semicolons in a string' => ['p::before{content:"a;b}c";color:red}'],
            'escapes' => ['q::before{content:"\201C"}.w-1\/2{width:50%}'],
            'comment marks in a string' => ['p::before{content:"/*";color:red}p::after{content:"*/"}'],
            'range media query' => ['@media (width<=600px){a{color:red}}@media (400px < width){b{color:red}}'],
            'names close to unsafe ones' => ['html{scroll-behavior:smooth}.image{background-image:none}'],
        ];
    }

    #[DataProvider('partlyKeptCss')]
    public function testDropsOnlyTheUnsafePart(string $css, string $expected): void
    {
        self::assertSame('<style>' . $expected . '</style>', $this->styles->tag($css));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function partlyKeptCss(): array
    {
        return [
            'import' => ['@import url("https://example.test/a;b.css");a{color:red}', 'a{color:red}'],
            'import by string' => ["@import 'https://example.test/a.css' screen;a{color:red}", 'a{color:red}'],
            'font file' => [
                '@font-face{font-family:X;src:url(https://example.test/x.woff2)}a{color:red}',
                'a{color:red}',
            ],
            'background' => ['a{background:url(https://example.test/a.png);color:red}', 'a{;color:red}'],
            'data url' => ['a{background:url(data:image/png;base64,AA==);color:red}', 'a{;color:red}'],
            'image set' => ['a{background:image-set("https://example.test/a.png" 1x);color:red}', 'a{;color:red}'],
            'escaped function name' => ['a{background:\75 rl(https://example.test/a.png);color:red}', 'a{;color:red}'],
            'custom property' => ['a{--x:URL("https://example.test/a.png");color:red}', 'a{;color:red}'],
            'expression' => ['a{width:expression(steal());color:red}', 'a{;color:red}'],
            'behavior' => ['a{behavior:none;color:red}', 'a{;color:red}'],
            'comment' => ['/* note */a{color:/* x */red}', 'a{color:red}'],
            'tag start joined after comment' => ['a{}</**//style><p>', 'a{}/style>p>'],
            'doubled tag start' => ['a{}<</style><<p>', 'a{}/style>p>'],
            'html comment marks' => ['<!-- a{color:red} -->', 'a{color:red}'],
            'import of a bare url with semicolons' => [
                '@import url(https://example.test/css?family=X:wght@400;700);a{color:red}',
                'a{color:red}',
            ],
        ];
    }

    #[DataProvider('hostileCss')]
    public function testHostileCssNeverGetsThrough(string $css): void
    {
        $tag = $this->styles->tag($css);

        self::assertLessThanOrEqual(1, substr_count($tag, '</'));
        self::assertDoesNotMatchRegularExpression('/<(?!\/?style>)/', $tag);
        self::assertStringNotContainsString('example.test', $tag);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function hostileCss(): array
    {
        return [
            'closes the tag' => ['a{}</style><img src="a.png">{background:url(//example.test)}'],
            'name joined after cleaning' => ['a{background:u<rl(https://example.test/a.png)}'],
            'name joined after comment' => ['a{background:u/**/rl(https://example.test/a.png)}'],
            'nested import' => ['@imp@import "x";ort "https://example.test/a.css";a{color:red}'],
            'open quote' => ["a{content:\"\n;background:url(https://example.test/a.png)}"],
            'open quote hides an escape' => ["a{content:'\n;background:\\55\\52\\4c(https://example.test/a.png)}"],
            'string continued on a new line' => ["a{content:\"\\\n\";background:url(https://example.test/a.png)}"],
            'escaped import' => ['@\69mport "https://example.test/a.css";'],
            'zero byte' => ["a{background:u\0rl(https://example.test/a.png)}"],
        ];
    }

    public function testReadsHeadStylesOnly(): void
    {
        $html = '<!-- </head> --><html><head><!--[if mso]><style>a{color:red}</style><![endif]-->'
            . '<style type="text/css" media="screen and (min-width:1px)">a{color:blue}</style>'
            . '<STYLE>b{color:green}</STYLE ></head><body><style>i{color:red}</style></body></html>';

        self::assertSame(
            '<style media="screen and (min-width:1px)">a{color:blue}</style><style>b{color:green}</style>',
            $this->styles->fromHead($html)
        );
    }

    public function testMediaCannotLeaveItsAttribute(): void
    {
        self::assertSame(
            '<style media="x&quot;&gt;&lt;b&gt;">a{color:red}</style>',
            $this->styles->tag('a{color:red}', "media='x\"><b>'")
        );
    }

    public function testNothingWithoutHeadStyles(): void
    {
        self::assertSame('', $this->styles->fromHead('<p>Hi</p>'));
        self::assertSame('', $this->styles->fromHead('<style>a{color:red}</style><p>Hi</p>'));
        self::assertSame('', $this->styles->fromHead('<head><style>@import "a.css";</style></head>'));
    }

    public function testALargeStylesheetIsKept(): void
    {
        $css = str_repeat('.a{color:red;content:"x;y"}', 20000);

        self::assertSame('<style>' . $css . '</style>', $this->styles->tag($css));
    }

    #[DataProvider('longCss')]
    public function testLongPartsDoNotEmptyTheBlock(string $css, string $jit): void
    {
        $previous = (string) ini_set('pcre.jit', $jit);

        try {
            self::assertSame('<style>' . $css . '</style>', $this->styles->tag($css));
            self::assertSame(
                '<style>' . $css . '</style>',
                $this->styles->fromHead('<head><!--' . str_repeat('- ', 500000) . '--><style>' . $css . '</style></head>')
            );
        } finally {
            ini_set('pcre.jit', $previous);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function longCss(): iterable
    {
        $long = str_repeat('A', 500000);
        $cases = [
            'quoted data' => 'a{content:"' . $long . '"}',
            'many escapes' => "a{content:'" . str_repeat('\\a ', 200000) . "'}",
            'unquoted value' => 'a{--x:' . $long . '}',
            'many u' => 'a{--x:' . str_repeat('u ', 200000) . '}',
        ];

        foreach ($cases as $name => $css) {
            yield $name => [$css, '1'];
            yield $name . ' without JIT' => [$css, '0'];
        }
    }

    public function testALongCommentIsDropped(): void
    {
        self::assertSame(
            '<style>a{color:red}</style>',
            $this->styles->tag('/*' . str_repeat('* ', 500000) . '*/a{color:red}')
        );
    }
}
