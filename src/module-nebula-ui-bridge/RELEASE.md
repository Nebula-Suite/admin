# Nebula UI Bridge 1.0.1

Relicense release of `nebula/module-ui-bridge` (initial release 1.0.0). It is
distributed under OSL 3.0 and AFL 3.0 (see LICENSE.md). It also carries two log
level fixes: components the bridge cannot convert by design log at debug, once
per cache lifetime.

The Magento module is rooted here: `registration.php`, `etc/`, `Api/`, `Engine/`,
`Model/`, `Plugin/`, `Renderer/` and `view/`. Composer registers `Nebula_UiBridge`
and loads `Nebula\UiBridge\` from the repository root.

The release tag `1.0.1` is created by the owner after this PR merges.
`nebula/admin` only suggests this package.

Before publication, validate `composer.json`, run the PHPUnit suite described in
README.md, and verify a fresh Composer installation including Magento module
registration. Source archives exclude tests and design documents through
`.gitattributes` and Composer archive exclusions.

PHP 8.3, 8.4 and 8.5 are supported by the required Nebula/Magento stack.
Converted UI definitions remain request-scoped; unsupported components require
a dedicated converter or a canonical Nebula definition.
