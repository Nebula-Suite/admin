<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Test\Unit\Model\Mapping;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\CrudGenerator\Model\Schema\ColumnDefinition;
use Nebula\CrudGenerator\Model\Mapping\PhpTypeMapper;

class PhpTypeMapperTest extends TestCase
{
    #[DataProvider('types')]
    public function testMapsDbTypeToPhpType(string $xsi, ?int $length, string $expected): void
    {
        $col = new ColumnDefinition('c', $xsi, false, false, $length);
        self::assertSame($expected, (new PhpTypeMapper())->phpType($col));
    }

    public static function types(): array
    {
        return [
            'int'       => ['int', null, 'int'],
            'smallint'  => ['smallint', null, 'int'],
            'bigint'    => ['bigint', null, 'int'],
            'tinyint'   => ['tinyint', null, 'int'],
            'bool tiny' => ['tinyint', 1, 'bool'],
            'boolean'   => ['boolean', null, 'bool'],
            'decimal'   => ['decimal', null, 'string'],
            'float'     => ['float', null, 'float'],
            'double'    => ['double', null, 'float'],
            'varchar'   => ['varchar', 255, 'string'],
            'text'      => ['text', null, 'string'],
            'datetime'  => ['datetime', null, 'string'],
            'timestamp' => ['timestamp', null, 'string'],
            'json'      => ['json', null, 'string'],
        ];
    }
}
