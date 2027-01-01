<?php
/**
 * Nebula - Playwright fixture seed (Nebula admin theme).
 *
 * Creates the admin user the Playwright suite logs in as, plus a CMS page and a
 * simple product so the grid/form specs have real data to exercise. Adapted
 * from the Qoliber_AdvancedOptions e2e seed.
 *
 * Usage (from the Magento install root, with this package symlinked/installed):
 *   php tests/playwright/fixtures/seed.php
 *
 * Idempotent — running it twice is safe.
 */

// Was `__DIR__ . '/../../../app/bootstrap.php'`, which counts levels and so
// assumed the package sits directly under the Magento root. It does not in a
// Composer path-repo checkout, and this fixture could not run there at all.
require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
// A seed script is not an admin request, and the area code it declares decides which plugins run.
//
// This said `adminhtml` until 2026-08-05, which made every adminhtml-scoped plugin apply to it.
// One of them is Nebula_Roles' ProtectProductAttributes, the field-level product ACL: it
// refuses to write price, cost or qty unless the CURRENT admin holds the matching resource. A CLI
// script has no admin session, so Magento's authorization answers false to everything (measured:
// even Magento_Backend::all), all eight protected attributes read as uneditable, and the product
// save below died with `Not enough permissions to edit the product field "price"`. That is the
// guard working correctly on a script that was mis-describing itself.
//
// `crontab` is the area Magento uses for exactly this: server-side work with no request and no
// user behind it. Verified end to end in that area, including the admin-user creation branch.
$om->get(\Magento\Framework\App\State::class)->setAreaCode('crontab');

// Keep these in sync with tests/playwright/.env.playwright
$ADMIN_USER = getenv('ADMIN_USER') ?: 'qoliber';
$ADMIN_PASS = getenv('ADMIN_PASSWORD') ?: 'qoliber123';
$ADMIN_EMAIL = 'nebula-playwright@example.com';

$CEREMONY_ADMIN_USER = getenv('CEREMONY_ADMIN_USER') ?: 'qoliber_ceremony';
$CEREMONY_ADMIN_PASS = getenv('CEREMONY_ADMIN_PASSWORD') ?: $ADMIN_PASS;
$CEREMONY_ADMIN_EMAIL = 'nebula-playwright-ceremony@example.com';

$CMS_IDENTIFIER = 'nebula-playwright-page';
// The exact string frontend-after-import.spec.ts looks for on the storefront. Kept as one
// constant so the fixture and the assertion cannot drift apart the way the page itself did.
$CMS_CONTENT = '<p>Seeded by the Nebula Playwright suite.</p>';
$CMS_TITLE = 'Nebula Playwright Page';

$PRODUCT_SKU = 'nebula-pw-product';
$PRODUCT_NAME = 'Nebula Playwright Product';
$PRODUCT_PRICE = 19.99;

$CUSTOMER_EMAIL = 'nebula-playwright-customer@example.com';
$RESET_EMAIL = 'nebula-playwright-reset@example.test';

/**
 * Create an active super-admin if it is not already there, and make sure it has a role and the
 * password this fixture says it has.
 *
 * Idempotent, because this script is run again against an install that already has everything and
 * must not care. Idempotent is not the same as CONVERGENT, though, and the difference cost an
 * afternoon on 2026-08-14: the "already exists" branch used to return without touching the
 * password, so an account seeded with the fallback `qoliber123` kept it after ADMIN_PASSWORD was
 * set in .env.playwright.local. Re-running the seed reported success and changed nothing. The
 * ceremony spec then failed at its password login with no clue why, and three failed attempts
 * later Magento added a CAPTCHA to the admin login, which read as a completely different fault.
 *
 * So the password is now written every run. This is a throwaway test account on a developer
 * install, named in this file, and "the seed makes the world match the fixture" is the only
 * property that makes a fixture worth running twice.
 */
