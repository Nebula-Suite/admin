<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Template;

use Magento\Backend\App\Action\Context;
use Magento\Config\Model\ResourceModel\Config\Data\Collection as ConfigDataCollection;
use Magento\Config\Model\ResourceModel\Config\Data\CollectionFactory as ConfigDataCollectionFactory;
use Magento\Email\Model\ResourceModel\Template as TemplateResource;
use Magento\Email\Model\Template;
use Magento\Email\Model\TemplateFactory;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\EmailTemplateEditor\Controller\Adminhtml\Template\Save;
use Nebula\EmailTemplateEditor\Model\Partial\PartialManager;

/**
 * Pins the template-mode partial gates: template mode must not be a side door
 * around the module's own header/footer protections. A row that IS a managed
 * partial (orig_template_code `design_email_(header|footer)_template`) — or
 * that live chrome configuration currently points at — edits live email
 * chrome, so it needs Magento_Config::config (parity with savePartial); and
 * `orig_template_code` can never be rewritten INTO or OUT OF the managed
 * values on an existing row (that would defeat Template/Delete's
 * managed-partial refusal) — nor stamped onto a BRAND-NEW row, which would
 * mint an inert managed row nobody without the config permission could then
 * un-stamp or delete. Normal templates stay stock-parity throughout — see the
 * `*StockParity*` tests.
 */
class SaveTest extends TestCase
{
    private const FORM_KEY = 'pw-form-key';

    private AuthorizationInterface&MockObject $authorization;
    private HttpRequest&MockObject $request;
    private TemplateFactory&MockObject $templateFactory;
    private TemplateResource&MockObject $templateResource;
    private ConfigDataCollection&MockObject $configDataCollection;
    private Save $controller;

    /** Resources the mocked admin holds; tests shrink it to model a limited role. */
    private array $allowedResources = ['Magento_Email::template', 'Magento_Config::config'];

    /** @var array<string, mixed> captured Json result payload */
    private array $responseData = [];
    private ?int $responseCode = null;

