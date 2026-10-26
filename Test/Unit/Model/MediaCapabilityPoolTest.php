<?php

declare(strict_types=1);

namespace Nebula\Media\Test\Unit\Model;

use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use Nebula\Media\Api\V1\MediaCapabilityInterface;
use Nebula\Media\Model\MediaCapabilityPool;

/**
 * The pool is the contract between free's media page and every package that adds to it, so what
 * it refuses matters more than what it accepts.
 */
class MediaCapabilityPoolTest extends TestCase
{
    /**
     * @param array<string, mixed> $config
     */
    private function capability(
        string $code,
        bool $available = true,
        array $config = ['url' => '/x']
    ): MediaCapabilityInterface {
        return new class ($code, $available, $config) implements MediaCapabilityInterface {
            /** @param array<string, mixed> $config */
            public function __construct(
                private readonly string $code,
                private readonly bool $available,
                private readonly array $config
            ) {
            }

            public function getCode(): string
            {
                return $this->code;
            }

            public function isAvailable(): bool
            {
                return $this->available;
            }

            /** @return array<string, mixed> */
            public function getConfig(): array
            {
                return $this->config;
            }
        };
    }

    public function testTheWrongInterfaceIsRefusedAndTheOffenderIsNamed(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessageMatches('/somebody_elses_capability/');

        new MediaCapabilityPool(['somebody_elses_capability' => new \stdClass()]);
    }

    public function testAnEmptyCodeIsRefused(): void
    {
        $this->expectException(LocalizedException::class);

        new MediaCapabilityPool(['broken' => $this->capability('')]);
    }

    public function testAvailableCapabilitiesAreMergedByCode(): void
    {
        $pool = new MediaCapabilityPool([
            'focal' => $this->capability('focal', true, ['saveUrl' => '/focal/save']),
            'editor' => $this->capability('editor', true, ['applyUrl' => '/editor/apply']),
        ]);

        self::assertSame(
            [
                'focal' => ['saveUrl' => '/focal/save'],
                'editor' => ['applyUrl' => '/editor/apply'],
            ],
            $pool->getMergedConfig()
        );
    }

    /**
     * An unavailable capability must be absent from the config, not present and disabled. The
     * component renders what it finds, so absence is how a role without the ACL for an endpoint
     * ends up without the control that calls it.
     */
    public function testAnUnavailableCapabilityIsNotMerged(): void
    {
        $pool = new MediaCapabilityPool([
            'focal' => $this->capability('focal', false),
            'editor' => $this->capability('editor', true, ['applyUrl' => '/apply']),
        ]);

        self::assertSame(['editor'], array_keys($pool->getMergedConfig()));
        self::assertFalse($pool->has('nope'));
        self::assertTrue($pool->has('focal'), 'Registered but unavailable is still registered.');
    }

    /**
     * This config is serialised into an `x-data` attribute. An object in there does not degrade,
     * it breaks the attribute, and the whole media component then fails to mount, on every admin
     * page, because of a contribution from a different package. Refusing it keeps the blast
     * radius on the package that got it wrong.
     *
     * @param array<string, mixed> $config
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unserialisableConfigProvider')]
    public function testAnUnserialisableConfigIsRefused(array $config): void
    {
        $pool = new MediaCapabilityPool(['bad' => $this->capability('bad', true, $config)]);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessageMatches('/bad/');

        $pool->getMergedConfig();
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function unserialisableConfigProvider(): array
    {
        return [
            'object leaf' => [['handle' => new \stdClass()]],
            'closure leaf' => [['callback' => static fn (): int => 1]],
            'object nested in an array' => [['options' => ['deep' => ['worse' => new \stdClass()]]]],
        ];
    }

    public function testScalarsNullAndNestedArraysAreAllowed(): void
    {
        $pool = new MediaCapabilityPool([
            'ok' => $this->capability('ok', true, [
                'url' => '/x',
                'enabled' => true,
                'max' => 10,
                'ratio' => 1.5,
                'absent' => null,
                'ratios' => ['1:1', '4:3', ['label' => 'wide', 'value' => 1.78]],
            ]),
        ]);

        self::assertArrayHasKey('ok', $pool->getMergedConfig());
    }

    public function testAnEmptyPoolMergesToAnEmptyArray(): void
    {
        self::assertSame([], (new MediaCapabilityPool())->getMergedConfig());
    }
}