$ensureAdmin = static function (string $username, string $password, string $email) use ($om): void {
    $admin = $om->get(\Magento\User\Model\UserFactory::class)->create();
    $admin->loadByUsername($username);
    if (!$admin->getId()) {
        $admin->setData([
            'username' => $username,
            'firstname' => 'Nebula',
            'lastname' => 'Playwright',
            'email' => $email,
            'password' => $password,
            'is_active' => 1,
        ]);
        $admin->save();
        echo "Created admin user: {$username}\n";
    } else {
        $admin->setPassword($password);
        $admin->setIsActive(1);
        $admin->save();
        echo "Admin user already exists: {$username} (password reset to the fixture's)\n";
    }

    $roleCollection = $om->get(\Magento\Authorization\Model\ResourceModel\Role\CollectionFactory::class)
        ->create()
        ->setUserFilter((int) $admin->getId(), \Magento\Authorization\Model\UserContextInterface::USER_TYPE_ADMIN);
    if ($roleCollection->getSize() > 0) {
        echo "Admin user {$username} already has a role\n";

        return;
    }

    $adminRole = $om->get(\Magento\Authorization\Model\RoleFactory::class)
        ->create()
        ->load('Administrators', 'role_name');
    if (!$adminRole->getId()) {
        echo "WARNING: Administrators role not found; {$username} has no role\n";

        return;
    }

    $userToSave = $om->get(\Magento\User\Model\UserFactory::class)->create();
    $userToSave->load((int) $admin->getId());
    $userToSave->setRoleId((int) $adminRole->getId());
    $om->get(\Magento\User\Model\ResourceModel\User::class)->save($userToSave);
    echo "Assigned admin user {$username} to Administrators role\n";
};

// --- Admin user
$ensureAdmin($ADMIN_USER, $ADMIN_PASS, $ADMIN_EMAIL);

/*
 * --- A second admin, for the passkey ceremony spec only.
 *
 * That spec signs out and signs back in, which it must: proving a passkey can authenticate means
 * arriving with nothing else. It cannot do that as the shared admin. Magento's default
 * `admin/security/admin_account_sharing = 0` terminates a user's other sessions when that user
 * signs in again, so the ceremony's own login was invalidating the stored super-admin session that
 * every later admin spec reuses. The whole run stayed green when the spec was run alone and went
 * red from that point on when it was not, which is the most misleading shape a test failure has.
 *
 * A second user is the fix rather than turning account sharing on, because account sharing is
 * Magento security behaviour and a test suite should not need it relaxed to pass.
 */
$ensureAdmin($CEREMONY_ADMIN_USER, $CEREMONY_ADMIN_PASS, $CEREMONY_ADMIN_EMAIL);

// --- CMS page (used by the grid + form specs by default)
$pageRepository = $om->get(\Magento\Cms\Api\PageRepositoryInterface::class);
$searchCriteriaBuilder = $om->get(\Magento\Framework\Api\SearchCriteriaBuilder::class);
$criteria = $searchCriteriaBuilder->addFilter('identifier', $CMS_IDENTIFIER)->create();
$existingPages = $pageRepository->getList($criteria)->getItems();
if (empty($existingPages)) {
    $pageFactory = $om->get(\Magento\Cms\Api\Data\PageInterfaceFactory::class);
    $page = $pageFactory->create();
    $page->setIdentifier($CMS_IDENTIFIER)
        ->setTitle($CMS_TITLE)
        ->setIsActive(true)
        ->setContent($CMS_CONTENT)
        ->setPageLayout('1column');
    $pageRepository->save($page);
    echo "Created CMS page: {$CMS_IDENTIFIER}\n";
} else {
    /*
     * RECONCILE, do not just report. This branch used to print "already exists" and stop, which
     * is how the fixture drifted without anyone noticing: by 2026-08-14 this page's content had
     * been replaced with a Nebula CMS content tree — someone had used the fixture page to try the
     * editor — so `frontend-after-import.spec.ts` asserted on text that was no longer there. The
     * seed reported success, the spec reported failure, and re-running the seed changed nothing.
     *
     * A fixture that only creates cannot keep anything deterministic. Anything that edits the page
     * breaks the assertion permanently, and the message says the fixture is fine.
     *
     * Only the fields the specs depend on are restored. `content_heading` is deliberately NOT one
     * of them: admin-sync.spec.ts overwrites it on every run, on purpose, to prove a write reached
     * the database. Resetting it here would fight that spec every time.
     */
    $page = reset($existingPages);
    $drift = [];
    if ($page->getTitle() !== $CMS_TITLE) {
        $drift[] = 'title';
        $page->setTitle($CMS_TITLE);
    }
    if ($page->getContent() !== $CMS_CONTENT) {
        $drift[] = 'content';
        $page->setContent($CMS_CONTENT);
    }
    if (!$page->isActive()) {
        $drift[] = 'is_active';
        $page->setIsActive(true);
    }

    if ($drift !== []) {
        $pageRepository->save($page);
        echo "CMS page restored ({$CMS_IDENTIFIER}): " . implode(', ', $drift) . " had drifted\n";
    } else {
        echo "CMS page already correct: {$CMS_IDENTIFIER}\n";
    }
}

