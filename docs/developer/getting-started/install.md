---
title: "Install"
description: "Nebula ships as one Composer metapackage, nebula/admin."
template: task
edition: free
related:
  - /admin/developer/getting-started/requirements/
  - /admin/developer/getting-started/what-changes/
  - /admin/developer/getting-started/two-step-verification/
  - /admin/developer/getting-started/troubleshooting/
---

Nebula ships as one Composer metapackage, `nebula/admin`. It installs nothing itself. It requires 25 modules and the adminhtml theme, and Composer installs each from its own package.

The theme switcher is not included. If you want it, run `composer require nebula/module-theme-switcher`.

<div class="cards">
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#1-add-the-packages">Add the packages</a></h3>
<p class="card-body">Composer path repositories.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#2-run-the-setup">Run the setup</a></h3>
<p class="card-body">By deploy mode.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#3-index-the-media-library">Index the media</a></h3>
<p class="card-body">One command.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#4-compile-the-definitions-production-mode">Compile definitions</a></h3>
<p class="card-body">Production mode only.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#5-check-the-install">Check the install</a></h3>
<p class="card-body">Doctor and lint.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#6-sign-in">Sign in</a></h3>
<p class="card-body">First login and two-step.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#the-theme-applies-itself">The theme applies itself</a></h3>
<p class="card-body">Nothing to select.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
<article class="card">
<h3 class="card-title"><a class="stretched-link" href="#developer-mode-notes">Developer mode notes</a></h3>
<p class="card-body">No Node step.</p>
<p class="card-meta"><span class="card-arrow" aria-hidden="true">→</span></p>
</article>
</div>

## Before you start

* A Magento or Mage-OS install that meets the [Requirements](/admin/developer/getting-started/requirements/).
* Shell access to the Magento root, with Composer 2 and Git.
* Access to the Nebula-Suite/admin repository.
* A database backup, when you install on a store that already holds data. [What changes on install](/admin/developer/getting-started/what-changes/) lists what setup writes.

## 1. Add the packages

Install from a clone of the Nebula-Suite/admin repository with Composer path repositories. Every package lives in its own directory under `src/`. This repository is the only install source. Multiblog is a separate product and is not installed by this metapackage.

```bash
git clone git@github.com:Nebula-Suite/admin.git ~/nebula-admin
cd /path/to/magento
composer config repositories.nebula-admin path ~/nebula-admin
composer config repositories.nebula-packages path "~/nebula-admin/src/*"
composer require nebula/admin:^1.4
```

Every package manifest declares its version, so `^1.4` resolves from these paths without a tag. Keep `minimum-stability: stable`. Path repositories symlink the clone, so edits are live on the next request. Do not use them for a production release install.

### Optional UI Bridge

`nebula/admin` installs and works without UI Bridge. Add `nebula/module-ui-bridge` only when you want third-party Magento UI Components converted automatically (see [UI Bridge](/admin/developer/ui-bridge/)). It is a private package that Composer cannot resolve from Packagist, so it needs the authenticated Composer repository from your licence (for example `composer.qoliber.com`):

<details>
<summary>Show the UI Bridge commands</summary>

```bash
composer config repositories.nebula-ui-bridge composer <repository-url>
composer config --global --auth bearer.<repository-host> <token>
composer require nebula/module-ui-bridge:^1.0
```

</details>

`--global --auth` writes to Composer's own `auth.json` in your home directory. Keep tokens out of the project's `composer.json` and out of version control. In CI, set the `COMPOSER_AUTH` environment variable from a secret instead.

Run `composer diagnose` or `composer require` with `-vvv` if resolution still fails. A 404 or "authentication required" for `module-nebula-ui-bridge` means the token or account lacks access, not that the package is missing.

### Development from clones

Clone the Admin source repository (Nebula-Suite/admin). The optional bridge is in the same clone, at `src/module-nebula-ui-bridge`. Configure the module, theme and metapackage path repositories (and the UI Bridge one, when cloned) in the Magento project's **root** `composer.json`. Give each published path package an explicit `options.versions` entry of `1.0.0`; this is a local development override, not a published tag. Generate the complete repository configuration from the checked release inventory:

<details>
<summary>Show the path repository command</summary>

```bash
python3 /srv/nebula-admin/dev-tools/path-repositories.py
```

</details>

Add `--ui-bridge /srv/nebula-admin/src/module-nebula-ui-bridge` to include the bridge.

