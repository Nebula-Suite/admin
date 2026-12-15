<?php

declare(strict_types=1);

namespace Nebula\Component\Test\Unit\Model\Registry;

use PHPUnit\Framework\TestCase;
use Nebula\Component\Api\V1\FieldRendererInterface;
use Nebula\Component\Model\Registry\FieldType;
use Nebula\Component\Model\RendererPool;

/**
 * Pins the field-type registry, which existed as an empty array with no readers until 2026-08-04.
 *
 * `RendererPool::$fieldRenderers` was declared, documented and dispatched from nowhere;
 * `getFieldComponent()` had no caller outside this class. Meanwhile forms resolved field templates
 * from a second, undocumented map on `NebulaForm\Block\Form`. The review called the first dead code
 * and it was right, but the interesting half is that the live mechanism was the one nobody had
 * written down.
 *
 * The acceptance rule under test: a field type can be added with one adapter and one definition,
 * and no edit to a switch in the engine. `FieldType` is what makes "one adapter" mean a virtualType
 * rather than a class.
 */
class FieldTypeRegistryTest extends TestCase
{
    public function testAFieldTypeCanBeRegisteredWithNoPhpClassOfItsOwn(): void
    {
        $pool = new RendererPool([
            'pagebuilder' => new FieldType('nebulaField_pagebuilder', 'Vendor_Module::field/pagebuilder.phtml'),
        ]);

        $this->assertSame('Vendor_Module::field/pagebuilder.phtml', $pool->getFieldTemplate('pagebuilder'));
        $this->assertSame('nebulaField_pagebuilder', $pool->getFieldComponent('pagebuilder'));
    }

    public function testAnUnregisteredTypeHasNoTemplateRatherThanThrowing(): void
    {
        // '' is the caller's "no override, use the built-in partial" signal. Throwing here would
        // turn every built-in field type into an exception.
        $this->assertSame('', (new RendererPool())->getFieldTemplate('text'));
    }

    public function testComponentNameStillFallsBackToTheConvention(): void
    {
        $this->assertSame('nebulaField_text', (new RendererPool())->getFieldComponent('text'));
    }

    public function testAClassBackedRendererStillWorks(): void
    {
        // FieldType is a convenience, not a replacement: a type that needs real behaviour
        // implements the interface directly and must keep resolving.
        $renderer = new class implements FieldRendererInterface {
            public function getComponentName(): string
            {
                return 'nebulaField_computed';
            }

            public function getTemplate(): string
            {
                return 'Vendor_Module::field/computed.phtml';
            }
        };

        $pool = new RendererPool(['computed' => $renderer]);

        $this->assertSame('Vendor_Module::field/computed.phtml', $pool->getFieldTemplate('computed'));
        $this->assertSame($renderer, $pool->getFieldRenderer('computed'));
    }

    public function testTheRegistryReportsItsOwnSize(): void
    {
        // DoctorCommand reflects over this to report registry health; it read 0 for every install
        // that ever ran, which is how the dead array stayed unnoticed.
        $pool = new RendererPool(['a' => new FieldType('x', 'y'), 'b' => new FieldType('p', 'q')]);

        $this->assertSame(2, $pool->getFieldRendererCount());
    }
}
