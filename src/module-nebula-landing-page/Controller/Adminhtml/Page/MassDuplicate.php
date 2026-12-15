<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Controller\Adminhtml\Page;

use Magento\Backend\App\Action\Context;
use Magento\Framework\Phrase;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\LandingPage\Model\LandingPageFactory;

class MassDuplicate extends AbstractMassAction
{
    public function __construct(
        Context $context,
        LandingPageRepositoryInterface $repository,
        private readonly LandingPageFactory $factory
    ) {
        parent::__construct($context, $repository);
    }

    /**
     * A copy arrives disabled and with a suffixed URL key, because two enabled pages claiming one
     * slug is a routing conflict the merchant did not ask for. Renaming and enabling it is a
     * deliberate second step.
     */
    protected function applyTo(LandingPageInterface $page): void
    {
        $copy = $this->factory->create();
        $copy->setTitle(sprintf('%s (copy)', (string) $page->getTitle()));
        $copy->setHeading($page->getHeading());
        $copy->setUrlKey(sprintf('%s-copy-%d', (string) $page->getUrlKey(), (int) $page->getPageId()));
        $copy->setIsActive(false);
        $copy->setContent($page->getContent());
        $copy->setLayout((string) $page->getLayout());
        $copy->setDisplayMode($page->getDisplayMode());
        $copy->setSkuList($page->getSkuList());
        $copy->setHubTitle($page->getHubTitle());
        $copy->setHubPageIds($page->getHubPageIds());
        $copy->setRobots($page->getRobots());
        $copy->setCanonicalMode($page->getCanonicalMode());
        $copy->setCanonicalUrl($page->getCanonicalUrl());
        $copy->setMetaTitle($page->getMetaTitle());
        $copy->setMetaDescription($page->getMetaDescription());
        $copy->setMetaKeywords($page->getMetaKeywords());
        $copy->setOgImage($page->getOgImage());
        $copy->setSource($page->getSource());
        $copy->setActiveFrom($page->getActiveFrom());
        $copy->setActiveTo($page->getActiveTo());
        $copy->setStoreIds($page->getStoreIds());

        $this->repository->save($copy);
    }

    protected function successMessage(int $count): Phrase
    {
        return __('%1 landing page(s) were duplicated. Each copy is disabled until you rename it.', $count);
    }
}