// --- Simple product (so the product grid/form specs have a row to act on)
$productRepository = $om->get(\Magento\Catalog\Api\ProductRepositoryInterface::class);
try {
    $product = $productRepository->get($PRODUCT_SKU, false, null, true);
    echo "Product already exists: sku={$PRODUCT_SKU} id={$product->getId()}\n";
} catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
    $productFactory = $om->get(\Magento\Catalog\Api\Data\ProductInterfaceFactory::class);
    $product = $productFactory->create();
    $product->setSku($PRODUCT_SKU)
        ->setName($PRODUCT_NAME)
        ->setAttributeSetId(4) // Default attribute set
        ->setStatus(\Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED)
        ->setVisibility(\Magento\Catalog\Model\Product\Visibility::VISIBILITY_BOTH)
        ->setTypeId(\Magento\Catalog\Model\Product\Type::TYPE_SIMPLE)
        ->setPrice($PRODUCT_PRICE)
        ->setWebsiteIds([1])
        ->setStockData([
            'use_config_manage_stock' => 1,
            'manage_stock' => 1,
            'is_in_stock' => 1,
            'qty' => 1000,
        ]);
    $product = $productRepository->save($product);
    echo "Created simple product: sku={$PRODUCT_SKU} id={$product->getId()} price={$PRODUCT_PRICE}\n";
}

// --- A customer with a default address, so Create Order has someone to order for and an address
// to bill and ship to.
$customerRepository = $om->get(\Magento\Customer\Api\CustomerRepositoryInterface::class);
try {
    $customer = $customerRepository->get($CUSTOMER_EMAIL, 1);
    echo "Customer already exists: {$CUSTOMER_EMAIL} id={$customer->getId()}\n";
} catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
    $address = $om->get(\Magento\Customer\Api\Data\AddressInterfaceFactory::class)->create()
        ->setFirstname('Nebula')
        ->setLastname('Playwright')
        ->setStreet(['Teststraat 1'])
        ->setCity('Amsterdam')
        ->setPostcode('1011 AA')
        ->setCountryId('NL')
        ->setTelephone('0201234567')
        ->setIsDefaultBilling(true)
        ->setIsDefaultShipping(true);
    $customer = $om->get(\Magento\Customer\Api\Data\CustomerInterfaceFactory::class)->create()
        ->setEmail($CUSTOMER_EMAIL)
        ->setFirstname('Nebula')
        ->setLastname('Playwright')
        ->setWebsiteId(1)
        ->setGroupId(1)
        ->setAddresses([$address]);
    $customer = $customerRepository->save($customer);
    echo "Created customer: {$CUSTOMER_EMAIL} id={$customer->getId()}\n";
}

// A customer of its own for the reset email spec, on a domain no mail server delivers to.
try {
    $customerRepository->get($RESET_EMAIL, 1);
    echo "Customer already exists: {$RESET_EMAIL}\n";
} catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
    $customerRepository->save($om->get(\Magento\Customer\Api\Data\CustomerInterfaceFactory::class)->create()
        ->setEmail($RESET_EMAIL)
        ->setFirstname('Nebula')
        ->setLastname('Reset')
        ->setWebsiteId(1)
        ->setGroupId(1));
    echo "Created customer: {$RESET_EMAIL}\n";
}

/*
 * --- Three images in pub/media/wysiwyg, for the Media Manager.
 *
 * The manager opens on `wysiwyg`, and on a fresh install that folder is empty, so its file grid,
 * its selection controls and its detail panel never render. That is most of the package's markup,
 * and none of it was reachable by a test or by a screenshot until this existed.
 *
 * Generated rather than copied, so the fixture depends on nothing outside this repo: three solid PNGs
 * written by GD, which every Magento install already requires.
 */
