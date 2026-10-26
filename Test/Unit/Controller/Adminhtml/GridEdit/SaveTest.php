<?php

declare(strict_types=1);

namespace Nebula\Grid\Test\Unit\Controller\Adminhtml\GridEdit;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\Component\Model\Authorization\DefinitionAccessControl;
use Nebula\Grid\Controller\Adminhtml\GridEdit\Save;
use Nebula\Grid\Model\InlineEdit\RowEditor;
use Nebula\Grid\Model\InlineEdit\RowEditorException;

/**
 * RowEditor owns the rules; this controller is a JSON adapter around it.
 * Coverage is therefore narrow on purpose: the body is parsed and forwarded
 * correctly, nothing escapes as an uncaught exception (no 500s from this
 * endpoint), and `_isAllowed` demands the write resource rather than settling
 * for the read one.
 */
class SaveTest extends TestCase
{
    private MockObject&RowEditor $rowEditor;

    private MockObject&DefinitionResolverInterface $resolver;

    private MockObject&DefinitionAccessControl $acl;

    private MockObject&LoggerInterface $logger;

    private Http $request;

    private Json $json;

    private Save $controller;

    /** @var array<string, mixed>|null */
    private ?array $captured = null;

    protected function setUp(): void
    {
        $this->rowEditor = $this->createMock(RowEditor::class);
        $this->resolver = $this->createMock(DefinitionResolverInterface::class);
        $this->acl = $this->createMock(DefinitionAccessControl::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->request = $this->createStub(Http::class);

        $this->json = $this->createStub(Json::class);
        $this->json->method('setData')->willReturnCallback(function (array $data): Json {
            $this->captured = $data;

            return $this->json;
        });

        $jsonFactory = $this->createStub(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($this->json);

        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($this->request);

        $this->controller = new Save(
            $context,
            $jsonFactory,
            $this->rowEditor,
            $this->resolver,
            $this->acl,
            $this->logger
        );
    }

    /**
     * Form-encoded params, matching the client: `form_key` has to be a request
     * param for Magento's admin form-key validator to see it at all.
     *
     * @param array<string, mixed> $params
     */
    private function body(array $params): void
    {
        $this->request->method('getParam')->willReturnCallback(
            static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default
        );
    }

    public function testAValidPostForwardsToTheEditorAndReturnsTheStoredValues(): void
    {
        $this->body(['grid_id' => 'cms_block_listing', 'row_id' => '7', 'data' => '{"title":"New"}']);

        $this->rowEditor->expects($this->once())
            ->method('apply')
            ->with('cms_block_listing', '7', ['title' => 'New'])
            ->willReturn(['title' => 'New', 'is_active' => 1]);

        $this->controller->execute();

        $this->assertTrue($this->captured['success']);
        $this->assertSame(['title' => 'New', 'is_active' => 1], $this->captured['values']);
    }

    public function testAFieldErrorComesBackPerColumn(): void
    {
        $this->body(['grid_id' => 'g', 'row_id' => '1', 'data' => '{"title":""}']);

        $this->rowEditor->method('apply')->willThrowException(
            RowEditorException::forFields(['title' => 'This is a required field.'])
        );

        $this->controller->execute();

        $this->assertFalse($this->captured['success']);
        $this->assertSame(['title' => 'This is a required field.'], $this->captured['errors']);
    }

    /**
     * An unexpected failure is logged and reported generically — the admin gets
     * something actionable, the internals stay in the log.
     */
    public function testAnUnexpectedFailureIsLoggedAndNotLeaked(): void
    {
        $this->body(['grid_id' => 'g', 'row_id' => '1', 'data' => '{"title":"x"}']);

        $this->rowEditor->method('apply')->willThrowException(new \RuntimeException('PDO exploded at line 41'));
        $this->logger->expects($this->once())->method('error');

        $this->controller->execute();

        $this->assertFalse($this->captured['success']);
        $this->assertStringNotContainsString('PDO', (string) $this->captured['message']);
    }

    public function testAMalformedBodyIsRefusedWithoutTouchingTheEditor(): void
    {
        $this->body(['grid_id' => 'g', 'row_id' => '1', 'data' => 'not json at all']);

        $this->rowEditor->expects($this->never())->method('apply');

        $this->controller->execute();

        $this->assertFalse($this->captured['success']);
    }

    public function testAMissingRowIdIsRefused(): void
    {
        $this->body(['grid_id' => 'cms_block_listing', 'data' => '{"title":"New"}']);

        $this->rowEditor->expects($this->never())->method('apply');

        $this->controller->execute();

        $this->assertFalse($this->captured['success']);
    }

    /**
     * The point of the whole `editable.acl` design: read access to the grid is
     * not write access to its rows.
     */
    public function testReadAccessAloneDoesNotAuthorizeAWrite(): void
    {
        $this->body(['grid_id' => 'cms_block_listing', 'row_id' => '7', 'data' => '{}']);
        $this->resolver->method('resolve')->willReturn([
            'id' => 'cms_block_listing',
            'acl' => 'Magento_Cms::block',
            'editable' => ['acl' => 'Magento_Cms::save'],
        ]);

        // Allowed to read, denied to write.
        $this->acl->method('isAllowed')->willReturnCallback(
            static fn (array $definition): bool => ($definition['acl'] ?? '') === 'Magento_Cms::block'
        );

        $this->assertFalse($this->invokeIsAllowed());
    }

    public function testBothResourcesTogetherAuthorize(): void
    {
        $this->body(['grid_id' => 'cms_block_listing', 'row_id' => '7', 'data' => '{}']);
        $this->resolver->method('resolve')->willReturn([
            'id' => 'cms_block_listing',
            'acl' => 'Magento_Cms::block',
            'editable' => ['acl' => 'Magento_Cms::save'],
        ]);
        $this->acl->method('isAllowed')->willReturn(true);

        $this->assertTrue($this->invokeIsAllowed());
    }

    public function testAGridWithNoWriteAclIsDeniedEvenWhenReadable(): void
    {
        $this->body(['grid_id' => 'cms_block_listing', 'row_id' => '7', 'data' => '{}']);
        $this->resolver->method('resolve')->willReturn([
            'id' => 'cms_block_listing',
            'acl' => 'Magento_Cms::block',
        ]);
        $this->acl->method('isAllowed')->willReturn(true);

        $this->assertFalse($this->invokeIsAllowed());
    }

    private function invokeIsAllowed(): bool
    {
        $method = new \ReflectionMethod(Save::class, '_isAllowed');

        return (bool) $method->invoke($this->controller);
    }
}
