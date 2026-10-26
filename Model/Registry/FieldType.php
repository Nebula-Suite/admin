<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Registry;

use Nebula\Component\Api\V1\FieldRendererInterface;

/**
 * A field type registered entirely from `di.xml`, with no PHP class of its own.
 *
 * `FieldRendererInterface` has always had exactly two answers to give — the Alpine component that
 * drives the field, and the template that renders it — and both are strings. Requiring a class per
 * field type to return two strings is the sort of ceremony that stops people using a registry, and
 * `RendererPool`'s `fieldRenderers` map sat empty from the day it was written partly for that
 * reason. A virtualType is enough:
 *
 *     <virtualType name="Vendor\Module\Model\Registry\MarkdownFieldType"
 *                  type="Nebula\Component\Model\Registry\FieldType">
 *         <arguments>
 *             <argument name="componentName" xsi:type="string">nebulaField_markdown</argument>
 *             <argument name="template" xsi:type="string">Vendor_Module::field/markdown.phtml</argument>
 *         </arguments>
 *     </virtualType>
 *
 *     <type name="Nebula\Component\Model\RendererPool">
 *         <arguments>
 *             <argument name="fieldRenderers" xsi:type="array">
 *                 <item name="markdown" xsi:type="object">Vendor\Module\Model\Registry\MarkdownFieldType</item>
 *             </argument>
 *         </arguments>
 *     </type>
 *
 * That is the acceptance rule the review asked for: one adapter and one definition, and no edit to
 * a switch in the engine. A field type that genuinely needs behaviour can still implement
 * {@see FieldRendererInterface} directly.
 */
class FieldType implements FieldRendererInterface
{
    /**
     * @param string $componentName Alpine component name, e.g. `nebulaField_text`.
     * @param string $template Template id, e.g. `Nebula_Form::field/text.phtml`.
     */
    public function __construct(
        private readonly string $componentName = '',
        private readonly string $template = ''
    ) {
    }

    public function getComponentName(): string
    {
        return $this->componentName;
    }

    public function getTemplate(): string
    {
        return $this->template;
    }
}
