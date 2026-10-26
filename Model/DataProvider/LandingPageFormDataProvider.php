<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\DataProvider;

use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\Component\Api\V1\FormDataProviderInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\LandingPage\Model\CampaignTime;
use Nebula\LandingPage\Model\OgImage;

class LandingPageFormDataProvider implements FormDataProviderInterface
{
    public function __construct(
        private readonly LandingPageRepositoryInterface $repository,
        private readonly CampaignTime $campaignTime,
        private readonly OgImage $ogImage
    ) {
    }

    /**
     * Fields are listed rather than dumped from the model, so a column added to the table later
     * cannot appear in the form by accident. The store multiselect posts and reads as store_id,
     * while the entity carries a list, and the mapping lives here so neither side knows about
     * the other.
     *
     * Per view URL keys go out only where a view has its own, so a view that follows the default
     * shows an empty input and keeps following it on the next save.
     *
     * The heading goes out as stored. An empty one is a deliberate "use the internal name", and
     * prefilling it with the title would save the title as the heading on the next resave.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $entityId = $params['entityId'] ?? null;
        if ($entityId === null) {
            return [];
        }

        try {
            $page = $this->repository->getById((int) $entityId);
        } catch (NoSuchEntityException) {
            return [];
        }

        return [
            LandingPageInterface::PAGE_ID => $page->getPageId(),
            LandingPageInterface::TITLE => $page->getTitle(),
            LandingPageInterface::HEADING => (string) $page->getHeading(),
            LandingPageInterface::URL_KEY => $page->getUrlKey(),
            LandingPageInterface::IS_ACTIVE => $page->getIsActive() ? 1 : 0,
            LandingPageInterface::CONTENT => $page->getContent(),
            LandingPageInterface::LAYOUT => $page->getLayout(),
            LandingPageInterface::DISPLAY_MODE => $page->getDisplayMode(),
            LandingPageInterface::SKU_LIST => $page->getSkuList(),
            LandingPageInterface::HUB_TITLE => $page->getHubTitle(),
            LandingPageInterface::HUB_PAGE_IDS => $page->getHubPageIds(),
            LandingPageInterface::ROBOTS => $page->getRobots(),
            LandingPageInterface::CANONICAL_MODE => $page->getCanonicalMode(),
            LandingPageInterface::CANONICAL_URL => $page->getCanonicalUrl(),
            LandingPageInterface::META_TITLE => $page->getMetaTitle(),
            LandingPageInterface::META_DESCRIPTION => $page->getMetaDescription(),
            LandingPageInterface::META_KEYWORDS => $page->getMetaKeywords(),
            LandingPageInterface::OG_IMAGE => $this->ogImage->formValue($page->getOgImage()),
            LandingPageInterface::ACTIVE_FROM => $this->campaignTime->toStoreTime($page->getActiveFrom()),
            LandingPageInterface::ACTIVE_TO => $this->campaignTime->toStoreTime($page->getActiveTo()),
            LandingPageInterface::WINDOW_REDIRECT_TYPE => (string) $page->getWindowRedirectType(),
            LandingPageInterface::WINDOW_REDIRECT_TARGET => $page->getWindowRedirectTarget(),
            'store_id' => $page->getStoreIds(),
            LandingPageInterface::STORE_URL_KEYS => array_filter(
                $page->storeUrlKeyMap(),
                static fn (string $urlKey): bool => $urlKey !== $page->getUrlKey()
            ),
        ];
    }
}
