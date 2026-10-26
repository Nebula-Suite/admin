<?php

declare(strict_types=1);

namespace Nebula\UiTransformer\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Nebula\UiTransformer\Test\Unit\VendorModulePath;
use Nebula\UiTransformer\Model\UiComponentSourceResolver;

class UiComponentSourceResolverTest extends TestCase
{
    use VendorModulePath;

    public function testResolveModulePathFindsUiComponentFiles(): void
    {
        $resolver = new UiComponentSourceResolver();
        $source = $resolver->resolve($this->getCmsModulePath());

        self::assertSame('module-cms', $source['name']);
        self::assertSame($this->getCmsModulePath(), $source['modulePath']);
        self::assertContains($this->getCmsFilePath('cms_page_form.xml'), $source['files']);
        self::assertContains($this->getCmsFilePath('cms_page_listing.xml'), $source['files']);
    }

    public function testResolveSingleFileDetectsModulePath(): void
    {
        $resolver = new UiComponentSourceResolver();
        $source = $resolver->resolve($this->getCmsFilePath('cms_page_form.xml'));

        self::assertSame($this->getCmsModulePath(), $source['modulePath']);
        self::assertSame([$this->getCmsFilePath('cms_page_form.xml')], $source['files']);
    }

    private function getCmsModulePath(): string
    {
        return $this->vendorModulePath('module-cms');
    }

    private function getCmsFilePath(string $fileName): string
    {
        return $this->getCmsModulePath() . '/view/adminhtml/ui_component/' . $fileName;
    }

}
