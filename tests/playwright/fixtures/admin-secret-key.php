<?php

declare(strict_types=1);

/**
 * Compute admin URL secret keys for a set of routes, given the form key of a signed-in session.
 *
 * WHY THIS EXISTS
 *
 * `admin/security/use_form_key` is 1 on a stock Magento, so every admin URL carries a per-route
 * secret key and a constructed deep link without one is redirected to the Dashboard. The suite
 * addresses the admin by URL in 88 places, so on a realistically configured install it was
 * measuring the Dashboard 88 times, and the README's answer was to ask whoever ran it to turn the
 * setting off — which nobody can do on a customer's install.
 *
 * The browser cannot derive the key: `Backend\Model\Url::getSecretKey()` is
 * `Encryptor::getHash(route . controller . action . formKey)`, which is an HMAC keyed with the
 * install's crypt key. **This script can**, because it runs on the machine that holds it, which
 * the suite already needs to be: `support/admin-routes.ts` reads `etc/adminhtml/menu.xml` out of
 * the same tree to enumerate what to sweep.
 *
 * THE CRYPT KEY NEVER LEAVES PHP. Only the derived per-route keys are printed, which are exactly
 * the values the admin itself puts in every link it renders to the session that asked.
 *
 * Usage, from anywhere:
 *
 *     echo '{"formKey":"…","routes":["cms/page","admin/dashboard"]}' | php admin-secret-key.php
 *
 * Output:
 *
 *     {"keysOn":true,"keys":{"cms/page":"<64 hex>","admin/dashboard":"<64 hex>"}}
 *
 * `keysOn` is this install's `admin/security/use_form_key`, reported so the caller can cross-check
 * it against what the rendered pages actually do rather than trusting either alone.
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Route\ConfigInterface as RouteConfigInterface;
use Magento\Framework\App\State;
use Magento\Framework\Encryption\EncryptorInterface;

$raw = stream_get_contents(STDIN);
$input = json_decode((string) $raw, true);

if (!is_array($input) || !is_string($input['formKey'] ?? null) || !is_array($input['routes'] ?? null)) {
    fwrite(STDERR, "Expected JSON on stdin: {\"formKey\": \"…\", \"routes\": [\"cms/page\", …]}\n");
    exit(1);
}

$formKey = $input['formKey'];

if ($formKey === '') {
    fwrite(STDERR, "The form key is empty. Read it from the page the session rendered "
        . "(input[name=\"form_key\"]), not from a cookie: there are two form_key cookies on the "
        . "host and no way to tell the admin's from the storefront's.\n");
    exit(1);
}

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$om->get(State::class)->setAreaCode('adminhtml');

$encryptor = $om->get(EncryptorInterface::class);
$routeConfig = $om->get(RouteConfigInterface::class);
$keysOn = $om->get(ScopeConfigInterface::class)->isSetFlag('admin/security/use_form_key');

$keys = [];

foreach ($input['routes'] as $route) {
    if (!is_string($route)) {
        continue;
    }

    $parts = array_values(array_filter(explode('/', trim($route, '/')), static fn ($p): bool => $p !== ''));

    // Magento's own defaults (Backend\Model\Url::DEFAULT_CONTROLLER_NAME / DEFAULT_ACTION_NAME).
    // A route addressed as "cms/page" is cms/page/index, and the key covers exactly these three
    // segments — everything after them is an ordinary route parameter and is not hashed.
    $frontName = $parts[0] ?? 'admin';
    $controller = $parts[1] ?? 'index';
    $action = $parts[2] ?? 'index';

    // THE KEY IS HASHED OVER THE ROUTE ID, AND THE URL SHOWS THE FRONT NAME. They differ for the
    // one route every admin URL starts from: `adminhtml` is served at `/admin/`, so the Dashboard
    // is `admin/dashboard/index` in a link and `adminhtmldashboardindex` in the hash. Deriving
    // from what the URL shows produces a valid-looking 64-hex key that is simply wrong, and a
    // wrong key lands on the Dashboard rather than erroring. Caught by the setup's cross-check
    // against a rendered link, which is why that check exists.
    $routeName = $routeConfig->getRouteByFrontName($frontName, 'adminhtml') ?: $frontName;

    // Mirrors Backend\Model\Url::getSecretKey(): the concatenation is the only part reproduced
    // here, and the hashing is Magento's own, so a change to the algorithm cannot drift silently.
    // The caller proves the pair against a key harvested from a rendered link before trusting it.
    $keys[$route] = $encryptor->getHash($routeName . $controller . $action . $formKey);
}

echo json_encode(['keysOn' => $keysOn, 'keys' => $keys], JSON_THROW_ON_ERROR), "\n";
