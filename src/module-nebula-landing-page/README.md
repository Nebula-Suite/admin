# nebula/module-landing-page
![Nebula Admin](https://img.shields.io/badge/Nebula-Admin-0E6B68) ![Free](https://img.shields.io/badge/Edition-Free-1C6B45) ![Included in Pro](https://img.shields.io/badge/Also%20in-Pro-B4560F)

> Read-only mirror of [admin/src/module-nebula-landing-page](https://github.com/Nebula-Suite/admin/tree/main/src/module-nebula-landing-page). Open issues and pull requests there.

Nebula_LandingPage. Part of the Nebula admin theme for Magento Open Source and MageOS.

```sh
composer require nebula/module-landing-page:^1.0
php bin/magento setup:upgrade
```

Each page has an internal name for the admin and a heading for shoppers. Leave the URL key empty and it is generated from the heading by the product URL key rules, and one Save publishes a new page. The URL key is stored per store view, while the form edits one key for all of them.

Admin integrations manage pages over REST at `/V1/nebula/landing-pages` with the `Nebula_LandingPage::manage` ACL. A storefront reads a page with the `nebulaLandingPage` GraphQL query, which needs `magento/module-graph-ql` and returns only pages the store view serves.

Version 1.0.0 is the initial Nebula release. The licence is not decided yet (see [LICENSE.md](LICENSE.md)). Original author and third-party notices are retained.
