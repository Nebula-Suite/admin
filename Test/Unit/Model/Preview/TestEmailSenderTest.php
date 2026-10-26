<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Test\Unit\Model\Preview;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Mail\EmailMessageInterface;
use Magento\Framework\Mail\EmailMessageInterfaceFactory;
use Magento\Framework\Mail\MimeInterface;
use Magento\Framework\Mail\MimeMessageInterface;
use Magento\Framework\Mail\MimeMessageInterfaceFactory;
use Magento\Framework\Mail\MimePartInterface;
use Magento\Framework\Mail\MimePartInterfaceFactory;
use Magento\Framework\Mail\TransportInterface;
use Magento\Framework\Mail\TransportInterfaceFactory;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\EmailTemplateEditor\Model\Preview\TestEmailSender;

/**
 * @see TestEmailSender
 */
class TestEmailSenderTest extends TestCase
{
    private EmailMessageInterfaceFactory&MockObject $emailMessageFactory;
    private MimePartInterfaceFactory&MockObject $mimePartFactory;
    private MimeMessageInterfaceFactory&MockObject $mimeMessageFactory;
    private TransportInterfaceFactory&MockObject $transportFactory;
    private StoreManagerInterface&MockObject $storeManager;
    private ScopeConfigInterface&MockObject $scopeConfig;
    private TransportInterface&MockObject $transport;
    private TestEmailSender $sender;

    protected function setUp(): void
    {
        $this->emailMessageFactory = $this->createMock(EmailMessageInterfaceFactory::class);
        $this->mimePartFactory = $this->createMock(MimePartInterfaceFactory::class);
        $this->mimeMessageFactory = $this->createMock(MimeMessageInterfaceFactory::class);
        $this->transportFactory = $this->createMock(TransportInterfaceFactory::class);
        $this->storeManager = $this->createMock(StoreManagerInterface::class);
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->transport = $this->createMock(TransportInterface::class);

        $this->sender = new TestEmailSender(
            $this->emailMessageFactory,
            $this->mimePartFactory,
            $this->mimeMessageFactory,
            $this->transportFactory,
            $this->storeManager,
            $this->scopeConfig
        );
    }

    public function testValidEmailBuildsAnHtmlMessageAndSendsItOnce(): void
    {
        $this->scopeConfig->method('getValue')->willReturnMap([
            ['trans_email/ident_general/email', ScopeInterface::SCOPE_STORE, 3, 'store@shop.test'],
            ['trans_email/ident_general/name', ScopeInterface::SCOPE_STORE, 3, 'Shop Team'],
        ]);

        // The HTML body becomes a text/html MimePart.
        $mimePart = $this->createMock(MimePartInterface::class);
        $this->mimePartFactory->expects(self::once())
            ->method('create')
            ->with([
                'content' => '<p>Hello</p>',
                'type' => MimeInterface::TYPE_HTML,
            ])
            ->willReturn($mimePart);

        $mimeMessage = $this->createMock(MimeMessageInterface::class);
        $this->mimeMessageFactory->expects(self::once())
            ->method('create')
            ->with(['parts' => [$mimePart]])
            ->willReturn($mimeMessage);

        // The EmailMessage carries the resolved to/subject/from — the from comes
        // straight from trans_email/ident_general at store scope.
        $message = $this->createMock(EmailMessageInterface::class);
        $this->emailMessageFactory->expects(self::once())
            ->method('create')
            ->with([
                'body' => $mimeMessage,
                'subject' => 'Your test',
                'to' => [['email' => 'admin@shop.test']],
                'from' => [['email' => 'store@shop.test', 'name' => 'Shop Team']],
            ])
            ->willReturn($message);

        $this->transportFactory->expects(self::once())
            ->method('create')
            ->with(['message' => $message])
            ->willReturn($this->transport);
        $this->transport->expects(self::once())->method('sendMessage');

        $this->sender->send('admin@shop.test', 'Your test', '<p>Hello</p>', 3);
    }

    public function testInvalidEmailThrowsAndNeverSends(): void
    {
        $this->transportFactory->expects(self::never())->method('create');
        $this->transport->expects(self::never())->method('sendMessage');
        $this->emailMessageFactory->expects(self::never())->method('create');

        $this->expectException(LocalizedException::class);

        $this->sender->send('not-an-email', 'Your test', '<p>Hello</p>', 3);
    }

    public function testUnconfiguredGeneralIdentityFallsBackToASaneFromRatherThanFailing(): void
    {
        // Empty ident config on a bare dev install.
        $this->scopeConfig->method('getValue')->willReturn('');

        $mimePart = $this->createMock(MimePartInterface::class);
        $this->mimePartFactory->method('create')->willReturn($mimePart);
        $mimeMessage = $this->createMock(MimeMessageInterface::class);
        $this->mimeMessageFactory->method('create')->willReturn($mimeMessage);

        $message = $this->createMock(EmailMessageInterface::class);
        $this->emailMessageFactory->expects(self::once())
            ->method('create')
            ->with(self::callback(static function (array $data): bool {
                return $data['from'] === [['email' => 'general@example.com', 'name' => 'Store']]
                    && $data['to'] === [['email' => 'admin@shop.test']];
            }))
            ->willReturn($message);

        $this->transportFactory->method('create')->willReturn($this->transport);
        $this->transport->expects(self::once())->method('sendMessage');

        $this->sender->send('admin@shop.test', 'Your test', '<p>Hello</p>', 3);
    }
}