$mediaDir = $om->get(\Magento\Framework\Filesystem::class)
    ->getDirectoryWrite(\Magento\Framework\App\Filesystem\DirectoryList::MEDIA);
$wysiwyg = 'wysiwyg';
if (!$mediaDir->isExist($wysiwyg)) {
    $mediaDir->create($wysiwyg);
}

foreach ([
    ['nebula-pw-red.png', [220, 60, 60]],
    ['nebula-pw-blue.png', [60, 90, 220]],
    ['nebula-pw-green.png', [60, 160, 90]],
] as [$name, $rgb]) {
    $relative = $wysiwyg . '/' . $name;
    if ($mediaDir->isExist($relative)) {
        echo "Media image already exists: {$relative}\n";
        continue;
    }

    $image = imagecreatetruecolor(320, 240);
    imagefill($image, 0, 0, imagecolorallocate($image, $rgb[0], $rgb[1], $rgb[2]));
    ob_start();
    imagepng($image);
    $mediaDir->writeFile($relative, (string) ob_get_clean());
    echo "Created media image: {$relative}\n";
}

/*
 * --- A picture that a CMS block shows and that core holds no usage link for.
 *
 * The block is saved before the file has an asset row, so core records nothing, and the file sync
 * afterwards indexes the picture without reading any content.
 */
$usedPicture = $wysiwyg . '/nebula-used/nebula-pw-used.png';
if (!$mediaDir->isExist($usedPicture)) {
    $mediaDir->create(dirname($usedPicture));
    $mediaDir->writeFile($usedPicture, $mediaDir->readFile($wysiwyg . '/nebula-pw-red.png'));
    $block = $om->get(\Magento\Cms\Api\Data\BlockInterfaceFactory::class)->create();
    $block->setIdentifier('nebula-pw-used-picture')
        ->setTitle('Nebula used picture')
        ->setContent('<img src="{{media url=&quot;' . $usedPicture . '&quot;}}" alt="">')
        ->setStores([0])
        ->setIsActive(false);
    $om->get(\Magento\Cms\Api\BlockRepositoryInterface::class)->save($block);
    $om->get(\Magento\MediaGallerySynchronizationApi\Api\SynchronizeFilesInterface::class)->execute([$usedPicture]);
    echo "Created a picture used by a CMS block: {$usedPicture}\n";
}

/*
 * --- Twelve filler CMS pages, so the grid's pagination is reachable.
 *
 * `saved-views.spec.ts` filters the CMS grid on a deliberately broad term and then asserts the
 * FILTERED set spans more than one page, which is the only way to exercise the query round-trip on
 * pagination and sort links. A stock install has four CMS pages matching that term, so at the
 * smallest page size the filtered set was always one page and the test could never reach the
 * assertions it exists for.
 *
 * Titled so they match the broad filter ("e") and NOT the unique one ("Playwright"), which the
 * lifecycle and admin-sync specs both narrow on.
 */
$fillerPrefix = 'PW Filler Record ';
for ($i = 1; $i <= 12; $i++) {
    $identifier = 'nebula-pw-filler-' . $i;
    $criteria = $om->get(\Magento\Framework\Api\SearchCriteriaBuilder::class)
        ->addFilter('identifier', $identifier)
        ->create();
    if ($pageRepository->getList($criteria)->getTotalCount() > 0) {
        continue;
    }

    $filler = $om->get(\Magento\Cms\Api\Data\PageInterfaceFactory::class)->create();
    $filler->setTitle($fillerPrefix . $i)
        ->setIdentifier($identifier)
        ->setIsActive(true)
        ->setPageLayout('1column')
        ->setContent('<p>Pagination filler for the Playwright grid specs.</p>');
    $pageRepository->save($filler);
    echo "Created filler CMS page: {$identifier}\n";
}

/*
 * --- A category with assigned products, for the merchandiser specs.
 *
 * merchandiser.spec.ts drives one category and counts its assignments before and after, so it needs
 * a category that holds enough products to reorder and to fill more than one page (24 by default). A fresh install has none, and the Luma category
 * the spec defaults to (id 8) only exists with sample data. The category and its products are found
 * by key and never recreated, and the id is printed on its own line for the CI workflow to export
 * as MERCH_CATEGORY_ID.
 */
$MERCH_CATEGORY_KEY = 'nebula-pw-merchandising';
$MERCH_PRODUCT_COUNT = 30;

