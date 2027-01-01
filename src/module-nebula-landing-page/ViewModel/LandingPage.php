<?php

declare(strict_types=1);

namespace Nebula\LandingPage\ViewModel;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Model\CanonicalUrl;
use Nebula\LandingPage\Model\HubPages;
use Nebula\LandingPage\Model\OgImage;
use Nebula\LandingPage\Model\PageHeading;
use Nebula\LandingPage\Model\Registry\CurrentPage;
use Nebula\LandingPage\Model\StructuredData;

/**
 * Everything the storefront templates need, resolved once.
 *
 * Templates must stay theme neutral (NFT and Hyva both render them), so every decision that could
 * tempt a template into theme-specific logic is made here instead.
 */
class LandingPage implements ArgumentInterface
{
    /** @var ProductInterface[]|null */
    private ?array $products = null;

    /** @var array<int, array{page_id: int, title: string, url_key: string, description: string}>|null */
    private ?array $resolvedHubPages = null;

    /** @var array{page_id: int, title: string, url_key: string}|false|null false once looked up and absent */
    private array|false|null $parentHub = null;

    public function __construct(
        private readonly CurrentPage $currentPage,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly StoreManagerInterface $storeManager,
        private readonly PriceCurrencyInterface $priceCurrency,
        private readonly CanonicalUrl $canonicalUrl,
        private readonly ImageHelper $imageHelper,
        private readonly HubPages $hubPages,
        private readonly PageHeading $pageHeading,
        private readonly StructuredData $structuredData,
        private readonly OgImage $ogImage
    ) {
    }

    public function getPage(): ?LandingPageInterface
    {
        return $this->currentPage->get();
    }

    /**
     * The public heading, never the internal name unless the heading is empty.
     */
    public function getTitle(): string
    {
        $page = $this->getPage();

        return $page === null ? '' : $this->pageHeading->for($page);
    }

    public function getContent(): string
    {
        return (string) ($this->getPage()?->getContent() ?? '');
    }

    public function showsContent(): bool
    {
        $mode = $this->getPage()?->getDisplayMode() ?? LandingPageInterface::DISPLAY_MODE_BOTH;

        return $mode !== LandingPageInterface::DISPLAY_MODE_PRODUCTS;
    }

    public function showsProducts(): bool
    {
        $mode = $this->getPage()?->getDisplayMode() ?? LandingPageInterface::DISPLAY_MODE_BOTH;

        return $mode !== LandingPageInterface::DISPLAY_MODE_CONTENT;
    }

    /**
     * Heading above the listed pages. Empty falls back to a translated default rather than to no
     * heading at all, because the list is a navigation landmark and needs a name.
     */
    public function getHubTitle(): string
    {
        $title = trim((string) ($this->getPage()?->getHubTitle() ?? ''));

        return $title !== '' ? $title : (string) __('Explore these pages');
    }

    /**
     * The landing pages this page lists, empty on a page that lists none.
     *
     * A page is a hub by listing pages, not by a mode flag: the list is an addition to whatever
     * else the page shows, so a hub can carry authored content and products as well.
     *
     * @return array<int, array{page_id: int, title: string, url_key: string, description: string}>
     */
    public function getHubPages(): array
    {
        if ($this->resolvedHubPages !== null) {
            return $this->resolvedHubPages;
        }

        $page = $this->getPage();

        $this->resolvedHubPages = $page === null
            ? []
            : $this->hubPages->forPage($page, (int) $this->storeManager->getStore()->getId());

        return $this->resolvedHubPages;
    }

    /**
     * Storefront URL for a listed page. Built from the base URL and the URL key, which is what the
     * url_rewrite row resolves, so it needs no route lookup.
     */
    public function getPageUrl(string $urlKey): string
    {
        return rtrim($this->storeManager->getStore()->getBaseUrl(), '/') . '/' . ltrim($urlKey, '/');
    }

    /**
     * The listed products, in the order the SKUs were written.
     *
     * A SKU that does not resolve is skipped rather than failing the page: a landing page that
     * 500s because one product was disabled is worse than one that shows the rest.
     *
     * @return ProductInterface[]
     */
    public function getProducts(): array
    {
        if ($this->products !== null) {
            return $this->products;
        }

        $this->products = [];
        $page = $this->getPage();

        if ($page === null || !$this->showsProducts()) {
            return $this->products;
        }

        $storeId = (int) $this->storeManager->getStore()->getId();

        foreach ($this->skus($page) as $sku) {
            try {
                $this->products[] = $this->productRepository->get($sku, false, $storeId);
            } catch (NoSuchEntityException) {
                continue;
            }
        }

        return $this->products;
    }

