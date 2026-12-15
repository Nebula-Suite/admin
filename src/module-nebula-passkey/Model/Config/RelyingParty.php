<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\ScopeInterface;
use Nebula\Passkey\Api\V1\PasskeyRelyingPartyInterface;

/**
 * The WebAuthn relying party this install presents, derived from configuration.
 *
 * Every generator and verifier in this module used to answer "what is our relying-party id?" with
 * its own copy of
 *
 *     preg_replace('/:\d+$/', '', $this->request->getHttpHost())
 *
 * which is the request's `Host` header. That is attacker-influenced input, and it decides two
 * things that are the entire point of a WebAuthn ceremony: the rp id a credential is scoped to,
 * and the origin an assertion is validated against. A verifier that derives its expected origin
 * from the same request it is validating is checking the request against itself.
 *
 * It also silently broke ordinary installs. An admin reached over a port, through a proxy that
 * rewrites Host, or on a second domain would register a credential under one rp id and then fail
 * to assert under another, with no error that says so.
 *
 * The rp id now comes from a configured base URL, which is the same value Magento already trusts
 * to build every link, with an explicit override for installs whose area is served on a different
 * host from the one its base URL names.
 *
 * ONE PER AREA. Subclasses supply the base URL and the config paths. The admin and the storefront
 * are separate relying parties even where they resolve to the same host today, because a customer
 * must not be able to assert a credential into the admin, and an install that later moves its
 * admin to its own domain must not silently invalidate every customer's passkey.
 *
 * A note on scope. `rpId` must be the origin's registrable domain or a parent of it: `example.com`
 * works for an admin on `admin.example.com`, `example.org` does not. The override exists for the
 * former case. It is not a place to widen the credential's scope beyond the domain you control,
 * so it is validated as a suffix of the base URL's host.
 */
abstract class RelyingParty implements PasskeyRelyingPartyInterface
{
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Base URL of the area this relying party covers. Only its host is used.
     */
    abstract protected function getBaseUrl(): string;

    /**
     * Config path of the optional rp id override.
     */
    abstract protected function getIdConfigPath(): string;

    /**
     * Config path of the optional display name.
     */
    abstract protected function getNameConfigPath(): string;

    /**
     * Name shown by the authenticator when nothing is configured.
     */
    abstract protected function getDefaultName(): string;

    /**
     * @inheritDoc
     */
    public function getId(): string
    {
        $baseHost = $this->getBaseHost();
        $configured = trim((string) $this->scopeConfig->getValue(
            $this->getIdConfigPath(),
            ScopeInterface::SCOPE_STORE
        ));

        if ($configured === '') {
            return $baseHost;
        }

        $configured = strtolower($configured);

        // The override may only generalise the base host (admin.example.com -> example.com), never
        // point somewhere else. `$baseHost === $configured` covers the identity case; the suffix
        // test is anchored on a dot so `evil-example.com` cannot pass as a parent of `example.com`.
        if ($baseHost !== $configured && !str_ends_with($baseHost, '.' . $configured)) {
            throw new LocalizedException(
                __(
                    'The configured passkey relying party "%1" is not the host "%2" or a '
                    . 'parent domain of it, so no browser would accept it.',
                    $configured,
                    $baseHost
                )
            );
        }

        return $configured;
    }

    /**
     * @inheritDoc
     */
    public function getName(): string
    {
        $configured = trim((string) $this->scopeConfig->getValue(
            $this->getNameConfigPath(),
            ScopeInterface::SCOPE_STORE
        ));

        return $configured !== '' ? $configured : $this->getDefaultName();
    }

    /**
     * Host of the base URL, lowercased, without port.
     *
     * @throws LocalizedException
     */
    private function getBaseHost(): string
    {
        $baseUrl = $this->getBaseUrl();
        $host = parse_url($baseUrl, PHP_URL_HOST);

        if (!is_string($host) || $host === '') {
            throw new LocalizedException(
                __('Could not determine the passkey relying party from the base URL "%1".', $baseUrl)
            );
        }

        return strtolower($host);
    }
}
