<?php

declare(strict_types=1);

namespace Nebula\UiTransformer\Test\Unit\Model;

use Magento\Framework\Filesystem\Driver\File;
use PHPUnit\Framework\TestCase;
use Nebula\UiTransformer\Test\Unit\VendorModulePath;
use Nebula\UiTransformer\Model\Layout\LayoutDraftGenerator;
use Nebula\UiTransformer\Model\Layout\LayoutReferenceFinder;
use Nebula\UiTransformer\Model\MigrationRunner;
use Nebula\UiTransformer\Model\Output\DraftWriter;
use Nebula\UiTransformer\Model\Transform\FormTransformer;
use Nebula\UiTransformer\Model\Transform\ListingTransformer;
use Nebula\UiTransformer\Model\UiComponentSourceResolver;
use Nebula\UiTransformer\Model\Xml\UiComponentReader;

class MigrationRunnerTest extends TestCase
{
    use VendorModulePath;

    public function testRunCreatesDraftArtifacts(): void
    {
        $outputDirectory = sys_get_temp_dir() . '/nebula-ui-transformer-test-' . uniqid('', true);

        $runner = new MigrationRunner(
            new UiComponentSourceResolver(),
            new UiComponentReader(),
            new FormTransformer(),
            new ListingTransformer(),
            new LayoutReferenceFinder(),
            new LayoutDraftGenerator(),
            new DraftWriter(new File())
        );

        $summary = $runner->run($this->vendorModulePath('module-cms'), $outputDirectory);

        self::assertCount(4, $summary['components']);
        self::assertFileExists($outputDirectory . '/form/cms_page_form.json');
        self::assertFileExists($outputDirectory . '/grid/cms_page_listing.json');
        self::assertFileExists($outputDirectory . '/layout/cms_page_edit.xml');
        self::assertFileExists($outputDirectory . '/layout/cms_page_index.xml');
        self::assertFileExists($outputDirectory . '/README.md');
    }

}
