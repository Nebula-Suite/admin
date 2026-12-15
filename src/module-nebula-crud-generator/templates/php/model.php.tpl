<?php

declare(strict_types=1);

namespace {{namespace}}\Model;

use Magento\Framework\Model\AbstractModel;
use {{namespace}}\Api\Data\{{entity}}Interface;
use {{namespace}}\Model\ResourceModel\{{entity}} as {{entity}}Resource;

class {{entity}} extends AbstractModel implements {{entity}}Interface
{
    protected function _construct(): void
    {
        $this->_init({{entity}}Resource::class);
    }
{{#each columns}}{{#if emitAccessor}}
    public function get{{studly}}(): ?{{phpType}}
    {
        $value = $this->getData(self::{{constant}});
        return $value === null ? null : ({{phpType}}) $value;
    }

    public function set{{studly}}({{setterType}} ${{camel}}): self
    {
        return $this->setData(self::{{constant}}, ${{camel}});
    }
{{/if}}{{/each}}
}
