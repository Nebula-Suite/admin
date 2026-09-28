<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Cache\Type;

use Magento\Framework\App\Cache\Type\FrontendPool;
use Magento\Framework\Cache\Frontend\Decorator\TagScope;

class UiBridge extends TagScope
{
    public const TYPE_IDENTIFIER = 'nebula_ui_bridge';
    public const CACHE_TAG = 'NEBULA_UI_BRIDGE';

    public function __construct(FrontendPool $cacheFrontendPool)
    {
        parent::__construct($cacheFrontendPool->get(self::TYPE_IDENTIFIER), self::CACHE_TAG);
    }
}
