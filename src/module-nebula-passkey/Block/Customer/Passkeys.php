<?php

declare(strict_types=1);

namespace Nebula\Passkey\Block\Customer;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Nebula\Passkey\Api\V1\CustomerCredentialRepositoryInterface;

/**
 * The customer's own list of registered authenticators.
 */
class Passkeys extends Template
{
    public function __construct(
        Context $context,
        private readonly CustomerCredentialRepositoryInterface $credentialRepository,
        private readonly CustomerSession $customerSession,
        private readonly FormKey $passkeyFormKey,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Never cached. The block lists one customer's credentials, so a full page cache hit would
     * serve them to the next visitor. Magento's FPC keys on the URL, not the session, and this
     * page is behind customer authentication rather than in a private-content block.
     */
    protected function _construct(): void
    {
        parent::_construct();
        $this->addData(['cache_lifetime' => null]);
    }

    public function getCacheLifetime(): ?int
    {
        return null;
    }

    /**
     * The list, as JSON for the Alpine-free vanilla component in the template.
     *
     * `credential_id` and `public_key` are deliberately absent. The page needs a label and two
     * dates; sending the credential identifier to the browser would put an enumerable handle on
     * every authenticator into a page that is bookmarked, cached by the browser, and copied into
     * support tickets.
     */
    public function getCredentialsJson(): string
    {
        $credentials = $this->credentialRepository->getByCustomerId(
            (int) $this->customerSession->getCustomerId()
        );

        $data = array_map(static fn ($credential) => [
            'entityId' => $credential->getEntityId(),
            'friendlyName' => $credential->getFriendlyName(),
            'createdAt' => $credential->getCreatedAt(),
            'lastUsedAt' => $credential->getLastUsedAt(),
        ], $credentials);

        return (string) json_encode(
            array_values($data),
            JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
        );
    }

    public function getFormKey(): string
    {
        return $this->passkeyFormKey->getFormKey();
    }

    public function getRegistrationOptionsUrl(): string
    {
        return $this->getUrl('nebulapasskey/account_passkey/registrationOptions');
    }

    public function getRegistrationVerifyUrl(): string
    {
        return $this->getUrl('nebulapasskey/account_passkey/registrationVerify');
    }

    public function getDeleteUrl(): string
    {
        return $this->getUrl('nebulapasskey/account_passkey/delete');
    }

    public function getRenameUrl(): string
    {
        return $this->getUrl('nebulapasskey/account_passkey/rename');
    }

    public function getPasskeyCoreUrl(): string
    {
        return $this->getViewFileUrl('Nebula_Passkey::js/passkey-core.js');
    }
}
