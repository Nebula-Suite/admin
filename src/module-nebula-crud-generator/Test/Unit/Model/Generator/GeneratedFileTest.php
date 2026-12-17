<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Test\Unit\Model\Generator;

use PHPUnit\Framework\TestCase;
use Nebula\CrudGenerator\Model\Generator\GeneratedFile;

class GeneratedFileTest extends TestCase
{
    public function testKindHelpers(): void
    {
        $file = new GeneratedFile('etc/di.xml', '<config/>', 'xml');
        self::assertSame('etc/di.xml', $file->relativePath);
        self::assertTrue($file->isXml());
        self::assertFalse($file->isPhp());
        self::assertFalse($file->isJson());
    }
}