    protected function setUp(): void
    {
        $this->authorization = $this->createMock(AuthorizationInterface::class);
        $this->authorization->method('isAllowed')->willReturnCallback(
            fn (string $resource): bool => in_array($resource, $this->allowedResources, true)
        );

        $this->request = $this->createMock(HttpRequest::class);

        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($this->request);
        $context->method('getAuthorization')->willReturn($this->authorization);

        $json = $this->createMock(Json::class);
        $json->method('setHttpResponseCode')->willReturnCallback(function (int $code) use ($json): Json {
            $this->responseCode = $code;
            return $json;
        });
        $json->method('setData')->willReturnCallback(function (array $data) use ($json): Json {
            $this->responseData = $data;
            return $json;
        });
        $jsonFactory = $this->createMock(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($json);

        $formKey = $this->createMock(FormKey::class);
        $formKey->method('getFormKey')->willReturn(self::FORM_KEY);

        $this->templateFactory = $this->createMock(TemplateFactory::class);
        $this->templateResource = $this->createMock(TemplateResource::class);

        $this->configDataCollection = $this->createMock(ConfigDataCollection::class);
        $this->configDataCollection->method('addFieldToFilter')->willReturnSelf();
        $this->configDataCollection->method('setPageSize')->willReturnSelf();
        $configDataCollectionFactory = $this->createMock(ConfigDataCollectionFactory::class);
        $configDataCollectionFactory->method('create')->willReturn($this->configDataCollection);

        $this->controller = new Save(
            $context,
            $jsonFactory,
            $formKey,
            $this->templateFactory,
            $this->templateResource,
            $this->createMock(PartialManager::class),
            $configDataCollectionFactory,
            $this->createMock(LoggerInterface::class)
        );
    }

    /**
     * An existing row loadable by id, with REAL magic accessors (only load/getId
     * are stubbed — same pattern as DocumentSaverTest), seeded with $data.
     *
     * @param array<string, mixed> $data
     */
    private function existingRow(int $id, array $data): Template&MockObject
    {
        $template = $this->getMockBuilder(Template::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['load', 'getId'])
            ->getMock();
        $template->method('getId')->willReturn($id);
        $template->addData($data);
        $this->templateFactory->method('create')->willReturn($template);

        return $template;
    }

    /** A brand-new (unsaved, id-less) row — what templateFactory->create() hands back on a create. */
    private function newRow(): Template&MockObject
    {
        $template = $this->getMockBuilder(Template::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['load', 'getId'])
            ->getMock();
        $template->method('getId')->willReturn(null);
        $this->templateFactory->method('create')->willReturn($template);

        return $template;
    }

    /** @param array<string, mixed> $body */
    private function execute(array $body): void
    {
        $this->request->method('getContent')->willReturn(
            (string) json_encode($body + ['mode' => 'template', 'form_key' => self::FORM_KEY])
        );
        $this->controller->execute();
    }

    public function testEditingAManagedPartialRowRequiresTheConfigAcl(): void
    {
        $this->allowedResources = ['Magento_Email::template'];
        $this->existingRow(7, [
            'template_code' => 'design_email_header_template_store_1',
            'orig_template_code' => 'design_email_header_template',
        ]);

        $this->templateResource->expects(self::never())->method('save');

        $this->execute(['templateId' => 7, 'text' => '<p>new chrome</p>']);

        self::assertSame(400, $this->responseCode);
        self::assertFalse($this->responseData['success']);
        self::assertStringContainsString('permission', (string) $this->responseData['message']);
    }

    public function testEditingAManagedPartialRowSavesWithTheConfigAcl(): void
    {
        $this->existingRow(7, [
            'template_code' => 'design_email_header_template_store_1',
            'orig_template_code' => 'design_email_header_template',
        ]);

        $this->templateResource->expects(self::once())->method('save');

        $this->execute(['templateId' => 7, 'text' => '<p>new chrome</p>']);

        self::assertTrue($this->responseData['success']);
    }

    public function testEditingARowAssignedAsLiveChromeRequiresTheConfigAcl(): void
    {
        $this->allowedResources = ['Magento_Email::template'];
        // A merchant's own template — but some scope's design/email/*_template
        // config points at it, so editing it rewrites live chrome.
        $this->existingRow(31, [
            'template_code' => 'my_custom_footer',
            'orig_template_code' => 'sales_email_order_template',
        ]);
        $this->configDataCollection->method('getSize')->willReturn(1);

        $this->templateResource->expects(self::never())->method('save');

        $this->execute(['templateId' => 31, 'text' => '<p>x</p>']);

        self::assertSame(400, $this->responseCode);
        self::assertFalse($this->responseData['success']);
    }

    public function testOrigTemplateCodeCannotBeRewrittenIntoAManagedValue(): void
    {
        $this->existingRow(31, [
            'template_code' => 'my_template',
            'orig_template_code' => 'sales_email_order_template',
        ]);
        $this->configDataCollection->method('getSize')->willReturn(0);

        $this->templateResource->expects(self::never())->method('save');

        $this->execute(['templateId' => 31, 'orig_template_code' => 'design_email_footer_template']);

        self::assertSame(400, $this->responseCode);
        self::assertStringContainsString('cannot be changed', (string) $this->responseData['message']);
    }

    public function testOrigTemplateCodeCannotBeRewrittenOutOfAManagedValue(): void
    {
        // Clearing the managed origin would defeat Template/Delete's refusal,
        // letting the row be deleted while design/email/*_template still points
        // at its id — every email then renders an empty header/footer.
        $this->existingRow(7, [
            'template_code' => 'design_email_footer_template_store_1',
            'orig_template_code' => 'design_email_footer_template',
        ]);

        $this->templateResource->expects(self::never())->method('save');

        $this->execute(['templateId' => 7, 'origTemplateCode' => '']);

        self::assertSame(400, $this->responseCode);
        self::assertStringContainsString('cannot be changed', (string) $this->responseData['message']);
    }

    public function testNormalTemplateEditStaysStockParityWithoutTheConfigAcl(): void
    {
        $this->allowedResources = ['Magento_Email::template'];
        $row = $this->existingRow(31, [
            'template_code' => 'my_template',
            'orig_template_code' => 'sales_email_order_template',
        ]);
        $this->configDataCollection->method('getSize')->willReturn(0);

        $this->templateResource->expects(self::once())->method('save')->with($row);

        // Echoing the row's own orig code back unchanged is NOT a rewrite.
        $this->execute([
            'templateId' => 31,
            'text' => '<p>body</p>',
            'orig_template_code' => 'sales_email_order_template',
        ]);

        self::assertTrue($this->responseData['success']);
        self::assertSame('<p>body</p>', $row->getTemplateText());
    }

    public function testCreatingANewTemplateStaysStockParityWithoutTheConfigAcl(): void
    {
        $this->allowedResources = ['Magento_Email::template'];
        $this->newRow();

        $this->templateResource->expects(self::once())->method('save');

        $this->execute(['templateId' => null, 'code' => 'pw-new-template', 'text' => '<p>hi</p>']);

        self::assertTrue($this->responseData['success']);
    }

    public function testCreatingARowWithANormalOrigCodeStaysStockParityWithoutTheConfigAcl(): void
    {
        // Only the two MANAGED codes are fenced; every other orig code (the
        // entity stamp the builder's own fixtures set) creates as before.
        $this->allowedResources = ['Magento_Email::template'];
        $row = $this->newRow();

        $this->templateResource->expects(self::once())->method('save');

        $this->execute([
            'templateId' => null,
            'code' => 'pw-new-order-template',
            'origTemplateCode' => 'sales_email_order_template',
        ]);

        self::assertTrue($this->responseData['success']);
        self::assertSame('sales_email_order_template', $row->getOrigTemplateCode());
    }

    public function testCreatingARowKeepsAListOfVariableLabels(): void
    {
        $row = $this->newRow();
        $variables = '{"var order.increment_id":"Order Id"}';

        $this->execute(['code' => 'pw-new-template', 'origTemplateVariables' => $variables]);

        self::assertSame($variables, $row->getOrigTemplateVariables());
    }

    #[DataProvider('unusableVariableLists')]
    public function testCreatingARowDropsVariablesCoreCouldNotRead(mixed $variables): void
    {
        $row = $this->newRow();

        $this->execute(['code' => 'pw-new-template', 'origTemplateVariables' => $variables]);

        self::assertNull($row->getOrigTemplateVariables());
        self::assertTrue($this->responseData['success']);
    }

    /** @return array<string, array{mixed}> */
    public static function unusableVariableLists(): array
    {
        return [
            'broken JSON' => ['{"var a":'],
            'not an object' => ['"text"'],
            'nested label' => ['{"var a":{"b":"c"}}'],
            'not a string' => [['var a' => 'b']],
            'too long' => ['{"var a":"' . str_repeat('x', 65535) . '"}'],
        ];
    }

    public function testCreatingARowStampedWithAManagedOrigCodeRequiresTheConfigAcl(): void
    {
        // The existing-row fence guards edits; creation accepted the stamp too,
        // so a config-less admin could mint an inert row that this module's
        // Delete then refuses to remove and the fence refuses to un-stamp.
        $this->allowedResources = ['Magento_Email::template'];
        $this->newRow();

        $this->templateResource->expects(self::never())->method('save');

        $this->execute([
            'templateId' => null,
            'code' => 'pw-fake-header',
            'origTemplateCode' => 'design_email_header_template',
        ]);

        self::assertSame(400, $this->responseCode);
        self::assertFalse($this->responseData['success']);
        self::assertStringContainsString('permission', (string) $this->responseData['message']);
    }

    public function testCreatingARowStampedWithAManagedOrigCodeIsAllowedWithTheConfigAcl(): void
    {
        $row = $this->newRow();

        $this->templateResource->expects(self::once())->method('save');

        $this->execute([
            'templateId' => null,
            'code' => 'design_email_footer_template_store_1',
            'orig_template_code' => 'design_email_footer_template',
        ]);

        self::assertTrue($this->responseData['success']);
        self::assertSame('design_email_footer_template', $row->getOrigTemplateCode());
    }
}
