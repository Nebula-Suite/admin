<?php

declare(strict_types=1);

namespace Nebula\Media\Test\Unit\Model\Usage;

use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Media\Api\V1\MediaUsageSourceInterface;
use Nebula\Media\Model\Usage\MediaUsage;
use Nebula\Media\Model\Usage\MediaUsagePool;
use RuntimeException;

/**
 * The pool's job is to be pessimistic, so almost every test here is about a failure being
 * preserved rather than swallowed.
 */
class MediaUsagePoolTest extends TestCase
{
    private const PATH = 'wysiwyg/banner.jpg';

    public function testRejectsASourceThatDoesNotImplementTheInterface(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Media usage source "broken" does not implement');

        new MediaUsagePool($this->logger(), ['broken' => new \stdClass()]);
    }

    public function testMergesWhatEverySourceFinds(): void
    {
        $pool = new MediaUsagePool($this->logger(), [
            'a' => $this->source(['wysiwyg/banner.jpg' => [$this->usage('cms_page', '1')]]),
            'b' => $this->source(['wysiwyg/banner.jpg' => [$this->usage('cms_block', '7')]]),
        ]);

        $report = $pool->findUsages([self::PATH]);

        $this->assertTrue($report->complete);
        $this->assertSame(2, $report->countFor(self::PATH));
        $this->assertCount(2, $report->all());
    }

    public function testAnEmptyAnswerFromEverySourceIsComplete(): void
    {
        $pool = new MediaUsagePool($this->logger(), ['a' => $this->source([])]);

        $report = $pool->findUsages([self::PATH]);

        $this->assertTrue($report->complete);
        $this->assertFalse($report->hasBlockingUsages());
        $this->assertTrue($pool->isProvablyUnused([self::PATH]));
    }

    /**
     * The inversion against the thumbnail pool: a source that throws must not be quietly dropped,
     * because dropping it turns "I do not know" into "nothing uses this".
     */
    public function testASourceThatThrowsMakesTheAnswerIncompleteRatherThanEmpty(): void
    {
        $failing = $this->createMock(MediaUsageSourceInterface::class);
        $failing->method('getLabel')->willReturn('Broken source');
        $failing->method('findUsages')->willThrowException(new RuntimeException('table is gone'));

        $pool = new MediaUsagePool($this->logger(), [
            'ok' => $this->source([]),
            'bad' => $failing,
        ]);

        $report = $pool->findUsages([self::PATH]);

        $this->assertFalse($report->complete);
        $this->assertSame([], $report->usages);
        $this->assertTrue($report->hasBlockingUsages(), 'an unreadable source must block the action');
        $this->assertFalse($pool->isProvablyUnused([self::PATH]));
        $this->assertStringContainsString('Broken source', $report->problems[0]);
    }

    public function testNoSourcesAtAllIsIncompleteNotPermissive(): void
    {
        $pool = new MediaUsagePool($this->logger(), []);

        $report = $pool->findUsages([self::PATH]);

        $this->assertFalse($report->complete);
        $this->assertTrue($report->hasBlockingUsages());
        $this->assertNotSame([], $report->problems);
    }

    public function testAnEmptySelectionAsksNothingAndIsComplete(): void
    {
        $source = $this->createMock(MediaUsageSourceInterface::class);
        $source->expects($this->never())->method('findUsages');

        $pool = new MediaUsagePool($this->logger(), ['a' => $source]);

        $report = $pool->findUsages(['', '']);

        $this->assertTrue($report->complete);
        $this->assertFalse($report->hasBlockingUsages());
    }

    public function testAsksEachPathOnce(): void
    {
        $source = $this->createMock(MediaUsageSourceInterface::class);
        $source->method('getLabel')->willReturn('Test');
        $source->expects($this->once())
            ->method('findUsages')
            ->with([self::PATH, 'wysiwyg/other.png'])
            ->willReturn([]);

        $pool = new MediaUsagePool($this->logger(), ['a' => $source]);
        $pool->findUsages([self::PATH, 'wysiwyg/other.png', self::PATH]);
    }

    /**
     * @param array<string, MediaUsage[]> $found
     */
    private function source(array $found): MediaUsageSourceInterface
    {
        $source = $this->createMock(MediaUsageSourceInterface::class);
        $source->method('getLabel')->willReturn('Test source');
        $source->method('findUsages')->willReturn($found);

        return $source;
    }

    private function usage(string $entityType, string $entityId): MediaUsage
    {
        return new MediaUsage('Test source', $entityType, $entityId, 'content');
    }

    private function logger(): LoggerInterface
    {
        return $this->createMock(LoggerInterface::class);
    }
}
