<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Cache\Type;

use Magento\Framework\App\Cache\Type\FrontendPool;
use Magento\Framework\Cache\Frontend\Decorator\TagScope;

/**
 * The cache type the passkey rate limiter counts in.
 *
 * The limiter used to be injected with `Magento\Framework\App\Cache\Type\Config`, which is a
 * security control living in a cache an operator is told to clear as routine maintenance. Two
 * consequences, neither of them visible as a failure:
 *
 *  - `bin/magento cache:clean config` resets every failure counter, so the standard reflex after
 *    editing `system.xml` also lifts every passkey lockout on the install;
 *  - with the config cache disabled the limiter degrades to a no-op that still returns cleanly,
 *    because a `load()` that always misses reads as "no attempts yet" forever.
 *
 * A cache type of its own is not immunity from `cache:flush`, and nothing in Magento's cache layer
 * can be. It does mean the counters survive the operations people actually perform, and that
 * clearing them is a deliberate act naming this module.
 *
 * Counters are throttling state, not durable records. If they are lost the limiter starts from
 * zero, which is the safe direction to fail for availability and the reason the WebAuthn assertion
 * itself, not this counter, is what stands between an attacker and a session.
 */
class PasskeyThrottle extends TagScope
{
    public const TYPE_IDENTIFIER = 'nebula_passkey_throttle';
    public const CACHE_TAG = 'NEBULA_PASSKEY_THROTTLE';

    public function __construct(FrontendPool $cacheFrontendPool)
    {
        parent::__construct($cacheFrontendPool->get(self::TYPE_IDENTIFIER), self::CACHE_TAG);
    }
}
