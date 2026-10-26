<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Filter\TranslitUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\LandingPage\Model\UrlKey;

class UrlKeyTest extends TestCase
{
    private UrlKey $urlKey;

    protected function setUp(): void
    {
        $this->urlKey = new UrlKey(new TranslitUrl($this->createMock(ScopeConfigInterface::class)));
    }

    #[DataProvider('slugs')]
    public function testTheKeyIsNormalisedForUrlRewrite(string $input, string $expected): void
    {
        self::assertSame($expected, $this->urlKey->normalise($input));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function slugs(): array
    {
        return [
            'already clean' => ['black-friday', 'black-friday'],
            'spaces become hyphens' => ['Black Friday 2026', 'black-friday-2026'],
            'mixed case is lowered' => ['BlackFriday', 'blackfriday'],
            'punctuation collapses' => ['black:::friday!!!', 'black-friday'],
            'repeated hyphens collapse' => ['black---friday', 'black-friday'],
            'edges are trimmed' => ['  -black-friday-  ', 'black-friday'],
            'a path stays a path' => ['sale/black-friday', 'sale/black-friday'],
            'empty path segments go' => ['/sale//Black Friday/', 'sale/black-friday'],
            'empty stays empty' => ['', ''],
            'punctuation only is empty' => ['???', ''],
        ];
    }

    /**
     * The product rules transliterate, so the same words give the same slug on a product and on a
     * landing page.
     */
    public function testAccentsAndCyrillicAreTransliteratedAsForAProduct(): void
    {
        self::assertSame('cafe-creme', $this->urlKey->normalise('Café Crème'));
        self::assertSame('grosse-strasse', $this->urlKey->normalise('Größe & Straße'));
        self::assertSame('chernaja-pjatnica', $this->urlKey->normalise('Черная Пятница'));
    }

    #[DataProvider('headings')]
    public function testAHeadingGivesTheSlugAProductWould(string $heading, string $expected): void
    {
        self::assertSame($expected, $this->urlKey->fromText($heading));
        self::assertSame($expected, $this->urlKey->normalise($heading));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function headings(): array
    {
        return [
            'o with stroke' => ['Søren sale', 'soren-sale'],
            'sharp s' => ['Straße Sale', 'strasse-sale'],
            'l with stroke' => ['Łódź deals', 'lodz-deals'],
            'ae ligature' => ['Æble', 'aeble'],
        ];
    }

    public function testTheStoreUrlConvertConfigIsApplied(): void
    {
        $config = $this->createMock(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnCallback(
            static fn (string $path) => $path === 'url/convert' ? ['ae' => ['from' => 'Ä', 'to' => 'ae']] : null
        );

        self::assertSame('aepfel', (new UrlKey(new TranslitUrl($config)))->fromText('Äpfel'));
    }

    public function testDiConfiguresTheFilterSoTheStoreConfigReachesProduction(): void
    {
        $di = simplexml_load_file(dirname(__DIR__, 3) . '/etc/di.xml');
        $argument = $di->xpath('//type[@name="Nebula\\LandingPage\\Model\\UrlKey"]/arguments/argument[@name="translitUrl"]');

        self::assertCount(1, $argument);
        self::assertSame('object', (string) $argument[0]->attributes('xsi', true)->type);
        self::assertSame(TranslitUrl::class, (string) $argument[0]);
    }

    public function testAKeyMadeFromTextTreatsASlashAsPunctuation(): void
    {
        self::assertSame('summer-sale-50-50', $this->urlKey->fromText('Summer Sale 50/50'));
    }

    /**
     * Pro builds this with no arguments, so that must keep working and follow the same rules.
     */
    public function testItWorksWithoutAnInjectedFilter(): void
    {
        self::assertSame('sale/cafe-creme', (new UrlKey())->normalise('Sale/Café Crème'));
    }
}
