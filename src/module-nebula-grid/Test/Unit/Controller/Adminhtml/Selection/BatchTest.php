<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Controller\Adminhtml\Selection;

use PHPUnit\Framework\TestCase;
use Nebula\Component\Api\V1\SelectionSourceInterface;
use Nebula\Grid\Controller\Adminhtml\Selection\Batch;

/**
 * The batch endpoint's two load-bearing, invisible properties, asserted structurally over the
 * shipped source for the same reason {@see SearchTest}: `Backend\App\Action`'s constructor pulls in
 * the whole backend context, so building one to observe a single call would be a test about mocks.
 *
 * What must not regress: the session is closed before any source runs (or the one request holds the
 * lock across N searches and the batching buys nothing), and every source is authorised
 * individually (or the batch becomes a way to read a source the admin's role forbids).
 */
final class BatchTest extends TestCase
{
    public function testTheSessionIsClosedBeforeAnySourceRuns(): void
    {
        $body = $this->body();

        $close = strpos($body, 'session->writeClose()');
        $work = strpos($body, 'registry->has(');

        self::assertIsInt($close, 'Batch::execute() no longer closes the admin session (#252).');
        self::assertIsInt($work);
        self::assertLessThan(
            $work,
            $close,
            'The session is closed after the batch has started working, so the lock is held across '
            . 'the searches and the one-request win is lost.'
        );
    }

    /**
     * Every source is gated by its own resource inside the loop, and a forbidden one is skipped
     * rather than failing the batch. A batch that authorised only the endpoint would hand any admin
     * every source's data.
     */
    public function testEachSourceIsAuthorisedIndividually(): void
    {
        $body = $this->body();

        self::assertStringContainsString(
            'isAllowed($source->getAclResource())',
            $body,
            'Batch::execute() no longer checks each source against its own ACL resource.'
        );
        self::assertMatchesRegularExpression(
            '/isAllowed\(\$source->getAclResource\(\)\)\)\s*\{\s*continue;/',
            $body,
            'A source the admin may not access must be skipped (continue), not fail the whole batch '
            . 'or be returned anyway.'
        );
    }

    /** The response is keyed by source alias, mirroring Search's per-source {items, hasMore}. */
    public function testTheResponseIsKeyedBySource(): void
    {
        $body = $this->body();

        self::assertStringContainsString("\$results[\$alias] = ['items' => \$rows, 'hasMore' => \$hasMore]", $body);
        self::assertStringContainsString("setData(['results' => \$results])", $body);
    }

    /**
     * A single request cannot fan out to unbounded sources. Without a cap the endpoint would
     * reintroduce, in one request, the very cost batching removed.
     */
    public function testTheSourceCountIsCapped(): void
    {
        $file = (string) (new \ReflectionClass(Batch::class))->getFileName();
        $source = (string) file_get_contents($file);

        self::assertStringContainsString('MAX_SOURCES', $source);
        self::assertStringContainsString('array_slice($aliases, 0, self::MAX_SOURCES)', $source);
    }

    /**
     * The same no-session-write contract Search relies on: this now calls several sources per
     * request behind one writeClose(), so the rule stated on the interface matters more, not less.
     */
    public function testTheInterfaceStillStatesTheNoSessionWriteRule(): void
    {
        $file = (new \ReflectionClass(SelectionSourceInterface::class))->getFileName();
        self::assertIsString($file);

        self::assertStringContainsString(
            'MUST NOT WRITE TO THE SESSION',
            (string) file_get_contents($file)
        );
    }

    /** The body of execute(), so a mention in the class docblock cannot satisfy the assertions. */
    private function body(): string
    {
        $method = new \ReflectionMethod(Batch::class, 'execute');
        $file = $method->getFileName();
        self::assertIsString($file);

        $lines = file((string) $file);
        self::assertIsArray($lines);

        return implode('', array_slice(
            $lines,
            $method->getStartLine() - 1,
            $method->getEndLine() - $method->getStartLine() + 1
        ));
    }
}
