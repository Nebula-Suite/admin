<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Controller\Adminhtml\Page;

use Magento\Framework\Phrase;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;

class MassDelete extends AbstractMassAction
{
    protected function applyTo(LandingPageInterface $page): void
    {
        $this->repository->delete($page);
    }

    protected function successMessage(int $count): Phrase
    {
        return __('%1 landing page(s) were deleted.', $count);
    }
}
