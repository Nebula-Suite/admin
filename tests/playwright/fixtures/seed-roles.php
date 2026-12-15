<?php

declare(strict_types=1);

/**
 * Nebula — role-template Playwright fixture.
 *
 * Creates one admin role per shipped template and one user per role, so the
 * suite can assert the boundary each template advertises. A template claiming a
 * Sales Agent cannot issue a credit memo is documentation until something tries
 * it and is refused.
 *
 * The roles are built from Nebula\Roles\Model\TemplateRegistry — the real
 * one, resolved against this installation's live ACL tree. That matters: the
 * tests then assert the templates that actually ship, not a copy of them that
 * can drift. If Magento adds a resource under a granted subtree, the role picks
 * it up here exactly as it would on a merchant's install.
 *
 * Usage, from the Magento root:
 *   NEBULA_DEMO_PASSWORD='…' php tests/playwright/fixtures/seed-roles.php
 *   php tests/playwright/fixtures/teardown-roles.php
 *
 * FOUR RULES, in the order they bite:
 *
 *  1. Refuses outside developer mode. One check, and it removes the entire class
 *     of accident — this script creates admin accounts, and an admin account
 *     created by a script that ran somewhere it should not have is a backdoor.
 *  2. The password comes from the environment and is never a literal in this
 *     file. A file with a working admin password in it is in version control by
 *     definition; the existing seed.php defaults to `qoliber123`, which is fine
 *     for one throwaway account and is exactly the pattern a ten-account script
 *     must not copy.
 *  3. Idempotent: running twice updates rather than duplicates.
 *  4. Has a teardown that actually removes what it made, written at the same
 *     time rather than a week later.
 */

require (require __DIR__ . '/magento-root.php');

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;

$bootstrap = Bootstrap::create(BP, $_SERVER);
$om = $bootstrap->getObjectManager();
$om->get(State::class)->setAreaCode('adminhtml');

// --- Rule 1: developer mode only ---------------------------------------------
$mode = $om->get(State::class)->getMode();
if ($mode !== State::MODE_DEVELOPER) {
    fwrite(STDERR, "REFUSING: this creates admin accounts and only runs in developer mode (mode is \"{$mode}\").\n");
    exit(1);
}

// --- Rule 2: password from the environment, never from this file --------------
$password = getenv('NEBULA_DEMO_PASSWORD') ?: '';
if (strlen($password) < 12) {
    fwrite(STDERR, <<<'MSG'
REFUSING: set NEBULA_DEMO_PASSWORD to at least 12 characters.

It is deliberately not defaulted. These are ten admin accounts; a default would
be a published credential the moment this file is committed. Generate one per
run and pass it to the suite the same way:

  export NEBULA_DEMO_PASSWORD="$(openssl rand -base64 18)"

MSG);
    exit(1);
}

// --- Two-step, when the install enforces it ----------------------------------
// Magento 2.4 requires every administrator to activate a provider, so a freshly
// created user lands on the provider-selection screen and never reaches a route.
// Seeding an already-active Google secret is the same thing the shipped
// `security:tfa:google:set-secret` command does, and it keeps two-step ON rather
// than turning a security control off to make a test pass.
$totpSecret = getenv('NEBULA_DEMO_TOTP_SECRET') ?: '';

if ($totpSecret === '' ) {
    fwrite(STDERR, <<<'MSG'
NOTE: NEBULA_DEMO_TOTP_SECRET is unset, so no provider is activated for these users.

On an install that enforces two-step every demo user will stop at the provider
chooser and the suite will fail on its first sign-in. Seed one and pass the same
value to the suite:

  export NEBULA_DEMO_TOTP_SECRET=$(LC_ALL=C tr -dc 'A-Z2-7' </dev/urandom | head -c 32)


MSG);
}

/** username suffix => template id */
const DEMO_USERS = [
    'developer' => 'developer',
    'owner' => 'store_owner',
    'manager' => 'store_manager',
    'merchandiser' => 'merchandiser',
    'content' => 'content_marketing',
    'sales' => 'sales_agent',
    'supervisor' => 'sales_supervisor',
    'service' => 'customer_service',
    'finance' => 'finance',
    'analyst' => 'analyst',
];

/** Reserved by RFC 2606, so it can never route anywhere real. */
const EMAIL_DOMAIN = '@example.invalid';

/**
 * The resource that guards the two-step screens, and therefore every sign-in on an install that
 * enforces two-step. The templates carry it themselves since #287 — see
 * TemplateRegistry::SIGN_IN_FLOOR. This file only checks, because the check is what would have
 * caught it.
 */
const TFA_RESOURCE = 'Magento_TwoFactorAuth::tfa';

/** @var array<int, string> Templates that would not be able to sign in on this install. */
$cannotSignIn = [];

$registry = $om->get(\Nebula\Roles\Model\TemplateRegistry::class);
$roleFactory = $om->get(\Magento\Authorization\Model\RoleFactory::class);
$rulesFactory = $om->get(\Magento\Authorization\Model\RulesFactory::class);
$userFactory = $om->get(\Magento\User\Model\UserFactory::class);

$made = 0;

