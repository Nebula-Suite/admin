<?php

declare(strict_types=1);

namespace Nebula\Media\Model;

use Magento\Framework\App\RequestInterface;

/**
 * Which slice of a folder the client is currently looking at.
 *
 * Every mutation (upload, create, delete, rename) rebuilds and returns the listing so the grid
 * can redraw without a second round trip. Until now each of them called `getContents($pathId)`
 * with the defaults, so the response always described page 1 of an unsearched, unpaginated
 * folder. On the free picker that was invisible, because it never sent page, limit or search in
 * the first place. The moment the merged component does, every rename would silently throw the
 * user back to the top of an unfiltered folder.
 *
 * So the view travels with the mutation. Six call sites, one object.
 *
 * `limit = 0` means unpaginated, matching `getContents()`.
 */
class ListingView
{
    /** Sort keys the index can serve. A client string never reaches SQL; it is mapped or dropped. */
    private const SORTS = ['name', 'date', 'size', 'width', 'height'];

    /** Which assets a listing holds: pictures, downloadable files such as PDFs, or both. */
    public const KIND_IMAGE = 'image';
    public const KIND_FILE = 'file';
    public const KIND_ANY = 'any';

    private const KINDS = [self::KIND_IMAGE, self::KIND_FILE, self::KIND_ANY];

    private function __construct(
        public readonly int $page,
        public readonly int $limit,
        public readonly string $search,
        public readonly string $sort,
        public readonly string $direction,
        public readonly string $kind
    ) {
    }

    /**
     * The default view: the whole of page one, unsearched.
     */
    public static function all(): self
    {
        return new self(1, 0, '', 'name', 'asc', self::KIND_IMAGE);
    }

    public static function of(
        int $page,
        int $limit,
        string $search = '',
        string $sort = 'name',
        string $direction = 'asc',
        string $kind = self::KIND_IMAGE
    ): self {
        return new self(
            max(1, $page),
            max(0, $limit),
            trim($search),
            in_array($sort, self::SORTS, true) ? $sort : 'name',
            strtolower($direction) === 'desc' ? 'desc' : 'asc',
            in_array($kind, self::KINDS, true) ? $kind : self::KIND_IMAGE
        );
    }

    /**
     * Read the view the client is on out of the request.
     */
    public static function fromRequest(RequestInterface $request): self
    {
        return self::of(
            (int) $request->getParam('page', 1),
            (int) $request->getParam('limit', 0),
            (string) $request->getParam('search', ''),
            (string) $request->getParam('sort', 'name'),
            (string) $request->getParam('direction', 'asc'),
            (string) $request->getParam('kind', self::KIND_IMAGE)
        );
    }
}
