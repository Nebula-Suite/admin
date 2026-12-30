<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin\Review;

use Magento\Backend\Model\View\Result\Redirect;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Review\Controller\Adminhtml\Product\NewAction;
use Nebula\Theme\ViewModel\Review\NewReview;

/**
 * Core's New Review page picks its product through RequireJS, which Nebula does not load, so the
 * form never appears. Its address opens the modal on the Reviews grid instead.
 */
class RedirectNewReviewToModal
{
    public function __construct(private readonly RedirectFactory $redirectFactory)
    {
    }

    public function aroundExecute(NewAction $subject, callable $proceed): Redirect
    {
        return $this->redirectFactory->create()->setPath('review/product/index', [NewReview::OPEN_PARAM => 1]);
    }
}
