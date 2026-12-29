<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Preview;

use Magento\Backend\App\Action\Context;
use Magento\Email\Model\TemplateFactory;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\EmailTemplateEditor\Controller\Adminhtml\Preview\SendTest;
use Nebula\EmailTemplateEditor\Model\Preview\PreviewVarsResolver;
use Nebula\EmailTemplateEditor\Model\Preview\Renderer;
use Nebula\EmailTemplateEditor\Model\Preview\TestEmailSender;

/**
 * A test email goes to any address the admin types, so it must never carry a
 * real record, and its messages must say that it used sample data.
 */
class SendTestTest extends TestCase
{
    private const FORM_KEY = 'pw-form-key';
    private const RECIPIENT = 'you@example.test';

    private PreviewVarsResolver&MockObject $resolver;
    private Renderer&MockObject $renderer;
    private TestEmailSender&MockObject $sender;

    /** @var array<string, mixed> */
    private array $responseData = [];

    protected function setUp(): void
    {
        $this->resolver = $this->createMock(PreviewVarsResolver::class);
        $this->renderer = $this->createMock(Renderer::class);
        $this->sender = $this->createMock(TestEmailSender::class);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function post(array $body): void
    {
        $request = $this->createStub(HttpRequest::class);
        $request->method('getContent')
            ->willReturn(json_encode($body + ['form_key' => self::FORM_KEY], JSON_THROW_ON_ERROR));
        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);

        $json = $this->createStub(Json::class);
        $json->method('setHttpResponseCode')->willReturn($json);
        $json->method('setData')->willReturnCallback(function (array $data) use ($json): Json {
            $this->responseData = $data;
            return $json;
        });
        $jsonFactory = $this->createStub(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($json);

        $formKey = $this->createStub(FormKey::class);
        $formKey->method('getFormKey')->willReturn(self::FORM_KEY);

        (new SendTest(
            $context,
            $jsonFactory,
            $this->resolver,
            $this->renderer,
            $this->sender,
            $this->createStub(TemplateFactory::class),
            $formKey,
            $this->createStub(LoggerInterface::class)
        ))->execute();
    }

    public function testARecordInTheRequestIsNeverLoadedAndTheMessageNamesSampleData(): void
    {
        $this->resolver->expects(self::once())->method('resolve')
            ->with(self::anything(), false)
            ->willReturn([['order_id' => 1], 'order', [], false]);
        $this->renderer->expects(self::once())->method('render')
            ->willReturn(['html' => '<p>Dear Jane</p>', 'warnings' => [], 'error' => null]);
        $this->sender->expects(self::once())->method('send')
            ->with(self::RECIPIENT, self::anything(), '<p>Dear Jane</p>', 1);

        $this->post(['toEmail' => self::RECIPIENT, 'storeId' => 1, 'varsMode' => 'record', 'recordId' => '196']);

        self::assertTrue($this->responseData['ok']);
        self::assertSame('Test email sent to you@example.test (sample data)', $this->responseData['message']);
    }

    public function testAnEntityTemplateThatFailsOnSampleDataSaysSoAndIsNotSent(): void
    {
        $this->resolver->expects(self::once())->method('resolve')
            ->willReturn([['order' => []], 'order', [], false]);
        $this->renderer->expects(self::once())->method('render')
            ->willReturn(['html' => '', 'warnings' => [], 'error' => 'Could not render.']);
        $this->sender->expects(self::never())->method('send');

        $this->post(['toEmail' => self::RECIPIENT]);

        self::assertFalse($this->responseData['ok']);
        self::assertStringContainsString('Test emails always use sample data', $this->responseData['error']);
    }

    public function testAnyOtherTemplateThatFailsKeepsTheRenderErrorAndIsNotSent(): void
    {
        $this->resolver->expects(self::once())->method('resolve')->willReturn([[], '', [], false]);
        $this->renderer->expects(self::once())->method('render')
            ->willReturn(['html' => '', 'warnings' => [], 'error' => 'Could not render.']);
        $this->sender->expects(self::never())->method('send');

        $this->post(['toEmail' => self::RECIPIENT]);

        self::assertFalse($this->responseData['ok']);
        self::assertSame('Could not render.', $this->responseData['error']);
    }
}