$categoryCollection = $om->create(\Magento\Catalog\Model\ResourceModel\Category\Collection::class)
    ->addAttributeToFilter('url_key', $MERCH_CATEGORY_KEY)
    ->setPageSize(1);
$merchCategory = $categoryCollection->getFirstItem();
if (!$merchCategory->getId()) {
    $rootId = (int) current($om->get(\Magento\Store\Model\StoreManagerInterface::class)->getGroups())->getRootCategoryId();
    $parent = $om->create(\Magento\Catalog\Model\Category::class)->load($rootId);
    $merchCategory = $om->create(\Magento\Catalog\Model\Category::class);
    $merchCategory->setName('Nebula Playwright Merchandising')
        ->setUrlKey($MERCH_CATEGORY_KEY)
        ->setIsActive(true)
        ->setIncludeInMenu(false)
        ->setParentId($rootId)
        ->setPath($parent->getPath())
        ->setStoreId(0);
    $om->get(\Magento\Catalog\Api\CategoryRepositoryInterface::class)->save($merchCategory);
    echo "Created category: {$MERCH_CATEGORY_KEY} id={$merchCategory->getId()}\n";
}

$productIds = [];
for ($i = 1; $i <= $MERCH_PRODUCT_COUNT; $i++) {
    $sku = 'nebula-pw-merch-' . $i;
    try {
        // Store 0: the merchandiser reads the default scope, and a save in the store view would write only there.
        $merchProduct = $productRepository->get($sku, false, 0, true);
    } catch (\Magento\Framework\Exception\NoSuchEntityException $e) {
        $merchProduct = $om->get(\Magento\Catalog\Api\Data\ProductInterfaceFactory::class)->create();
        $merchProduct->setSku($sku)
            ->setName('Nebula Playwright Merch ' . $i)
            ->setAttributeSetId(4)
            ->setStatus(\Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED)
            ->setVisibility(\Magento\Catalog\Model\Product\Visibility::VISIBILITY_BOTH)
            ->setTypeId(\Magento\Catalog\Model\Product\Type::TYPE_SIMPLE)
            ->setPrice(10 + $i)
            ->setWebsiteIds([1])
            ->setStockData(['use_config_manage_stock' => 1, 'manage_stock' => 1, 'is_in_stock' => 1, 'qty' => 1000]);
        $merchProduct = $productRepository->save($merchProduct);
        echo "Created merchandiser product: sku={$sku}\n";
    }
    // Every third product is disabled, so cards on any page carry a status chip for the chips test.
    $wantedStatus = $i % 3 === 0
        ? \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_DISABLED
        : \Magento\Catalog\Model\Product\Attribute\Source\Status::STATUS_ENABLED;
    if ((int) $merchProduct->getStatus() !== $wantedStatus) {
        $merchProduct->setStatus($wantedStatus);
        $merchProduct = $productRepository->save($merchProduct);
        echo "Set status {$wantedStatus} on {$sku}\n";
    }
    $productIds[] = (int) $merchProduct->getId();
}

$categoryLink = $om->get(\Magento\Catalog\Api\CategoryLinkManagementInterface::class);
$resource = $om->get(\Magento\Framework\App\ResourceConnection::class);
$assigned = array_map('intval', $resource->getConnection()->fetchCol(
    'SELECT product_id FROM ' . $resource->getTableName('catalog_category_product') . ' WHERE category_id = ?',
    [(int) $merchCategory->getId()]
));
foreach (array_diff($productIds, $assigned) as $productId) {
    $sku = $productRepository->getById($productId)->getSku();
    $categoryLink->assignProductToCategories($sku, [(int) $merchCategory->getId()]);
    echo "Assigned {$sku} to the merchandiser category\n";
}
// assignProductToCategories() writes position 0 for all of them, and a category whose products tie on
// position has no stable order for the specs to reorder and compare. Running this every time also puts
// the order back after a run that died halfway through a reorder.
$resource->getConnection()->update(
    $resource->getTableName('catalog_category_product'),
    ['position' => new \Magento\Framework\DB\Sql\Expression('product_id')],
    ['category_id = ?' => (int) $merchCategory->getId()]
);
echo 'MERCH_CATEGORY_ID=' . (int) $merchCategory->getId() . "\n";

