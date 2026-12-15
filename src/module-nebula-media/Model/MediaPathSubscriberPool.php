<?php

declare(strict_types=1);

namespace Nebula\Media\Model;

use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Nebula\Media\Api\V1\MediaPathSubscriberInterface;
use Throwable;

/**
 * The registry of path subscribers, filled through `di.xml`.
 *
 * Same shape as {@see MediaCapabilityPool} and, behind it,
 * {@see \Nebula\Merchandiser\Model\Strategy\StrategyPool}.
 *
 * WHY A SUBSCRIBER FAILURE IS NOT AN OPERATION FAILURE. Subscribers run after the bytes have
 * already moved. Letting one throw out of here would report a failed rename for a rename that
 * succeeded, and the user's obvious next move is to try again, on a file that is no longer at
 * the old path. So a throwing subscriber is logged with its code and the operation reports the
 * truth. That does leave the subscriber's own rows stale, which is a real cost and the reason
 * the log line names the code rather than being generic: the next phase adds a journal and a
 * `nebula:media:reconcile-paths` replay, and the log is what tells anyone it is needed before
 * that exists.
 */
class MediaPathSubscriberPool
{
    /** @var array<string, MediaPathSubscriberInterface> */
    private array $subscribers = [];

    /**
     * @param array<string, MediaPathSubscriberInterface> $subscribers
     * @throws LocalizedException
     */
    public function __construct(
        private readonly LoggerInterface $logger,
        array $subscribers = []
    ) {
        foreach ($subscribers as $key => $subscriber) {
            if (!$subscriber instanceof MediaPathSubscriberInterface) {
                throw new LocalizedException(
                    __('Media path subscriber "%1" does not implement MediaPathSubscriberInterface.', (string) $key)
                );
            }

            $this->subscribers[$subscriber->getCode()] = $subscriber;
        }
    }

    /**
     * One or more paths moved. Called once per operation, never once per file.
     *
     * @param array<int, array{from: string, to: string}> $moves
     */
    public function moved(array $moves): void
    {
        if ($moves === [] || $this->subscribers === []) {
            return;
        }

        foreach ($this->subscribers as $code => $subscriber) {
            try {
                $subscriber->onMoved($moves);
            } catch (Throwable $exception) {
                $this->report($code, 'onMoved', count($moves), $exception);
            }
        }
    }

    /**
     * One or more files were deleted. Called once per operation.
     *
     * @param string[] $paths
     */
    public function deleted(array $paths): void
    {
        if ($paths === [] || $this->subscribers === []) {
            return;
        }

        foreach ($this->subscribers as $code => $subscriber) {
            try {
                $subscriber->onDeleted($paths);
            } catch (Throwable $exception) {
                $this->report($code, 'onDeleted', count($paths), $exception);
            }
        }
    }

    /**
     * A directory moved, with everything beneath it.
     */
    public function directoryMoved(string $from, string $to): void
    {
        foreach ($this->subscribers as $code => $subscriber) {
            try {
                $subscriber->onDirectoryMoved($from, $to);
            } catch (Throwable $exception) {
                $this->report($code, 'onDirectoryMoved', 1, $exception);
            }
        }
    }

    /**
     * A directory was deleted, with everything beneath it.
     */
    public function directoryDeleted(string $path): void
    {
        foreach ($this->subscribers as $code => $subscriber) {
            try {
                $subscriber->onDirectoryDeleted($path);
            } catch (Throwable $exception) {
                $this->report($code, 'onDirectoryDeleted', 1, $exception);
            }
        }
    }

    private function report(string $code, string $method, int $count, Throwable $exception): void
    {
        $this->logger->error(
            sprintf(
                'Nebula media path subscriber "%s" failed in %s() for %d path(s); '
                . 'its records for those paths are now stale. %s',
                $code,
                $method,
                $count,
                $exception->getMessage()
            ),
            ['exception' => $exception]
        );
    }
}
