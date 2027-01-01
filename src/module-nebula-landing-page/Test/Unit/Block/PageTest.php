<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Block;

use Magento\Framework\View\Element\Template\Context;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Block\Page;
use Nebula\LandingPage\Model\Registry\CurrentPage;
use Nebula\LandingPage\ViewModel\LandingPage as LandingPageViewModel;
use PHPUnit\Framework\TestCase;

class PageTest extends TestCase
{
    /**
     * @param int[] $hubPageIds
     * @param int[] $listingHubIds
     * @return string[]
     */
    private function identities(array $hubPageIds, array $listingHubIds): array
    {
        $page = $this->createStub(LandingPageInterface::class);
        $page->method('getPageId')->willReturn(4);
        $page->method('getHubPageIds')->willReturn($hubPageIds);

        $currentPage = $this->createStub(CurrentPage::class);
        $currentPage->method('get')->willReturn($page);

        // Nothing resolves as rendered, which is what an unavailable hub or listed page looks like.
        $viewModel = $this->createStub(LandingPageViewModel::class);
        $viewModel->method('getHubPages')->willReturn([]);
        $viewModel->method('getParentHub')->willReturn(null);
        $viewModel->method('getListingHubIds')->willReturn($listingHubIds);
        $viewModel->method('getProducts')->willReturn([]);

        $block = new Page($this->createStub(Context::class), $currentPage, ['view_model' => $viewModel]);

        return $block->getIdentities();
    }

    public function testAListedPageThatDoesNotRenderStillTagsTheHub(): void
    {
        self::assertSame(['nebula_lp_4', 'nebula_lp_5', 'nebula_lp_6'], $this->identities([5, 6], []));
    }

    public function testAHubThatIsNotLiveStillTagsThePageItLists(): void
    {
        self::assertSame(['nebula_lp_4', 'nebula_lp_2', 'nebula_lp_3'], $this->identities([], [2, 3]));
    }
}
