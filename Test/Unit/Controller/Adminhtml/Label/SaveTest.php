<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Test\Unit\Controller\Adminhtml\Label;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Phrase;
use Nebula\Form\Model\Form\SavePipeline;
use Nebula\ProductLabel\Api\V1\LabelRepositoryInterface;
use Nebula\ProductLabel\Controller\Adminhtml\Label\Save;
use Nebula\ProductLabel\Model\FormDataKeeper;
use Nebula\ProductLabel\Model\LabelFactory;
use Nebula\ProductLabel\Model\SavePayload;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class SaveTest extends TestCase
{
    private FormDataKeeper&MockObject $formData;

    private SavePipeline&Stub $pipeline;

    private Save $save;

    protected function setUp(): void
    {
        $redirect = $this->createStub(Redirect::class);
        $redirect->method('setPath')->willReturnSelf();
        $redirectFactory = $this->createStub(RedirectFactory::class);
        $redirectFactory->method('create')->willReturn($redirect);

        $request = $this->createStub(Http::class);
        $request->method('getPostValue')->willReturn(['name' => 'Black Friday', 'store_id' => ['0']]);
        $request->method('getParam')->willReturn(null);

        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);
        $context->method('getResultRedirectFactory')->willReturn($redirectFactory);
        $context->method('getMessageManager')->willReturn($this->createStub(ManagerInterface::class));

        $this->formData = $this->createMock(FormDataKeeper::class);
        $this->pipeline = $this->createStub(SavePipeline::class);

        $this->save = new Save(
            $context,
            $this->createStub(LabelRepositoryInterface::class),
            $this->createStub(LabelFactory::class),
            $this->createStub(SavePayload::class),
            $this->pipeline,
            $this->formData
        );
    }

    public function testAFailedSaveKeepsThePostedDataForTheForm(): void
    {
        $this->pipeline->method('around')->willThrowException(new LocalizedException(new Phrase('Select at least one store view.')));
        $this->formData->expects(self::once())->method('keep')->with(
            self::callback(static fn (array $data): bool => $data['name'] === 'Black Friday')
        );

        $this->save->execute();
    }
}
