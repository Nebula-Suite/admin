<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Model\Authentication;

use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Model\Authentication\ClientIpResolver;

/**
 * The address the throttle counts against.
 *
 * This used to be `RequestInterface::getClientIp()`, whose `$checkProxy` argument defaults to true,
 * so it reads `X-Forwarded-For` whenever a client sends one. A client sends whatever it likes: one
 * attacker could spend unlimited attempts by varying a header, because every request landed in a
 * different bucket and no bucket ever reached its threshold.
 *
 * `RemoteAddress` reads REMOTE_ADDR and consults forwarded headers only where an operator has
 * configured which ones to trust, which is where the deployment says a proxy sets them.
 */
class ClientIpResolverTest extends TestCase
{
    public function testUsesTheRemoteAddress(): void
    {
        $this->assertSame('198.51.100.7', $this->resolver('198.51.100.7')->resolve());
    }

    /**
     * An unreadable address must not become the empty string. That would be one shared bucket by
     * accident, keyed on '', which is both a lockout of everyone in it and, once full, a bucket an
     * attacker can park in. A named bucket is the same sharing made deliberate.
     */
    public function testFallsBackToANamedBucketWhenTheAddressCannotBeRead(): void
    {
        $this->assertSame('unknown', $this->resolver(false)->resolve());
        $this->assertSame('unknown', $this->resolver('')->resolve());
    }

    private function resolver(string|false $remoteAddress): ClientIpResolver
    {
        $remote = $this->createStub(RemoteAddress::class);
        $remote->method('getRemoteAddress')->willReturn($remoteAddress);

        return new ClientIpResolver($remote);
    }
}
