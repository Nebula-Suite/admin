<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Authentication;

use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;

/**
 * The address the rate limiter counts against.
 *
 * This used to be `RequestInterface::getClientIp()`, which defaults to `$checkProxy = true` and
 * therefore reads `X-Forwarded-For` when it is present. A client sets that header, so a single
 * attacker could spend an unlimited number of attempts by changing one string per request: the
 * rate limiter counted a different bucket every time and never reached its own threshold.
 *
 * `RemoteAddress` reads `REMOTE_ADDR` and consults forwarded headers only for the list an operator
 * configured in `di.xml` (`alternativeHeaders`). That is the same source Magento's own brute-force
 * protection uses, and it means the header is trusted exactly where the deployment says a proxy
 * sets it and nowhere else.
 *
 * Falling back to a literal when the address cannot be read is deliberate. An empty key would put
 * every such request in one bucket keyed on the empty string, which is a shared bucket by accident;
 * this makes it a shared bucket on purpose, and a request with no readable address is not a request
 * we want to hand unlimited attempts to.
 */
class ClientIpResolver
{
    private const UNKNOWN = 'unknown';

    public function __construct(
        private readonly RemoteAddress $remoteAddress
    ) {
    }

    public function resolve(): string
    {
        $ip = $this->remoteAddress->getRemoteAddress();

        return is_string($ip) && $ip !== '' ? $ip : self::UNKNOWN;
    }
}
