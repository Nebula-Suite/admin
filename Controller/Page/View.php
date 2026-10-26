<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Controller\Page;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\ForwardFactory;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Result\PageFactory;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\LandingPage\Model\CanonicalUrl;
use Nebula\LandingPage\Model\Hreflang;
use Nebula\LandingPage\Model\PageAvailability;
use Nebula\LandingPage\Model\PageHeading;
use Nebula\LandingPage\Model\Registry\CurrentPage;
use Nebula\LandingPage\Model\WindowRedirect;
use Nebula\LandingPage\ViewModel\LandingPage as LandingPageViewModel;

/**
 * Renders one landing page. Reached through url_rewrite, never by a typed URL.
 *
 * Availability is re-checked here even though a disabled page has no rewrite rows: a page can be
 * disabled or fall out of its campaign window between the rewrite being written and the request
 * arriving, and a cached rewrite must not outlive the page.
 */
class View implements HttpGetActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly PageFactory $pageFactory,
        private readonly ForwardFactory $forwardFactory,
        private readonly LandingPageRepositoryInterface $repository,
        private readonly StoreManagerInterface $storeManager,
        private readonly PageAvailability $availability,
        private readonly CurrentPage $currentPage,
        private readonly CanonicalUrl $canonicalUrl,
        private readonly PageHeading $pageHeading,
        private readonly RedirectFactory $redirectFactory,
        private readonly WindowRedirect $windowRedirect,
        private readonly Hreflang $hreflang,
        private readonly LandingPageViewModel $viewModel
    ) {
    }

    public function execute(): ResultInterface
    {
        $pageId = (int) $this->request->getParam('id');

        if ($pageId <= 0) {
            return $this->notFound();
        }

        try {
            $page = $this->repository->getById($pageId);
        } catch (NoSuchEntityException) {
            return $this->notFound();
        }

        $storeId = (int) $this->storeManager->getStore()->getId();
        if (!$this->availability->isAvailable($page, $storeId)) {
            return $this->outsideWindow($page, $storeId) ?? $this->notFound();
        }

        $this->currentPage->set($page);

        $result = $this->pageFactory->create();
        $this->applyMeta($result, $page);

        return $result;
    }

    private function applyMeta(\Magento\Framework\View\Result\Page $result, LandingPageInterface $page): void
    {
        $config = $result->getConfig();

        $config->getTitle()->set((string) ($page->getMetaTitle() ?: $this->pageHeading->for($page)));
        $config->setMetadata('description', (string) $page->getMetaDescription());
        $config->setMetadata('keywords', (string) $page->getMetaKeywords());
        $config->setRobots($page->getRobots());

        $handle = $result->getLayout()->getUpdate();
        $handle->addHandle('nebula_landing_page_view_id_' . (int) $page->getPageId());

        $layout = (string) $page->getLayout();
        if ($layout !== '') {
            $config->setPageLayout($layout);
        }

        $canonical = $this->canonicalUrl->for($page);
        if ($canonical !== null) {
            $config->addRemotePageAsset($canonical, 'canonical', ['attributes' => ['rel' => 'canonical']]);
        }

        // Named per language: assets are keyed by URL by default, and this view's own alternate
        // shares its URL with the canonical link above.
        foreach ($this->hreflang->for($page) as $language => $url) {
            $config->addRemotePageAsset(
                $url,
                'alternate',
                ['attributes' => ['rel' => 'alternate', 'hreflang' => $language]],
                'hreflang_' . $language
            );
        }

        $this->applySocialMeta($config, $page, $canonical);
    }

    /**
     * Open Graph and Twitter card tags. Metadata rather than page assets: a page asset is a link
     * keyed by URL, and og:url shares the canonical's URL, so it would replace the canonical link.
     *
     * The image comes from the same view model the template renders, so under Pro the fallback is
     * the first product the rule shows, not the first SKU the merchant once typed.
     */
    private function applySocialMeta(
        \Magento\Framework\View\Page\Config $config,
        LandingPageInterface $page,
        ?string $canonical
    ): void {
        $title = (string) ($page->getMetaTitle() ?: $this->pageHeading->for($page));
        $description = trim((string) $page->getMetaDescription());
        $image = $this->viewModel->getShareImageUrl();

        $tags = [
            'og:type' => 'website',
            'og:title' => $title,
            'og:url' => $canonical ?? $this->canonicalUrl->pageUrl($page),
            'og:description' => $description,
            'og:image' => (string) $image,
            'twitter:card' => $image !== null ? 'summary_large_image' : 'summary',
            'twitter:title' => $title,
            'twitter:description' => $description,
            'twitter:image' => (string) $image,
        ];

        foreach ($tags as $name => $content) {
            if ($content !== '') {
                $config->setMetadata($name, $content);
            }
        }
    }

    private function outsideWindow(LandingPageInterface $page, int $storeId): ?ResultInterface
    {
        if (!$this->availability->isOutsideWindow($page, $storeId)) {
            return null;
        }

        $url = $this->windowRedirect->urlFor($page, $storeId);
        if ($url === null) {
            return null;
        }

        return $this->redirectFactory->create()
            ->setUrl($url)
            ->setHttpResponseCode((int) $page->getWindowRedirectType());
    }

    private function notFound(): ResultInterface
    {
        return $this->forwardFactory->create()->forward('noroute');
    }
}
