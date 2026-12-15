<?php

declare(strict_types=1);

/**
 * Nebula — behavioural proof that admin URL secret keys are back on.
 *
 * WHY A SECOND PROOF EXISTS. `config:show` reads the stored row. It does not say whether the
 * install is behaving that way: a restored value the config cache has not picked up leaves the
 * admin exactly as the suite left it, unsigned, while the row reads 1 and the cleanup looks done.
 * The failure that costs somebody is the second state, and only asking the code that consumes the
 * setting can tell them apart.
 *
 * So this builds a real admin URL through the real URL builder and reports whether it came back
 * signed. READ ONLY: no writes, no config, no browser.
 *
 * Usage, from anywhere:
 *
 *   php tests/playwright/fixtures/probe-secret-key.php
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$om->get(State::class)->setAreaCode('adminhtml');
$om->configure(
    $om->get(\Magento\Framework\ObjectManager\ConfigLoaderInterface::class)->load('adminhtml')
);

$url = $om->get(\Magento\Backend\Model\UrlInterface::class)->getUrl('catalog/product/index');
$signed = str_contains($url, '/key/');

printf(
    "secret keys are %s: the URL builder returned %s\n",
    $signed ? 'ON' : 'OFF',
    $signed ? 'a signed admin URL' : 'an unsigned admin URL'
);

exit($signed ? 0 : 1);
