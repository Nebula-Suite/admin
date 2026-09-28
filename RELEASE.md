# Nebula UI Bridge 1.0.0

Initial release of `nebula/module-ui-bridge`, distributed under the bundled
Nebula Community License v1.0.

The Magento module is rooted here: `registration.php`, `etc/`, `Api/`, `Engine/`,
`Model/`, `Plugin/`, `Renderer/` and `view/`. Composer registers `Nebula_UiBridge`
and loads `Nebula\UiBridge\` from the repository root.

The release tag `1.0.0` points to the single `Nebula 1.0.0 - release` commit.
The Composer registry is `https://composer.qoliber.com/r/nebula`; access requires
a repository token. `nebula/admin:1.0.0` includes this package and its dependencies.

Before publication, validate `composer.json`, run the PHPUnit suite described in
README.md, and verify a fresh Composer installation including Magento module
registration. Source archives exclude tests and design documents through
`.gitattributes` and Composer archive exclusions.

PHP 8.3, 8.4 and 8.5 are supported by the required Nebula/Magento stack.
Converted UI definitions remain request-scoped; unsupported components require
a dedicated converter or a canonical Nebula definition.
