<?php

declare(strict_types=1);

namespace Nebula\Passkey\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Auth\Session as BackendAuthSession;
use Magento\Framework\Data\Form\FormKey;
use Nebula\Passkey\Api\V1\AdminCredentialRepositoryInterface;

class Passkeys extends Template
{
    protected $_template = 'Nebula_Passkey::passkey/index.phtml';

    public function __construct(
        Context $context,
        private readonly AdminCredentialRepositoryInterface $credentialRepository,
        private readonly BackendAuthSession $authSession,
        private readonly FormKey $passkeyFormKey,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getCredentialsJson(): string
    {
        $adminUserId = (int) $this->authSession->getUser()->getId();
        $credentials = $this->credentialRepository->getByAdminUserId($adminUserId);

        $data = array_map(static fn ($c) => [
            'entityId' => $c->getEntityId(),
            'friendlyName' => $c->getFriendlyName(),
            'createdAt' => $c->getCreatedAt(),
            'lastUsedAt' => $c->getLastUsedAt(),
        ], $credentials);

        return json_encode(array_values($data), JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
    }

    /**
     * The four management endpoints stopped exempting themselves from CSRF validation on
     * 2026-08-06, so every POST from this page carries the form key.
     */
    public function getFormKey(): string
    {
        return $this->passkeyFormKey->getFormKey();
    }

    public function getRegistrationOptionsUrl(): string
    {
        return $this->getUrl('nebulapasskey/passkey/registrationoptions');
    }

    public function getRegistrationVerifyUrl(): string
    {
        return $this->getUrl('nebulapasskey/passkey/registrationverify');
    }

    public function getDeleteUrl(): string
    {
        return $this->getUrl('nebulapasskey/passkey/delete');
    }

    public function getRenameUrl(): string
    {
        return $this->getUrl('nebulapasskey/passkey/rename');
    }

    public function getPasskeyCoreUrl(): string
    {
        return $this->getViewFileUrl('Nebula_Passkey::js/passkey-core.js');
    }
}
