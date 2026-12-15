<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\PageHeading;

class PageHeadingTest extends TestCase
{
    private function page(string $title, ?string $heading): LandingPageInterface
    {
        $page = $this->createMock(LandingPageInterface::class);
        $page->method('getTitle')->willReturn($title);
        $page->method('getHeading')->willReturn($heading);

        return $page;
    }

    public function testShoppersSeeTheHeadingNotTheInternalName(): void
    {
        self::assertSame('Black Friday', (new PageHeading())->for($this->page('Promo test', ' Black Friday ')));
    }

    public function testAnEmptyHeadingFallsBackToTheName(): void
    {
        self::assertSame('Black Friday', (new PageHeading())->for($this->page('Black Friday', '  ')));
        self::assertSame('Black Friday', (new PageHeading())->for($this->page('Black Friday', null)));
    }
}