foreach (DEMO_USERS as $suffix => $templateId) {
    $template = $registry->get($templateId);

    if ($template === null) {
        fwrite(STDERR, "SKIP: no template \"{$templateId}\" on this installation.\n");
        continue;
    }

    $roleName = 'demo.' . $suffix;
    $username = 'demo.' . $suffix;

    // --- Role (idempotent: load by name, create only if absent) ---------------
    $role = $roleFactory->create();
    $role->load($roleName, 'role_name');

    if (!$role->getId()) {
        $role->setName($roleName)
            ->setPid(0)
            ->setRoleType(\Magento\Authorization\Model\Acl\Role\Group::ROLE_TYPE)
            ->setUserType(\Magento\Authorization\Model\UserContextInterface::USER_TYPE_ADMIN);
        $role->save();
    }

    // Resources are re-applied every run, so a template edit is picked up by
    // re-seeding rather than by remembering to delete the role first.
    //
    // THE TEMPLATE'S GRANTS, VERBATIM. Until #287 this line added
    // `Magento_TwoFactorAuth::tfa` on top, because eight of the ten templates did not carry it and
    // could not sign in at all on an install with two-step on. The templates carry it now, so the
    // fixture seeds what a merchant would get — and a role that cannot sign in fails the suite
    // instead of being quietly repaired by it.
    $grants = $template->getGrants();

    if (!in_array(TFA_RESOURCE, $grants, true) && !in_array('Magento_Backend::all', $grants, true)) {
        $cannotSignIn[] = $templateId;
    }

    $rulesFactory->create()
        ->setRoleId((int) $role->getId())
        ->setResources($grants)
        ->saveRel();

    if ($template->getMissingResources() !== []) {
        printf(
            "  note: %s is missing %d resource(s) on this install: %s\n",
            $templateId,
            count($template->getMissingResources()),
            implode(', ', $template->getMissingResources())
        );
    }

    // --- User ----------------------------------------------------------------
    $user = $userFactory->create();
    $user->loadByUsername($username);

    $user->setData(array_merge($user->getData(), [
        'username' => $username,
        'firstname' => 'Nebula',
        'lastname' => ucfirst($suffix),
        'email' => $username . EMAIL_DOMAIN,
        'password' => $password,
        'password_confirmation' => $password,
        'interface_locale' => 'en_US',
        'is_active' => 1,
    ]));

    // Role set BEFORE the single save. Saving twice — once for the user, once
    // to attach the role — re-runs validateBeforeSave against a model whose
    // password has since been hashed while password_confirmation still holds
    // the plaintext, and Magento rejects it with "Your password confirmation
    // must match your password". One save, no mismatch.
    $user->setRoleId((int) $role->getId());
    $user->save();

    if ($totpSecret !== '') {
        activateGoogleTwoStep($om, (int) $user->getId(), $totpSecret);
    }

    printf("  %-28s role %-18s %3d resources\n", $username, $roleName, count($template->getGrants()));
    $made++;
}

printf("\nSeeded %d demo role(s)/user(s). Remove them with teardown-roles.php.\n", $made);

// Two-step off on this install means no challenge to answer, so a template without the resource
// signs in perfectly well and this says nothing. On an install that enforces it, every template
// named here reaches no route at all — which is #287 coming back.
if ($cannotSignIn !== [] && interface_exists(\Magento\TwoFactorAuth\Api\UserConfigManagerInterface::class)) {
    printf(
        "\nWARNING: %d template(s) do not grant %s: %s.\n"
        . "On an install that enforces two-step those roles are refused the screens that answer it and\n"
        . "reach no route at all. The sign-in spec in role-signin.spec.ts is what fails on this.\n",
        count($cannotSignIn),
        TFA_RESOURCE,
        implode(', ', $cannotSignIn)
    );
}

/**
 * Activates Google two-step for one user with a known secret.
 *
 * Mirrors Magento\TwoFactorAuth\Command\GoogleSecret, which is the shipped seam for
 * this and the reason there is no second implementation of the write here.
 *
 * @param \Magento\Framework\ObjectManagerInterface $om
 * @param int $userId
 * @param string $secret Base32, shared with the suite through NEBULA_DEMO_TOTP_SECRET.
 * @return void
 */
function activateGoogleTwoStep(\Magento\Framework\ObjectManagerInterface $om, int $userId, string $secret): void
{
    if (!interface_exists(\Magento\TwoFactorAuth\Api\UserConfigManagerInterface::class)) {
        return;
    }

    $om->get(\Magento\TwoFactorAuth\Model\Provider\Engine\Google::class)
        ->setSharedSecret($userId, $secret);

    $configManager = $om->get(\Magento\TwoFactorAuth\Api\UserConfigManagerInterface::class);

    $configManager->addProviderConfig(
        $userId,
        \Magento\TwoFactorAuth\Model\Provider\Engine\Google::CODE,
        [\Magento\TwoFactorAuth\Api\UserConfigManagerInterface::ACTIVE_CONFIG_KEY => true]
    );

    // Without a default, Magento challenges with the FIRST enabled provider, which on this
    // install is the passkey one: the user reaches a ceremony no headless browser can answer
    // and lands on tfa/tfa/accessdenied, which reads exactly like a permission failure.
    $configManager->setDefaultProvider(
        $userId,
        \Magento\TwoFactorAuth\Model\Provider\Engine\Google::CODE
    );
}
