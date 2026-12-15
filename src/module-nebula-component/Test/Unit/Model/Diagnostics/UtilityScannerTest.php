<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model\Diagnostics;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Component\Model\Diagnostics\UtilityScanner;

/**
 * The tokenizer is where a coverage check earns or loses trust. Every case
 * below is a false positive or a false negative an earlier version of the
 * Python original actually produced.
 */
class UtilityScannerTest extends TestCase
{
    private UtilityScanner $scanner;

    protected function setUp(): void
    {
        $this->scanner = new UtilityScanner();
    }

    public function testReadsRawUtilitiesOutOfAClassAttribute(): void
    {
        $markup = '<div class="flex items-center gap-2 nebula-card px-4 md:px-6"><span class="sr-only">x</span></div>';

        self::assertSame(
            ['flex', 'items-center', 'gap-2', 'px-4', 'md:px-6', 'sr-only'],
            $this->scanner->utilitiesUsedIn($markup),
            'Component classes (nebula-card) are not utilities and are not reported.'
        );
    }

    public function testReadsTheInsideOfAnAlpineBinding(): void
    {
        $markup = '<div :class="open ? \'bg-slate-100 rounded-md\' : \'hidden\'" class="p-2">';

        self::assertSame(
            ['bg-slate-100', 'rounded-md', 'hidden', 'p-2'],
            $this->scanner->utilitiesUsedIn($markup),
            'Expression quotes and ternary punctuation are trimmed from the ENDS only.'
        );
    }

    public function testSkipsAClassListDecidedAtRuntime(): void
    {
        $markup = '<div class="flex <?= $extra ?>"></div><div class="grid ${cols}"></div><div class="{{ classes }} mt-2">';

        self::assertSame([], $this->scanner->utilitiesUsedIn($markup));
    }

    public function testDeduplicatesAcrossAttributes(): void
    {
        $markup = '<a class="mt-2"></a><b class="mt-2 mb-2"></b>';

        self::assertSame(['mt-2', 'mb-2'], $this->scanner->utilitiesUsedIn($markup));
    }

    #[DataProvider('tokenProvider')]
    public function testRecognisesUtilities(string $token, bool $expected): void
    {
        self::assertSame($expected, $this->scanner->isUtility($token), $token);
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function tokenProvider(): array
    {
        return [
            'spacing' => ['px-4', true],
            'negative spacing' => ['-left-1.5', true],
            'variant chain' => ['dark:hover:bg-slate-800', true],
            'bare display' => ['flex', true],
            'grid columns' => ['grid-cols-7', true],
            'arbitrary value' => ['w-[38rem]', true],
            'component class' => ['nebula-btn', false],
            'bem part' => ['acme-thing__part', false],
            'prefix that is not a utility' => ['flexible', false],
            'text without a value' => ['text', false],
            'flex order' => ['order-2', true],
            'flex order keyword' => ['order-first', true],
            // Magento's legacy invoice/creditmemo templates: the first live run reported these
            // four as missing utilities because `order-` was a bare prefix.
            'legacy class starting with order-' => ['order-invoice-tables', false],
        ];
    }

    public function testUnescapesSelectorsBackToMarkupSpelling(): void
    {
        $css = '.flex{display:flex}.md\:px-6{padding:1.5rem}.w-\[38rem\]{width:38rem}.-left-1\.5{left:-.375rem}';

        self::assertSame(
            ['flex', 'md:px-6', 'w-[38rem]', '-left-1.5'],
            array_keys($this->scanner->classesDefinedIn($css))
        );
    }

    public function testWholeTokensOnly(): void
    {
        // The false positive that got the first hand-rolled version switched off:
        // `-left-1.5` reported as a missing `left-1` by a prefix match.
        $emitted = $this->scanner->classesDefinedIn('.-left-1\.5{left:-.375rem}');

        self::assertArrayHasKey('-left-1.5', $emitted);
        self::assertArrayNotHasKey('left-1', $emitted);
    }
}
