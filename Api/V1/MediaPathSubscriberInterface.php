<?php

declare(strict_types=1);

namespace Nebula\Media\Api\V1;

/**
 * Notified when the media browser changes or removes a path.
 *
 * Several packages key rows on a media-relative path: Nebula Pro stores focal points on
 * `nebula_image_focal_point.path` and edit history on `nebula_image_edit_history.original_path`.
 * Free's rename endpoints move the file and nothing tells them, so those rows point at a file
 * that no longer exists. They go stale today, silently, and a folder rename takes out every row
 * beneath it at once.
 *
 * Deliberately batch oriented. A subscriber is called **once per operation** with every affected
 * path, not once per file: a folder rename over a few thousand assets must not become a few
 * thousand invocations and a few thousand single-row UPDATEs inside one request.
 *
 * A DI pool rather than an `events.xml` dispatch, matching how the estate registers its other
 * providers. An event with exactly one subscriber that lives in another repository is
 * unverifiable from either side; a pool validates its members at construction and fails loudly
 * when one does not implement this.
 *
 * ORDERING AND FAILURE. The bytes move first, then subscribers run. A subscriber that throws
 * must not fail the request: the bytes are already moved, and failing does not un-move them.
 * {@see \Nebula\Media\Model\MediaPathSubscriberPool} logs it and lets the operation
 * report the success that actually happened.
 *
 * @api
 */
interface MediaPathSubscriberInterface
{
    /**
     * Stable machine code, used to name the offender in a log line or an error.
     */
    public function getCode(): string;

    /**
     * One or more **files** moved. Media-relative, no leading slash.
     *
     * @param array<int, array{from: string, to: string}> $moves
     */
    public function onMoved(array $moves): void;

    /**
     * A **directory** moved, with everything beneath it.
     *
     * Deliberately not expressed as a list of file moves. Enumerating a renamed folder means
     * walking it recursively inside the request, which is unbounded (a `catalog` subtree is
     * six figures), and then handing a subscriber a hundred thousand pairs so it can issue a
     * hundred thousand UPDATEs. What every subscriber actually wants from a folder rename is a
     * prefix update, so that is what the contract gives it.
     *
     * The implementer's job is to update any row whose path is `$from` or begins with
     * `$from . '/'`. Both paths are directories, with no trailing slash.
     */
    public function onDirectoryMoved(string $from, string $to): void;

    /**
     * One or more **files** were deleted. Media-relative, no leading slash.
     *
     * @param string[] $paths
     */
    public function onDeleted(array $paths): void;

    /**
     * A **directory** was deleted, with everything beneath it. Same prefix contract as
     * {@see onDirectoryMoved()}, and for the same reason.
     */
    public function onDirectoryDeleted(string $path): void;
}
