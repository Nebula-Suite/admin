<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Controller\Adminhtml\Selection;

use PHPUnit\Framework\TestCase;
use Nebula\Component\Api\V1\SelectionSourceInterface;
use Nebula\Grid\Controller\Adminhtml\Selection\Search;

/**
 * The session close is the whole point of this controller's performance behaviour, and it is
 * invisible: removing the line changes no output, breaks no test that reads the JSON, and makes
 * eight parallel pickers twice as slow as eight sequential ones (#252).
 *
 * STRUCTURAL, over the shipped source. `Backend\App\Action`'s constructor takes the backend context
 * — request, response, ACL, url builder, redirect factory, view, messages — so building one to
 * observe a single call would be a test about mocks. What is asserted instead is that the call
 * exists, that it happens before any work, and that the contract it depends on is still written
 * down where an implementer will meet it.
 */
final class SearchTest extends TestCase
{
    public function testTheSessionIsClosedInsideExecute(): void
    {
        self::assertStringContainsString(
            'session->writeClose()',
            $this->body(),
            'Search::execute() no longer closes the admin session. Redis session locking is on, so '
            . 'every picker request holds an exclusive lock for its whole lifetime and concurrent '
            . 'requests from one page serialise. Measured: eight in parallel 1195ms against eight '
            . 'sequentially 559ms.'
        );
    }

    /**
     * Ordering is load-bearing: closing the session after the search has run gives back none of the
     * concurrency, because the lock was held for exactly the part that takes the time.
     */
    public function testTheSessionIsClosedBeforeAnyWork(): void
    {
        $body = $this->body();

        $close = strpos($body, 'session->writeClose()');
        $work = strpos($body, 'registry->has(');

        self::assertIsInt($close);
        self::assertIsInt($work);
        self::assertLessThan(
            $work,
            $close,
            'The session is closed after the controller has started working, so the lock is still '
            . 'held for the slow part and the parallelism is not recovered.'
        );
    }

    /**
     * A source that writes to the session would lose the write, silently, after the close above.
     * The interface is where an implementer in another package meets that rule.
     */
    public function testTheInterfaceStillStatesTheNoSessionWriteRule(): void
    {
        $file = (new \ReflectionClass(SelectionSourceInterface::class))->getFileName();
        self::assertIsString($file);

        self::assertStringContainsString(
            'MUST NOT WRITE TO THE SESSION',
            (string) file_get_contents($file),
            'SelectionSourceInterface no longer states that an implementation must not write to '
            . 'the session, and the endpoint closes it before calling search().'
        );
    }

    /** The body of execute(), so a mention in the class docblock cannot satisfy the assertions. */
    private function body(): string
    {
        $method = new \ReflectionMethod(Search::class, 'execute');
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
