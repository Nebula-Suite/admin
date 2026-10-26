<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Test\Unit\Controller\Adminhtml\Template;

use Magento\Backend\App\Action\Context;
use Magento\Email\Model\ResourceModel\Template as TemplateResource;
use Magento\Email\Model\Template;
use Magento\Email\Model\TemplateFactory;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\DB\Adapter\AdapterInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\EmailTemplateEditor\Controller\Adminhtml\Template\Delete;
use Nebula\EmailTemplateEditor\Api\V1\TemplateDeleteCleanerInterface;
use RuntimeException;
use Throwable;

/**
 * Pins the delete cascade for registered
 * {@see \Nebula\EmailTemplateEditor\Api\V1\TemplateDeleteCleanerInterface} cleaners.
 *
 * The cascade exists for the Pro block builder, which registers one:
 * `nebula_email_document.template_id` has no foreign key, so deleting a template left
 * its JSON document behind — and because `template_id` is UNIQUE, that orphan silently
 * shadows whatever template later reoccupies the id, which would then open in the
 * builder showing a different email. Before the 2026-08-24 split this controller
 * injected the builder's DocumentRepository directly; the cleaner is a mock of the
 * seam here precisely so the free test does not need the Pro class to exist.
 *
 * Three things are pinned here: every cleaner runs with the template; a template
 * delete that throws rolls the cleaners back (no half-delete where a live template
 * loses its blocks); and the managed-partial refusal still touches neither — it must
 * not even open a transaction.
 *
 * Every assertion goes through `$calls`, an ORDERED recording of the four
 * transactional calls, rather than unordered `expects(once())`. Ordering IS the
 * invariant here: a `deleteByTemplateId()` moved one line ABOVE
 * `beginTransaction()` — the document delete outside the transaction, so a
 * failing template delete loses the row for good — satisfies "called once"
 * perfectly while breaking exactly what the rider exists to guarantee.
 */
class DeleteTest extends TestCase
{
    private const FORM_KEY = 'pw-form-key';

    private HttpRequest&MockObject $request;
    private TemplateFactory&MockObject $templateFactory;
    private TemplateResource&MockObject $templateResource;
    private TemplateDeleteCleanerInterface&MockObject $cleaner;
    private AdapterInterface&MockObject $connection;
    private Delete $controller;

    /** @var array<string, mixed> captured Json result payload */
    private array $responseData = [];
    private ?int $responseCode = null;

    /** @var list<string> the transactional calls, in the order they were made */
    private array $calls = [];

    /** Set by a test to make the template delete blow up mid-transaction. */
    private ?Throwable $templateDeleteFailure = null;

    protected function setUp(): void
    {
        $this->request = $this->createMock(HttpRequest::class);

        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($this->request);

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
        $this->cleaner = $this->createMock(TemplateDeleteCleanerInterface::class);

        $this->connection = $this->createMock(AdapterInterface::class);
        $resourceConnection = $this->createMock(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($this->connection);

        $this->controller = new Delete(
            $context,
            $jsonFactory,
            $formKey,
            $this->templateFactory,
            $this->templateResource,
            $resourceConnection,
            $this->createMock(LoggerInterface::class),
            ['nebula_email_document' => $this->cleaner]
        );

        $this->recordTransactionalCalls();
    }

    /**
     * Append every transactional call to `$calls` as it happens, so a test can
     * assert the SEQUENCE (and, by the same array, that nothing else ran).
     */
    private function recordTransactionalCalls(): void
    {
        $this->connection->method('beginTransaction')->willReturnCallback(function (): AdapterInterface {
            $this->calls[] = 'begin';
            return $this->connection;
        });
        $this->connection->method('commit')->willReturnCallback(function (): AdapterInterface {
            $this->calls[] = 'commit';
            return $this->connection;
        });
        $this->connection->method('rollBack')->willReturnCallback(function (): AdapterInterface {
            $this->calls[] = 'rollBack';
            return $this->connection;
        });
        $this->cleaner->method('cleanForTemplate')->willReturnCallback(function (int $id): void {
            $this->calls[] = 'documentDelete(' . $id . ')';
        });
        $this->templateResource->method('delete')->willReturnCallback(function (): TemplateResource {
            $this->calls[] = 'templateDelete';
            if ($this->templateDeleteFailure !== null) {
                throw $this->templateDeleteFailure;
            }
            return $this->templateResource;
        });
    }

    /**
     * An existing row loadable by id, with REAL magic accessors (only load/getId
     * are stubbed — same pattern as SaveTest/DocumentSaverTest), seeded with $data.
     *
     * @param array<string, mixed> $data
     */
    private function existingRow(int $id, array $data = []): Template&MockObject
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

    private function execute(int $templateId): void
    {
        $this->request->method('getContent')->willReturn(
            (string) json_encode(['templateId' => $templateId, 'form_key' => self::FORM_KEY])
        );
        $this->controller->execute();
    }

    public function testDeletingATemplateAlsoDropsItsBuilderDocumentInOneTransaction(): void
    {
        $this->existingRow(31, ['template_code' => 'my_template']);

        $this->execute(31);

        // BOTH deletes, INSIDE the transaction, document first, then one commit.
        self::assertSame(
            ['begin', 'documentDelete(31)', 'templateDelete', 'commit'],
            $this->calls
        );
        self::assertTrue($this->responseData['success']);
        self::assertNull($this->responseCode);
    }

    public function testTemplateDeleteFailureRollsBackTheDocumentDelete(): void
    {
        $this->existingRow(31, ['template_code' => 'my_template']);
        $this->templateDeleteFailure = new RuntimeException('observer blew up');

        $this->execute(31);

        // The document delete already ran, so the ROLLBACK is the only thing
        // standing between a failed delete and a live template that has lost its
        // blocks. It must follow the throw, and no commit may reach the wire.
        self::assertSame(
            ['begin', 'documentDelete(31)', 'templateDelete', 'rollBack'],
            $this->calls
        );

        // The controller's existing Throwable catch turns it into the JSON error;
        // what matters is that nothing was half-deleted on the way out.
        self::assertSame(500, $this->responseCode);
        self::assertFalse($this->responseData['success']);
    }

    public function testRefusingAManagedPartialTouchesNeitherRow(): void
    {
        $this->existingRow(7, [
            'template_code' => 'design_email_header_template_store_1',
            'orig_template_code' => 'design_email_header_template',
        ]);

        $this->execute(7);

        // The refusal happens BEFORE any write — not even a transaction opens.
        self::assertSame([], $this->calls);
        self::assertSame(400, $this->responseCode);
        self::assertFalse($this->responseData['success']);
        self::assertStringContainsString('reset them to the default', (string) $this->responseData['message']);
    }

    public function testAMissingTemplateIsRefusedWithoutOpeningATransaction(): void
    {
        $template = $this->getMockBuilder(Template::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['load', 'getId'])
            ->getMock();
        $template->method('getId')->willReturn(null);
        $this->templateFactory->method('create')->willReturn($template);

        $this->execute(404);

        self::assertSame([], $this->calls);
        self::assertSame(400, $this->responseCode);
        self::assertFalse($this->responseData['success']);
    }
}