    /**
     * Formatted final price for a listed product.
     *
     * Rendered here rather than through the core price box, because the price box is assembled
     * from layout the two target themes structure differently. A formatted string renders the
     * same under both.
     */
    public function getFormattedPrice(ProductInterface $product): string
    {
        $amount = $product->getPriceInfo()
            ->getPrice(\Magento\Catalog\Pricing\Price\FinalPrice::PRICE_CODE)
            ->getAmount()
            ->getValue();

        return (string) $this->priceCurrency->format($amount, false);
    }

    /**
     * Listing image for a product, at the same size the category grid uses.
     *
     * Through the core image helper rather than a hand built media URL, so it honours the image
     * role, the configured dimensions and the placeholder for a product with no image. A grid of
     * broken images is worse than a grid of placeholders.
     */
    public function getImageUrl(ProductInterface $product): string
    {
        // The helper wants the concrete model, and the repository hands back the interface it is
        // typed on. Every product the repository returns is that model, so this narrows rather
        // than converts, and a foreign implementation gets the placeholder instead of a fatal.
        if (!$product instanceof \Magento\Catalog\Model\Product) {
            return $this->imageHelper->getDefaultPlaceholderUrl('category_page_grid');
        }

        return $this->imageHelper->init($product, 'category_page_grid')->getUrl();
    }

    /**
     * Canonical URL for this page, or null when the merchant asked for no canonical tag.
     */
    public function getCanonicalUrl(): ?string
    {
        $page = $this->getPage();

        return $page === null ? null : $this->canonicalUrl->for($page);
    }

    /**
     * The hub this page sits under in its breadcrumb, or null when no live hub lists it.
     *
     * @return array{page_id: int, title: string, url_key: string}|null
     */
    public function getParentHub(): ?array
    {
        if ($this->parentHub === null) {
            $page = $this->getPage();
            $this->parentHub = ($page === null
                ? null
                : $this->hubPages->parentOf($page, (int) $this->storeManager->getStore()->getId())) ?? false;
        }

        return $this->parentHub === false ? null : $this->parentHub;
    }

    /**
     * Every hub that lists this page, live or not, in any store view.
     *
     * @return int[]
     */
    public function getListingHubIds(): array
    {
        $page = $this->getPage();

        return $page === null ? [] : $this->hubPages->listingIds($page);
    }

    /**
     * JSON-LD for the page: its breadcrumb, and the products it shows. Empty without a page.
     *
     * The ItemList is built from getProducts(), so under Pro it lists the rule results the shopper
     * sees rather than the hand-picked SKUs, with no Pro code of its own.
     */
    public function getStructuredData(): string
    {
        $page = $this->getPage();
        if ($page === null) {
            return '';
        }

        $title = $this->getTitle();
        $trail = [['name' => (string) __('Home'), 'url' => $this->storeManager->getStore()->getBaseUrl()]];

        $hub = $this->getParentHub();
        if ($hub !== null) {
            $trail[] = ['name' => $hub['title'], 'url' => $this->getPageUrl($hub['url_key'])];
        }
        $trail[] = ['name' => $title, 'url' => $this->canonicalUrl->pageUrl($page)];

        $products = [];
        foreach ($this->getProducts() as $product) {
            $products[] = ['name' => (string) $product->getName(), 'url' => (string) $product->getProductUrl()];
        }

        return $this->structuredData->toJson([
            $this->structuredData->breadcrumbs($trail),
            $this->structuredData->itemList($title, $products),
        ]);
    }

    /**
     * The image shown when the page is shared: the merchant's upload, else the first listed product
     * that has an image of its own. Null when neither exists, because a placeholder as the share
     * image is worse than letting the platform pick.
     */
    public function getShareImageUrl(): ?string
    {
        $uploaded = $this->ogImage->url($this->getPage()?->getOgImage());
        if ($uploaded !== null) {
            return $uploaded;
        }

        foreach ($this->getProducts() as $product) {
            if (!$product instanceof \Magento\Catalog\Model\Product) {
                continue;
            }

            $image = (string) $product->getImage();
            if ($image !== '' && $image !== 'no_selection') {
                return $this->imageHelper->init($product, 'product_base_image')->getUrl();
            }
        }

        return null;
    }

    /**
     * @return string[]
     */
    private function skus(LandingPageInterface $page): array
    {
        $raw = (string) $page->getSkuList();
        if (trim($raw) === '') {
            return [];
        }

        $skus = preg_split('~\R~', $raw) ?: [];
        $skus = array_map('trim', $skus);

        return array_values(array_filter($skus, static fn (string $sku): bool => $sku !== ''));
    }
}
