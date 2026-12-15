<?php
/**
 * Nebula - Playwright fixture that removes the landing pages a create-a-page run saved.
 *
 * Usage (from the Magento install root): php landing-page-created.php <exact title>
 * Prints the number of pages deleted.
 */

declare(strict_types=1);

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\LandingPage\Model\ResourceModel\LandingPage\CollectionFactory;

$title = (string) ($argv[1] ?? '');
if ($title === '') {
    fwrite(STDERR, "usage: landing-page-created.php <exact title>\n");
    exit(2);
}

$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('crontab');

$repository = $om->get(LandingPageRepositoryInterface::class);
$deleted = 0;
foreach ($om->get(CollectionFactory::class)->create()->addFieldToFilter('title', $title) as $page) {
    $repository->deleteById((int) $page->getPageId());
    $deleted++;
}
echo $deleted, "\n";
