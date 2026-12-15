<?php

declare(strict_types=1);

/**
 * Nebula - landing pages outside their campaign window, for landing-page-window.spec.ts.
 *
 * Usage, from anywhere:
 *
 *   php tests/playwright/fixtures/landing-page-window.php create   (prints JSON)
 *   php tests/playwright/fixtures/landing-page-window.php delete <page_id>...
 *
 * create saves three pages in the default store view through the repository, so the url_rewrite
 * rows are written the way an admin save writes them: one that ended yesterday and redirects 302 to
 * a CMS page, one that opens tomorrow and redirects 301 there, and one that ended with no redirect.
 * The target is an active CMS page other than the home page, because the home page answers on the
 * base URL and would hide a wrong Location behind a correct one.
 *
 * NEBULA_LP_WINDOW_STORE names another store view by code, for an install whose default store view
 * answers on a host that redirects elsewhere. Each page is printed with its full storefront URL.
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Cms\Model\ResourceModel\Page\CollectionFactory as CmsPageCollectionFactory;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\LandingPage\Model\LandingPageFactory;

[, $mode] = $argv + [null, ''];
if (!in_array($mode, ['create', 'delete'], true)) {
    fwrite(STDERR, "usage: landing-page-window.php create | delete <page_id>...\n");
    exit(2);
}

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$om->get(State::class)->setAreaCode('crontab');

$repository = $om->get(LandingPageRepositoryInterface::class);

if ($mode === 'delete') {
    foreach (array_slice($argv, 2) as $pageId) {
        try {
            $repository->deleteById((int) $pageId);
        } catch (NoSuchEntityException) {
            continue;
        }
    }
    exit(0);
}

$storeManager = $om->get(StoreManagerInterface::class);
$storeCode = (string) getenv('NEBULA_LP_WINDOW_STORE');
$store = $storeCode !== '' ? $storeManager->getStore($storeCode) : $storeManager->getDefaultStoreView();
$storeId = (int) $store->getId();
$baseUrl = $store->getBaseUrl(UrlInterface::URL_TYPE_LINK);

$target = $om->get(CmsPageCollectionFactory::class)->create()
    ->addFieldToFilter('is_active', 1)
    ->addFieldToFilter('identifier', ['nin' => ['home', 'no-route']])
    ->addStoreFilter($storeId)
    ->setPageSize(1)
    ->getFirstItem();
if (!$target->getId()) {
    fwrite(STDERR, "No active CMS page besides home and no-route in store {$storeId} to redirect to.\n");
    exit(1);
}

$utc = new DateTimeZone('UTC');
$yesterday = (new DateTime('-1 day', $utc))->format('Y-m-d H:i:s');
$tomorrow = (new DateTime('+1 day', $utc))->format('Y-m-d H:i:s');
$suffix = bin2hex(random_bytes(3));

$pages = [];
foreach ([
    'ended' => [null, $yesterday, 302],
    'upcoming' => [$tomorrow, null, 301],
    'ended_plain' => [null, $yesterday, null],
] as $name => [$from, $to, $type]) {
    $page = $om->get(LandingPageFactory::class)->create();
    $page->setTitle('Playwright window ' . $name)
        ->setUrlKey('playwright-window-' . str_replace('_', '-', $name) . '-' . $suffix)
        ->setIsActive(true)
        ->setActiveFrom($from)
        ->setActiveTo($to)
        ->setWindowRedirectType($type)
        ->setWindowRedirectTarget($type === null ? null : 'cms_page:' . (int) $target->getId())
        ->setStoreIds([$storeId]);
    $repository->save($page);
    $pages[$name] = ['id' => (int) $page->getPageId(), 'url' => $baseUrl . $page->getUrlKey()];
}

echo json_encode(['pages' => $pages, 'target' => $baseUrl . $target->getIdentifier()]), "\n";