/*
 * --- Three orders, for the email editor's record mode.
 *
 * Record mode previews a template against a real order, and its picker offers one example of each edge
 * case: a guest checkout, a discount, and several items. A fresh install has no orders, so those specs
 * skipped (and the CI skip gate flagged the ones nobody had allowlisted). The orders are placed through
 * the quote API rather than inserted as rows, so addresses, items and payment exist and a full order
 * template renders. Each is found by its email and never placed twice.
 */
// A cart belongs to the current store, and a CLI script's current store is the admin one.
$om->get(\Magento\Store\Model\StoreManagerInterface::class)->setCurrentStore(1);

$ORDER_SKU_ONE = $PRODUCT_SKU;
$ORDER_SKU_TWO = 'nebula-pw-merch-1';
$ORDER_COUPON = 'NEBULA-PW-10';

$ruleRepository = $om->get(\Magento\SalesRule\Api\RuleRepositoryInterface::class);
$ruleCriteria = $om->get(\Magento\Framework\Api\SearchCriteriaBuilder::class)->addFilter('name', 'Nebula Playwright 10 percent')->create();
if ($ruleRepository->getList($ruleCriteria)->getTotalCount() === 0) {
    $rule = $om->create(\Magento\SalesRule\Model\Rule::class);
    $rule->setName('Nebula Playwright 10 percent')
        ->setIsActive(1)
        ->setWebsiteIds([1])
        ->setCustomerGroupIds([0, 1, 2, 3])
        ->setCouponType(\Magento\SalesRule\Model\Rule::COUPON_TYPE_SPECIFIC)
        ->setCouponCode($ORDER_COUPON)
        ->setSimpleAction('by_percent')
        ->setDiscountAmount(10)
        ->setStopRulesProcessing(0);
    $om->get(\Magento\SalesRule\Model\ResourceModel\Rule::class)->save($rule);
    echo "Created cart rule: {$ORDER_COUPON}\n";
}

$orderRepository = $om->get(\Magento\Sales\Api\OrderRepositoryInterface::class);
$guestCarts = $om->get(\Magento\Quote\Api\GuestCartManagementInterface::class);
$guestItems = $om->get(\Magento\Quote\Api\GuestCartItemRepositoryInterface::class);
$guestShipping = $om->get(\Magento\Checkout\Api\GuestShippingInformationManagementInterface::class);
$guestPayment = $om->get(\Magento\Checkout\Api\GuestPaymentInformationManagementInterface::class);
$guestCoupons = $om->get(\Magento\Quote\Api\GuestCouponManagementInterface::class);
$addressFactory = $om->get(\Magento\Quote\Api\Data\AddressInterfaceFactory::class);
$infoFactory = $om->get(\Magento\Checkout\Api\Data\ShippingInformationInterfaceFactory::class);
$paymentFactory = $om->get(\Magento\Quote\Api\Data\PaymentInterfaceFactory::class);
$itemFactory = $om->get(\Magento\Quote\Api\Data\CartItemInterfaceFactory::class);

/*
 * The indexers run on schedule here and nothing runs the cron, so a product saved a moment ago is not
 * salable yet and the cart refuses it. Rebuilding the stock indexes inside this process does not help,
 * because the objects that decide salability were built before it, so the seed rebuilds them and runs
 * itself once more in a fresh process.
 */
if (getenv('NEBULA_SEED_RERUN') !== '1') {
    $indexers = $om->get(\Magento\Framework\Indexer\IndexerRegistry::class);
    foreach (['cataloginventory_stock', 'inventory', 'catalog_product_price'] as $indexerId) {
        $indexers->get($indexerId)->reindexAll();
    }
    passthru('NEBULA_SEED_RERUN=1 ' . escapeshellarg(PHP_BINARY) . ' -d memory_limit=-1 ' . escapeshellarg(__FILE__), $status);
    exit($status);
}

