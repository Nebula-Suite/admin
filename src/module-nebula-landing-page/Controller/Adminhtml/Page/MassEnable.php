<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Controller\Adminhtml\Page;

use Magento\Framework\Phrase;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;

class MassEnable extends AbstractMassAction
{
    protected function applyTo(LandingPageInterface $page): void
    {
        $page->setIsActive(true);
        $this->repository->save($page);
    }

    protected function successMessage(int $count): Phrase
    {
        return __('%1 landing page(s) were enabled.', $count);
    }
}
