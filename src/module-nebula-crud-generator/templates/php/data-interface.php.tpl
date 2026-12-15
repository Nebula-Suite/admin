<?php

declare(strict_types=1);

namespace {{namespace}}\Api\Data;

interface {{entity}}Interface
{
{{#each columns}}    public const {{constant}} = '{{name}}';
{{/each}}
{{#each columns}}{{#if emitAccessor}}
    public function get{{studly}}(): ?{{phpType}};

    public function set{{studly}}({{setterType}} ${{camel}}): self;
{{/if}}{{/each}}
}
