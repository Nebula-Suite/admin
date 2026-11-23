<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Preview;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\EmailTemplateEditor\Controller\Adminhtml\Preview\Render;
use Nebula\EmailTemplateEditor\Model\Preview\PreviewVarsResolver;
use Nebula\EmailTemplateEditor\Model\Preview\Renderer;

/**
 * "Real record" on an entity template must never render against the sample
 * fallback: sample order vars are arrays, and a getter such as
 * `order.getCustomerName()` on them fails the render (Nebula-Suite/nebula-admin#140).
 */
class RenderTest extends TestCase
{
    private const FORM_KEY = 'pw-form-key';

    private HttpRequest&Stub $request;
    private PreviewVarsResolver&Stub $resolver;
    private Renderer&MockObject $renderer;
    private Render $controller;

    /** @var array<string, mixed> */
    private array $responseData = [];

    protected function setUp(): void
    {
        $this->request = $this->createStub(HttpRequest::class);
        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($this->request);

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

        $this->resolver = $this->createStub(PreviewVarsResolver::class);
        $this->renderer = $this->createMock(Renderer::class);

        $this->controller = new Render(
            $context,
            $jsonFactory,
            $this->renderer,
            $this->resolver,
            $formKey,
            $this->createStub(LoggerInterface::class)
        );
    }

    /**
     * @param array<string, mixed> $body
     */
    private function post(array $body): void
    {
        $this->request->method('getContent')
            ->willReturn(json_encode($body + ['form_key' => self::FORM_KEY], JSON_THROW_ON_ERROR));
        $this->controller->execute();
    }

    public function testRecordModeWithoutPickAsksForARecordAndSkipsTheRender(): void
    {
        $this->resolver->method('resolve')->willReturn([['order' => ['increment_id' => '1']], 'order', [], false]);
        $this->renderer->expects(self::never())->method('render');

        $this->post(['templateId' => 1, 'varsMode' => 'record', 'recordId' => null]);

        self::assertNull($this->responseData['error']);
        self::assertStringContainsString('Choose a record', $this->responseData['html']);
    }

    public function testRecordModeWithUnloadableRecordNamesItAndSkipsTheRender(): void
    {
        $this->resolver->method('resolve')->willReturn([['order' => []], 'order', [], false]);
        $this->renderer->expects(self::never())->method('render');

        $this->post(['templateId' => 1, 'varsMode' => 'record', 'recordId' => '999999']);

        self::assertNull($this->responseData['error']);
        self::assertStringContainsString('Record &quot;999999&quot; could not be loaded', $this->responseData['html']);
    }

    public function testRecordModeWithLoadedRecordRenders(): void
    {
        $this->resolver->method('resolve')->willReturn([['order_id' => 196], 'order', [], true]);
        $this->renderer->expects(self::once())->method('render')
            ->with(self::callback(static fn (array $req): bool => $req['vars'] === ['order_id' => 196]))
            ->willReturn(['html' => '<p>Dear Jane</p>', 'warnings' => [], 'error' => null]);

        $this->post(['templateId' => 1, 'varsMode' => 'record', 'recordId' => '196']);

        self::assertSame('<p>Dear Jane</p>', $this->responseData['html']);
    }

    public function testRecordModeOnANonEntityTemplateStillRenders(): void
    {
        $this->resolver->method('resolve')->willReturn([['store_name' => 'Demo'], '', [], false]);
        $this->renderer->expects(self::once())->method('render')
            ->willReturn(['html' => '<p>Demo</p>', 'warnings' => [], 'error' => null]);

        $this->post(['templateId' => 1, 'varsMode' => 'record', 'recordId' => null]);

        self::assertSame('<p>Demo</p>', $this->responseData['html']);
    }
}
