<?php

declare(strict_types=1);

namespace Nebula\Passkey\Model\Customer;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Passkey\Api\V1\CustomerCredentialRepositoryInterface;
use Nebula\Passkey\Api\V1\Data\CustomerCredentialInterface;
use Nebula\Passkey\Model\Ceremony\RegistrationCeremony;
use Nebula\Passkey\Model\Ceremony\RegistrationRequest;
use Nebula\Passkey\Model\Config\StorefrontRelyingParty;
use Nebula\Passkey\Model\CustomerCredentialFactory;
use Nebula\Passkey\Model\UserHandle;
use Nebula\Passkey\Model\WebAuthn\Serializer as WebauthnSerializer;

/**
 * Enrolling an authenticator against a signed-in customer account.
 *
 * The ceremony is the shared one. What is here is the storefront's half: which relying party, where
 * the credential is stored, and the website stamped on it so sign-in can later refuse a credential
 * from somewhere else.
 */
class RegistrationService
{
    /**
     * A cap, because there is no other. `excludeCredentials` stops an authenticator enrolling twice
     * but nothing stops a customer enrolling twenty different ones, and every extra row is another
     * `allowCredentials` entry sent to every browser that types their address into the login form.
     */
    private const MAX_PER_CUSTOMER = 10;

    public function __construct(
        private readonly CustomerCredentialRepositoryInterface $credentialRepository,
        private readonly CustomerCredentialFactory $credentialFactory,
        private readonly CustomerLoader $customerLoader,
        private readonly RegistrationCeremony $ceremony,
        private readonly StorefrontRelyingParty $relyingParty,
        private readonly UserHandle $userHandle,
        private readonly WebauthnSerializer $webauthnSerializer,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @throws NoSuchEntityException|LocalizedException
     */
    public function createOptions(int $customerId): string
    {
        $customer = $this->customerLoader->findById($customerId);
        if ($customer === null) {
            throw new NoSuchEntityException(__('Customer not found.'));
        }

        $existing = $this->credentialRepository->getByCustomerId($customerId);

        if (count($existing) >= self::MAX_PER_CUSTOMER) {
            throw new LocalizedException(
                __('You already have %1 passkeys. Remove one before adding another.', self::MAX_PER_CUSTOMER)
            );
        }

        $displayName = trim((string) $customer->getFirstname() . ' ' . (string) $customer->getLastname())
            ?: (string) $customer->getEmail();

        return $this->ceremony->createOptions(
            $this->relyingParty,
            new RegistrationRequest(
                subjectId: $customerId,
                username: (string) $customer->getEmail(),
                displayName: $displayName,
                userHandle: $this->userHandle->forCustomer($customerId),
                excludeCredentialIds: array_map(
                    static fn ($credential) => $credential->getCredentialId(),
                    $existing
                )
            )
        );
    }

    /**
     * @throws LocalizedException
     */
    public function verify(
        int $customerId,
        string $challengeToken,
        string $attestationResponseJson,
        ?string $friendlyName = null
    ): CustomerCredentialInterface {
        $record = $this->ceremony->verify(
            $this->relyingParty,
            $customerId,
            $challengeToken,
            $attestationResponseJson
        );

        $transports = !empty($record->transports)
            ? json_encode($record->transports, JSON_THROW_ON_ERROR)
            : null;

        /** @var \Nebula\Passkey\Model\CustomerCredential $credential */
        $credential = $this->credentialFactory->create();
        $credential->setCustomerId($customerId);
        $credential->setWebsiteId((int) $this->storeManager->getStore()->getWebsiteId());
        $credential->setCredentialId(base64_encode($record->publicKeyCredentialId));
        $credential->setPublicKey($this->webauthnSerializer->serializeRecord($record));
        $credential->setUserHandle($record->userHandle ?? '');
        $credential->setSignCount($record->counter);
        $credential->setTransports($transports);
        $credential->setFriendlyName($this->cleanName($friendlyName));
        $credential->setAaguid((string) $record->aaguid);

        $saved = $this->credentialRepository->save($credential);

        // The database fills created_at, so only a fresh read carries it.
        return $this->credentialRepository->getById($saved->getEntityId());
    }

    /**
     * The label is customer supplied and is rendered back into their account page, so it is capped
     * and stripped of markup here rather than trusted to whatever escapes it later.
     */
    private function cleanName(?string $friendlyName): string
    {
        $name = trim(strip_tags((string) $friendlyName));

        if ($name === '') {
            return 'Passkey ' . date('Y-m-d');
        }

        return mb_substr($name, 0, 60);
    }
}
