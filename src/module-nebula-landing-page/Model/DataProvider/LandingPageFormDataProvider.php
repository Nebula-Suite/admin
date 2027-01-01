<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\DataProvider;

use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Nebula\Component\Api\V1\FormDataProviderInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\LandingPage\Model\CampaignTime;
use Nebula\LandingPage\Model\OgImage;

class LandingPageFormDataProvider implements FormDataProviderInterface
{
    /** Where Save parks the post of a refused save. */
    public const PERSISTOR_KEY = 'nebula_landing_page';

    public function __construct(
        private readonly LandingPageRepositoryInterface $repository,
        private readonly CampaignTime $campaignTime,
        private readonly OgImage $ogImage,
        private readonly DataPersistorInterface $dataPersistor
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
            return $this->withRefusedInput([], 0);
        }

        try {
            $page = $this->repository->getById((int) $entityId);
        } catch (NoSuchEntityException) {
            $this->dataPersistor->clear(self::PERSISTOR_KEY);

            return [];
        }

        $data = [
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

        return $this->withRefusedInput($data, (int) $entityId);
    }

    /**
     * Lays what the author sent in a refused save of this page over the form data, once.
     *
     * Input parked for another page is dropped, so it cannot reach a later form.
     *
     * @param array<string, mixed> $data
     * @param int $pageId 0 for a new page
     * @return array<string, mixed>
     */
    private function withRefusedInput(array $data, int $pageId): array
    {
        $post = $this->dataPersistor->get(self::PERSISTOR_KEY);
        $this->dataPersistor->clear(self::PERSISTOR_KEY);

        if (!is_array($post) || (int) ($post[LandingPageInterface::PAGE_ID] ?? 0) !== $pageId) {
            return $data;
        }

        // An emptied picker or multiselect posts no key.
        $post += ['store_id' => [], LandingPageInterface::HUB_PAGE_IDS => [], LandingPageInterface::SKU_LIST => ''];

        if (is_array($post[LandingPageInterface::SKU_LIST])) {
            $post[LandingPageInterface::SKU_LIST] = implode("\n", $post[LandingPageInterface::SKU_LIST]);
        }

        $dates = [LandingPageInterface::ACTIVE_FROM, LandingPageInterface::ACTIVE_TO];
        foreach ($dates as $key) {
            if (($post[$key] ?? '') === '') {
                continue;
            }
            // Posted in the admin locale's format, which the date field cannot read.
            try {
                $post[$key] = $this->campaignTime->toStoreTime($this->campaignTime->toUtc((string) $post[$key], $key));
            } catch (LocalizedException) {
                unset($post[$key]);
            }
        }

        // The image field cannot take back an upload or a removal, so it shows what is stored.
        unset($post[LandingPageInterface::OG_IMAGE], $post['form_key']);

        return array_merge($data, $post);
    }
}
