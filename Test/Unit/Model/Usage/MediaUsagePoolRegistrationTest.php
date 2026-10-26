<?php

declare(strict_types=1);

namespace Nebula\Media\Test\Unit\Model\Usage;

use PHPUnit\Framework\TestCase;
use Nebula\Media\Api\V1\MediaUsageSourceInterface;
use Nebula\Media\Model\Usage\MediaUsagePool;

/**
 * The fifth of the five DI pools the interop contract list names — and the one that is not a
 * free/Pro seam at all.
 *
 * The list records it as a pool `module-nebula-image` fills. Measured 2026-08-14, nothing in any
 * Pro package registers a usage source: the only registration is this package's own, adding
 * `CoreContentUsageSource` in `etc/di.xml`. So its guard belongs here, where the registration is,
 * rather than in a Pro package's test that could only ever have asserted about its own di.xml.
 *
 * WHY IT MATTERS MORE THAN THE OTHER FOUR
 *
 * The other pools degrade quietly: a missing capability is a button that is not there. This one
 * decides whether a DESTRUCTIVE action is allowed to proceed. Its own di.xml comment states the
 * contract:
 *
 *   > Removing this item does not make the media page permissive. An empty pool reports an
 *   > INCOMPLETE answer, and every destructive action refuses on incomplete.
 *
 * That is the right design, and it means the failure mode inverts. Break the other four and a
 * feature disappears. Break this one and — if the incomplete-means-refuse rule ever regresses
 * alongside it — a delete proceeds against a file something still references, because the pool
 * that would have said "this is in use" was empty and nobody noticed. The registration and the
 * refusal have to be checked together, so this file checks both.
 */
class MediaUsagePoolRegistrationTest extends TestCase
{
    private const DEFINITION = __DIR__ . '/../../../../etc/di.xml';

    public function testThePackageRegistersItsOwnUsageSource(): void
    {
        $registered = $this->registeredSources();

        self::assertNotEmpty(
            $registered,
            'The pool has no sources at all. A pool whose own author registers nothing has no '
            . 'consumer proving it works — two seams in this estate decayed exactly that way, '
            . 'which is why free registers `insert` into the capability pool and `cache` into the '
            . 'thumbnail pool as well.'
        );
    }

    public function testEveryRegisteredSourceImplementsTheContract(): void
    {
        foreach ($this->registeredSources() as $key => $class) {
            self::assertTrue(
                class_exists($class),
                sprintf('di.xml registers "%s" => %s, which does not exist.', $key, $class)
            );
            self::assertTrue(
                is_a($class, MediaUsageSourceInterface::class, true),
                sprintf('%s does not implement %s.', $class, MediaUsageSourceInterface::class)
            );
        }
    }

    /**
     * DI matches arguments by name. Rename the constructor parameter and every registration —
     * this package's and any a merchant adds — is silently dropped, leaving an empty pool.
     */
    public function testTheArgumentNameMatchesTheConstructorParameter(): void
    {
        $constructor = (new \ReflectionClass(MediaUsagePool::class))->getConstructor();
        self::assertNotNull($constructor);

        $names = array_map(
            static fn (\ReflectionParameter $p): string => $p->getName(),
            $constructor->getParameters()
        );

        self::assertContains(
            'sources',
            $names,
            sprintf(
                'etc/di.xml passes <argument name="sources">, and the constructor takes (%s). '
                . 'DI drops a mismatch silently and the pool constructs empty.',
                implode(', ', $names)
            )
        );
    }

    /**
     * The half that makes an empty pool safe rather than permissive. If this ever stops being
     * true, an empty pool stops meaning "I do not know" and starts meaning "nothing uses it",
     * which is the difference between refusing a delete and performing one.
     */
    public function testAnEmptyPoolReportsIncompleteRatherThanUnused(): void
    {
        $pool = new MediaUsagePool($this->createStub(\Psr\Log\LoggerInterface::class), []);
        $report = $pool->findUsages(['some/path.jpg']);

        self::assertFalse(
            $report->complete,
            'An empty pool answered COMPLETE. Every destructive action keys off this: complete '
            . 'plus no references means "safe to delete", so an empty pool would authorise '
            . 'deleting a file every source would have objected to, if any source had been asked.'
        );
    }

    /**
     * @return array<string, string> di.xml item name => class
     */
    private function registeredSources(): array
    {
        $xml = simplexml_load_file(self::DEFINITION);
        self::assertNotFalse($xml, 'etc/di.xml did not parse.');

        $nodes = $xml->xpath(sprintf('//type[@name="%s"]', MediaUsagePool::class));
        self::assertNotEmpty(
            $nodes,
            sprintf('etc/di.xml declares no <type name="%s">.', MediaUsagePool::class)
        );

        $sources = [];
        foreach ($nodes[0]->xpath('.//argument[@name="sources"]/item') as $item) {
            $sources[(string) $item['name']] = trim((string) $item);
        }

        return $sources;
    }
}
