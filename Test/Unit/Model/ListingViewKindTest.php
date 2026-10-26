<?php

declare(strict_types=1);

namespace Nebula\Media\Test\Unit\Model;

use Nebula\Media\Model\ListingView;
use PHPUnit\Framework\TestCase;

class ListingViewKindTest extends TestCase
{
    public function testListingsAreImagesUnlessAskedOtherwise(): void
    {
        $this->assertSame(ListingView::KIND_IMAGE, ListingView::all()->kind);
        $this->assertSame(ListingView::KIND_IMAGE, ListingView::of(1, 12)->kind);
    }

    public function testFileKindIsKept(): void
    {
        $this->assertSame(ListingView::KIND_FILE, ListingView::of(1, 12, '', 'name', 'asc', 'file')->kind);
    }

    public function testAnUnknownKindFallsBackToImages(): void
    {
        $this->assertSame(ListingView::KIND_IMAGE, ListingView::of(1, 12, '', 'name', 'asc', 'x; DROP')->kind);
    }
}
