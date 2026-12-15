<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Api;

use Nebula\UiBridge\Engine\ConverterContext;
use Nebula\UiBridge\Engine\NodeContext;
use Nebula\UiBridge\Engine\NodeResult;

interface NodeConverterInterface
{
    public function supports(NodeContext $node): bool;

    public function convert(NodeContext $node, ConverterContext $ctx): NodeResult;
}
