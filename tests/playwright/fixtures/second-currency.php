<?php

declare(strict_types=1);

/**
 * Nebula - a second allowed currency for store-settings-buttons.spec.ts. Currency Rates has nothing to
 * fill in on a shop with one currency.
 *
 * Usage, from anywhere:
 *
 *   php tests/playwright/fixtures/second-currency.php setup              (prints the setting it replaced,
 *                                                                         or nothing if there were two)
 *   php tests/playwright/fixtures/second-currency.php teardown <setting>
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;

const ALLOWED = 'currency/options/allow';

[, $mode, $argument] = $argv + [null, '', ''];
if ($mode !== 'setup' && ($mode !== 'teardown' || $argument === '')) {
    fwrite(STDERR, "usage: second-currency.php setup | teardown <setting>\n");
    exit(2);
}

$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$value = $argument;

if ($mode === 'setup') {
    $allowed = (string) $om->get(ScopeConfigInterface::class)->getValue(ALLOWED);
    if (str_contains($allowed, ',')) {
        exit(0);
    }
    // Magento installs with rates between these two.
    $value = $allowed . ',' . ($allowed === 'EUR' ? 'USD' : 'EUR');
    echo $allowed . "\n";
}

$om->get(WriterInterface::class)->save(ALLOWED, $value);
$om->get(ConfigCache::class)->clean();
