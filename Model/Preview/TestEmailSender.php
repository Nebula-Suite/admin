<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Model\Preview;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Mail\EmailMessageInterfaceFactory;
use Magento\Framework\Mail\MimeInterface;
use Magento\Framework\Mail\MimeMessageInterfaceFactory;
use Magento\Framework\Mail\MimePartInterfaceFactory;
use Magento\Framework\Mail\TransportInterfaceFactory;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Throwable;

/**
 * Assembles and sends a single "test" email carrying an already-rendered HTML
 * body — the compiled draft the builder previews. Used ONLY by the SendTest
 * controller.
 *
 * The message is built the same way stock Magento builds a transactional email
 * ({@see \Magento\Framework\Mail\Template\TransportBuilder::prepareMessage()}):
 * a text/html MimePart -> MimeMessage -> EmailMessage, sent through the
 * configured transport. In dev that transport points at Mailpit (SMTP
 * 127.0.0.1:1025), so no real mail leaves the box; in production it is whatever
 * the store's mail transport is — this class configures nothing about it.
 *
 * The "from" is the store's `trans_email/ident_general` identity (name + email)
 * at store scope, exactly like a real transactional send; if that identity is
 * unset on a bare dev install, a sane placeholder is used rather than failing.
 */
class TestEmailSender
{
    private const PATH_IDENT_EMAIL = 'trans_email/ident_general/email';
    private const PATH_IDENT_NAME = 'trans_email/ident_general/name';

    /** Fallbacks when the store's general identity is unconfigured (dev installs). */
    private const FALLBACK_FROM_EMAIL = 'general@example.com';
    private const FALLBACK_FROM_NAME = 'Store';

    public function __construct(
        private readonly EmailMessageInterfaceFactory $emailMessageFactory,
        private readonly MimePartInterfaceFactory $mimePartFactory,
        private readonly MimeMessageInterfaceFactory $mimeMessageFactory,
        private readonly TransportInterfaceFactory $transportFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @throws LocalizedException when the recipient address is not a valid email
     */
    public function send(string $toEmail, string $subject, string $htmlBody, int $storeId): void
    {
        if (filter_var($toEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new LocalizedException(__('Enter a valid email address.'));
        }

        $storeId = $this->resolveStoreId($storeId);
        [$fromEmail, $fromName] = $this->resolveFrom($storeId);

        $mimePart = $this->mimePartFactory->create([
            'content' => $htmlBody,
            'type' => MimeInterface::TYPE_HTML,
        ]);
        $mimeMessage = $this->mimeMessageFactory->create(['parts' => [$mimePart]]);

        // EmailMessage::setRecipients() accepts either Address objects or plain
        // ['email' => ..., 'name' => ...] arrays, so no AddressConverter/Factory
        // is needed here (see \Magento\Framework\Mail\EmailMessage).
        $message = $this->emailMessageFactory->create([
            'body' => $mimeMessage,
            'subject' => $subject,
            'to' => [['email' => $toEmail]],
            'from' => [['email' => $fromEmail, 'name' => $fromName]],
        ]);

        $this->transportFactory->create(['message' => $message])->sendMessage();
    }

    /**
     * A test send always targets a real frontend store view; if a caller passes
     * 0/none, fall back to the default store view so the "from" identity and the
     * transport resolve against a real store rather than the admin scope.
     */
    private function resolveStoreId(int $storeId): int
    {
        if ($storeId > 0) {
            return $storeId;
        }

        try {
            $default = $this->storeManager->getDefaultStoreView();
            if ($default !== null) {
                return (int) $default->getId();
            }

            return (int) $this->storeManager->getStore()->getId();
        } catch (Throwable) {
            return $storeId;
        }
    }

    /**
     * @return array{0: string, 1: string} [$fromEmail, $fromName]
     */
    private function resolveFrom(int $storeId): array
    {
        $fromEmail = (string) $this->scopeConfig->getValue(
            self::PATH_IDENT_EMAIL,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        $fromName = (string) $this->scopeConfig->getValue(
            self::PATH_IDENT_NAME,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );

        return [
            $fromEmail !== '' ? $fromEmail : self::FALLBACK_FROM_EMAIL,
            $fromName !== '' ? $fromName : self::FALLBACK_FROM_NAME,
        ];
    }
}