Merge the printed entries into your Magento root's `repositories`, ahead of remote sources, then run `composer require nebula/admin:^1.4`. The generated entries exclude the CRUD fixture. Path repositories symlink by default, so edits in the clones are live on the next request.

A versionless clone normally resolves to a development branch. Setting only `minimum-stability: dev` does not make `dev-main` satisfy a `^1.0` dependency; the explicit path version mappings are required. Never use these overrides in a production release installation.

## 2. Run the setup

The commands differ by mode. Run the block for the mode the store is in.

### Developer or default mode

```bash
bin/magento setup:upgrade
```

Do not run `setup:static-content:deploy` here. Static files are generated on demand, and a deployed copy shadows every later edit until you clear `pub/static`. `setup:di:compile` is not needed either, because the compiled definition manifest is read only in production mode, as step 4 explains.

### Production mode

```bash
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento nebula:compile
bin/magento setup:static-content:deploy -f
bin/magento cache:flush
```

The deploy walks the theme's whole `web/` tree, including the build tooling under `web/node_modules`. Nebula ships `dev/js/minify_exclude/nebula_node_modules` and `dev/css/minify_exclude/nebula_node_modules` set to `/node_modules/` so that those files are skipped. If your pipeline resets `dev/*` configuration, the deploy fails with a JShrink "Unclosed string" error. The full deploy order is on [Caching and production mode](/admin/developer/operations/caching-and-production/).

### What setup:upgrade does

`setup:upgrade` creates the tables Nebula needs for saved grid views, the media index, the email builder, merchandiser preferences, passkeys and landing pages, and runs two data patches. One selects Nebula's Quill editor as the WYSIWYG editor and turns off Adobe's Page Builder. The other adds the `nebula_must_change_password` customer attribute, which marks a password an administrator set as temporary. The full list of side effects is on [What changes on install](/admin/developer/getting-started/what-changes/).

## 3. Index the media library

```bash
bin/magento nebula:media:index
```

The media browser reads an index of the files under `pub/media`, and nothing builds it until this command runs. Without it the library opens empty. Run it once after install and again after copying files into `pub/media` outside the admin.

## 4. Compile the definitions (production mode)

In production mode, the definition engine reads a compiled manifest at `generated/nebula/definitions.php`. Without it the admin no longer throws, the resolver warns once per definition and falls back to the cached live path, but that is a safety net, not a deploy plan: `setup:di:compile` does not write the manifest (the plugin earlier releases had on that command could never fire and has been removed), so the production block in step 2 runs `nebula:compile` explicitly. Run it again after enabling or disabling a module that ships definitions, or after editing a definition:

```bash
bin/magento nebula:compile
```

In developer and default mode the manifest is not read. Details on [Caching and production mode](/admin/developer/operations/caching-and-production/).

## 5. Check the install

```bash
bin/magento nebula:doctor
bin/magento nebula:lint
```

`nebula:doctor` prints a health report: how many Nebula modules and definitions are installed, whether the `nebula_definitions` cache type is enabled, and which storefront companion packages are missing and what they would add. `nebula:lint` validates every JSON definition on the install against its schema.

## 6. Sign in

A new install saves Magento's forced two-factor provider list, `twofactorauth/general/force_providers`, as `google,nebula_passkey`. It does so only when the store has no administrators and no saved value for the path, so there is nothing to set before the first sign-in.

Open `/admin` as usual. The login screen is Nebula's, with a **Sign in with Passkey** button for later. After the password the dashboard opens, with a banner that counts down the setup grace period (24 hours by default) and a **Set up now** link that opens the passkey and Google Authenticator enrolment. Which providers to force, and why, is on [Two-step verification setup](/admin/developer/getting-started/two-step-verification/). What the administrator sees is on [First sign-in and two-step verification](/admin/user/getting-started/first-sign-in/).

![The Nebula login screen](../images/getting-started/login.png)

## The theme applies itself

There is no theme to select under Content › Design › Configuration. A plugin on Magento's design model forces `Nebula/backend` as the adminhtml theme on every admin request. To go back to the stock admin without uninstalling, use the theme switcher described on [Upgrade, opt out, remove](/admin/developer/getting-started/upgrade-and-opt-out/).

## Developer mode notes

The compiled CSS and JavaScript bundles are committed under `src/theme-adminhtml-nebula/web/{css,js}/dist`, so a plain install needs no Node step. In developer mode static files are generated on demand and no `setup:static-content:deploy` is needed. Rebuild the bundles only after editing the theme's TypeScript or Tailwind sources; see [CSS and JavaScript in your module](/admin/developer/extending/css-and-js/).
