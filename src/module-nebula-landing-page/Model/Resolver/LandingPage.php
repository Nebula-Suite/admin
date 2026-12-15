<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\Resolver;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Exception\GraphQlNoSuchEntityException;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Framework\Phrase;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\LandingPage\Model\CanonicalUrl;
use Nebula\LandingPage\Model\OgImage;
use Nebula\LandingPage\Model\PageAvailability;
use Nebula\LandingPage\Model\PageHeading;
use Nebula\LandingPage\Model\ResourceModel\LandingPage as LandingPageResource;
use Nebula\LandingPage\Model\StoreUrlKey;

/**
 * The `nebulaLandingPage` query. Answers only for a page the storefront would serve in the
 * requested store view, so a disabled or out of window page reads as not found, as its URL does.
 */
class LandingPage implements ResolverInterface
{
    public function __construct(
        private readonly LandingPageRepositoryInterface $repository,
        private readonly LandingPageResource $resource,
        private readonly PageAvailability $availability,
        private readonly StoreUrlKey $storeUrlKey,
        private readonly PageHeading $pageHeading,
        private readonly CanonicalUrl $canonicalUrl,
        private readonly StoreManagerInterface $storeManager,
        private readonly OgImage $ogImage
    ) {
    }

    /**
     * Resolve the page by id or by the current store view's URL key.
     *
     * @param Field $field
     * @param mixed $context
     * @param ResolveInfo $info
     * @param array<string, mixed>|null $value
     * @param array<string, mixed>|null $args
     * @return array<string, mixed>
     * @throws GraphQlInputException when neither id nor url_key is given
     * @throws GraphQlNoSuchEntityException when the store view does not serve the page
     */
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null): array
    {
        // The GraphQL controller has already made the Store header's store view current.
        $storeId = (int) $this->storeManager->getStore()->getId();
        $page = $this->find($args ?? [], $storeId);

        if ($page === null || !$this->availability->isAvailable($page, $storeId)) {
            throw new GraphQlNoSuchEntityException(new Phrase('The landing page does not exist.'));
        }

        return $this->dataFor($page, $storeId);
    }

    /**
     * The GraphQL fields of a page as the given store view shows it. Shared with the `route` query.
     *
     * @param LandingPageInterface $page
     * @param int $storeId
     * @return array<string, mixed>
     */
    public function dataFor(LandingPageInterface $page, int $storeId): array
    {
        $heading = $this->pageHeading->for($page);

        return [
            'page_id' => $page->getPageId(),
            'heading' => $heading,
            'url_key' => $this->storeUrlKey->for($page, $storeId),
            'content' => $page->getContent(),
            'display_mode' => $page->getDisplayMode(),
            'layout' => $page->getLayout(),
            'skus' => $this->skus($page),
            'hub_page_ids' => $page->getHubPageIds(),
            'meta_title' => $page->getMetaTitle() ?: $heading,
            'meta_description' => $page->getMetaDescription(),
            'meta_keywords' => $page->getMetaKeywords(),
            'robots' => $page->getRobots(),
            'canonical_url' => $this->canonicalUrl->for($page),
            'og_image' => $this->ogImage->url($page->getOgImage()),
            'active_from' => $page->getActiveFrom(),
            'active_to' => $page->getActiveTo(),
            'redirect_code' => 0,
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @param int $storeId
     * @return LandingPageInterface|null
     * @throws GraphQlInputException when neither id nor url_key is given
     */
    private function find(array $args, int $storeId): ?LandingPageInterface
    {
        $pageId = (int) ($args['id'] ?? 0);
        $urlKey = trim((string) ($args['url_key'] ?? ''), " /");

        if ($pageId <= 0 && $urlKey === '') {
            throw new GraphQlInputException(new Phrase('Specify a landing page id or url_key.'));
        }

        if ($pageId <= 0) {
            // Page id 0 excludes nothing, so this is the page answering to the key in this view.
            $pageId = (int) $this->resource->findOtherPageUsingKey($urlKey, $storeId, 0);
        }

        try {
            return $pageId > 0 ? $this->repository->getById($pageId) : null;
        } catch (NoSuchEntityException) {
            return null;
        }
    }

    /**
     * @param LandingPageInterface $page
     * @return string[]
     */
    private function skus(LandingPageInterface $page): array
    {
        $skus = array_map('trim', preg_split('~\R~', (string) $page->getSkuList()) ?: []);

        return array_values(array_filter($skus, static fn (string $sku): bool => $sku !== ''));
    }
}