$placeOrder = static function (string $email, array $skus, ?string $coupon) use (
    $om, $orderRepository, $guestCarts, $guestItems, $guestShipping, $guestPayment, $guestCoupons,
    $addressFactory, $infoFactory, $paymentFactory, $itemFactory
): void {
    $found = $om->get(\Magento\Framework\Api\SearchCriteriaBuilder::class)
        ->addFilter('customer_email', $email)
        ->create();
    if ($orderRepository->getList($found)->getTotalCount() > 0) {
        echo "Order already exists: {$email}\n";

        return;
    }

    $cartId = $guestCarts->createEmptyCart();
    foreach ($skus as $sku) {
        $item = $itemFactory->create();
        $item->setQuoteId($cartId)->setSku($sku)->setQty(1);
        $guestItems->save($item);
    }
    if ($coupon !== null) {
        $guestCoupons->set($cartId, $coupon);
    }
    $address = $addressFactory->create();
    $address->setFirstname('Nebula')->setLastname('Playwright')->setEmail($email)
        ->setStreet(['1 Test Street'])->setCity('Amsterdam')->setPostcode('1011AA')
        ->setCountryId('NL')->setTelephone('0201234567');
    $info = $infoFactory->create();
    $info->setShippingAddress($address)->setBillingAddress($address)
        ->setShippingCarrierCode('flatrate')->setShippingMethodCode('flatrate');
    $guestShipping->saveAddressInformation($cartId, $info);
    $payment = $paymentFactory->create();
    $payment->setMethod('checkmo');
    $orderId = $guestPayment->savePaymentInformationAndPlaceOrder($cartId, $email, $payment, $address);
    echo "Placed order {$orderId} for {$email}\n";
};

$placeOrder('pw-order-guest@example.com', [$ORDER_SKU_ONE], null);
$placeOrder('pw-order-discount@example.com', [$ORDER_SKU_ONE], $ORDER_COUPON);
$placeOrder('pw-order-items@example.com', [$ORDER_SKU_ONE, $ORDER_SKU_TWO], null);

// A newsletter template and a queue built from it, so the queue edit screen has a record to open.
$NEWSLETTER_CODE = 'nebula-pw-newsletter';
$newsletterTemplate = $om->create(\Magento\Newsletter\Model\Template::class)->load($NEWSLETTER_CODE, 'template_code');
if (!$newsletterTemplate->getId()) {
    $newsletterTemplate->setTemplateCode($NEWSLETTER_CODE)
        ->setTemplateSubject('Nebula Playwright newsletter')
        ->setTemplateSenderName('Nebula Playwright')
        ->setTemplateSenderEmail('nebula-playwright@example.com')
        ->setTemplateType(\Magento\Newsletter\Model\Template::TYPE_HTML)
        ->setTemplateText('<p>Seeded newsletter body for the preview test.</p>')
        ->setTemplateStyles('')
        ->save();
}
$newsletterQueue = $om->create(\Magento\Newsletter\Model\Queue::class)->load($newsletterTemplate->getId(), 'template_id');
if (!$newsletterQueue->getId()) {
    $newsletterQueue->setTemplateId($newsletterTemplate->getId())
        ->setNewsletterType(\Magento\Newsletter\Model\Template::TYPE_HTML)
        ->setNewsletterSubject('Nebula Playwright newsletter')
        ->setNewsletterSenderName('Nebula Playwright')
        ->setNewsletterSenderEmail('nebula-playwright@example.com')
        ->setNewsletterText('<p>Seeded newsletter body for the preview test.</p>')
        ->setNewsletterStyles('')
        ->setQueueStatus(\Magento\Newsletter\Model\Queue::STATUS_NEVER)
        ->save();
}
echo 'NEWSLETTER_QUEUE_ID=' . (int) $newsletterQueue->getId() . "\n";
echo 'NEWSLETTER_TEMPLATE_ID=' . (int) $newsletterTemplate->getId() . "\n";

$EMAIL_CODE = 'nebula-pw-email';
$emailTemplate = $om->create(\Magento\Email\Model\BackendTemplate::class)->load($EMAIL_CODE, 'template_code');
if (!$emailTemplate->getId()) {
    $emailTemplate->setTemplateCode($EMAIL_CODE)
        ->setTemplateSubject('Nebula Playwright email')
        ->setTemplateType(\Magento\Email\Model\BackendTemplate::TYPE_HTML)
        ->setTemplateText('<p>Seeded email body for the preview test.</p>')
        ->setTemplateStyles('')
        ->save();
}
echo 'EMAIL_TEMPLATE_ID=' . (int) $emailTemplate->getId() . "\n";

echo "Nebula Playwright seed complete.\n";
