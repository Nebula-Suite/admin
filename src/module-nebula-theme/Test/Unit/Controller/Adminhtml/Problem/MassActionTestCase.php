<?php

declare(strict_types=1);

namespace Nebula\Theme\Test\Unit\Controller\Adminhtml\Problem;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Auth;
use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;
use Magento\Newsletter\Model\Problem;
use Magento\Newsletter\Model\ResourceModel\Problem as ProblemResource;
use Magento\Newsletter\Model\ResourceModel\Problem\Collection;
use Magento\Newsletter\Model\ResourceModel\Problem\CollectionFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Shared contract of the two Newsletter Problems mass actions: the ACL resource,
 * the form key and what happens to the posted ids.
 */
abstract class MassActionTestCase extends TestCase
{
    protected HttpRequest&MockObject $request;
    protected AuthorizationInterface&MockObject $authorization;
    protected Validator&MockObject $formKeyValidator;
    protected Auth&MockObject $auth;
    protected ActionFlag&MockObject $actionFlag;
    protected ManagerInterface&MockObject $messages;
    protected Redirect&MockObject $redirect;
    protected RedirectFactory&MockObject $redirectFactory;
    protected CollectionFactory&MockObject $collectionFactory;
    protected Collection&MockObject $collection;

    /** @var array<string, mixed> */
    protected array $params = [];

    /**
     * @return class-string<Action>
     */
    abstract protected function controllerClass(): string;

    /**
     * Collection method the action walks over the selected rows.
     */
    abstract protected function walkedMethod(): string;

    abstract protected function successMessage(): string;

    protected function setUp(): void
    {
        $this->request = $this->createMock(HttpRequest::class);
        $this->request->method('getParam')->willReturnCallback(
            fn (string $name, $default = null) => $this->params[$name] ?? $default
        );
        $this->request->method('isPost')->willReturn(true);

        $this->authorization = $this->createMock(AuthorizationInterface::class);
        $this->formKeyValidator = $this->createMock(Validator::class);
        $this->auth = $this->createMock(Auth::class);
        $this->auth->method('isLoggedIn')->willReturn(true);
        $this->actionFlag = $this->createMock(ActionFlag::class);
        $this->messages = $this->createMock(ManagerInterface::class);

        $this->redirect = $this->createMock(Redirect::class);
        $this->redirect->method('setPath')->willReturnSelf();
        $this->redirectFactory = $this->createMock(RedirectFactory::class);
        $this->redirectFactory->method('create')->willReturn($this->redirect);

        $resource = $this->createMock(ProblemResource::class);
        $resource->method('getIdFieldName')->willReturn('problem_id');
        $this->collection = $this->createMock(Collection::class);
        $this->collection->method('getResource')->willReturn($resource);
        $this->collectionFactory = $this->createMock(CollectionFactory::class);
    }

    private function controller(): Action
    {
        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($this->request);
        $context->method('getAuthorization')->willReturn($this->authorization);
        $context->method('getFormKeyValidator')->willReturn($this->formKeyValidator);
        $context->method('getAuth')->willReturn($this->auth);
        $context->method('getBackendUrl')->willReturn($this->createStub(\Magento\Backend\Model\UrlInterface::class));
        $context->method('getSession')->willReturn($this->createStub(\Magento\Backend\Model\Session::class));
        $context->method('getResponse')->willReturn($this->createStub(\Magento\Framework\App\Response\Http::class));
        $context->method('getHelper')->willReturn($this->createStub(\Magento\Backend\Helper\Data::class));
        $context->method('getActionFlag')->willReturn($this->actionFlag);
        $context->method('getMessageManager')->willReturn($this->messages);
        $context->method('getResultRedirectFactory')->willReturn($this->redirectFactory);

        $class = $this->controllerClass();

        return new $class($context, $this->collectionFactory);
    }

    public function testIsGuardedByTheNewsletterProblemResource(): void
    {
        self::assertSame('Magento_Newsletter::problem', $this->controllerClass()::ADMIN_RESOURCE);
    }

    public function testAcceptsOnlyAPost(): void
    {
        self::assertInstanceOf(HttpPostActionInterface::class, $this->controller());
    }

    public function testARoleWithoutTheResourceIsRefused(): void
    {
        $this->authorization->expects(self::once())
            ->method('isAllowed')
            ->with('Magento_Newsletter::problem')
            ->willReturn(false);

        self::assertFalse($this->isAllowed());
    }

    public function testARoleWithTheResourceIsAllowed(): void
    {
        $this->authorization->method('isAllowed')
            ->with('Magento_Newsletter::problem')
            ->willReturn(true);

        self::assertTrue($this->isAllowed());
    }

    public function testAPostWithoutAValidFormKeyIsStoppedBeforeTheAction(): void
    {
        $this->formKeyValidator->expects(self::once())->method('validate')->with($this->request)->willReturn(false);
        $flags = [];
        $this->actionFlag->method('set')->willReturnCallback(
            function (string $namespace, string $flag, $value) use (&$flags): void {
                $flags[$flag] = $value;
            }
        );

        self::assertFalse($this->controller()->_processUrlKeys());
        self::assertTrue($flags[Action::FLAG_NO_DISPATCH]);
    }

    public function testAPostWithAValidFormKeyIsLetThrough(): void
    {
        $this->formKeyValidator->method('validate')->willReturn(true);
        $this->actionFlag->expects(self::never())->method('set');

        self::assertTrue($this->controller()->_processUrlKeys());
    }

    public function testActsOnlyOnThePostedIds(): void
    {
        $this->params = ['problem' => ['3', '5']];
        $this->collectionFactory->method('create')->willReturn($this->collection);
        $this->collection->expects(self::once())->method('addSubscriberInfo')->willReturnSelf();
        $this->collection->expects(self::once())
            ->method('addFieldToFilter')
            ->with('problem_id', ['in' => ['3', '5']])
            ->willReturnSelf();
        $this->collection->method('load')->willReturnSelf();
        $this->collection->method('getItems')->willReturn([]);
        $this->messages->expects(self::once())
            ->method('addSuccessMessage')
            ->with(self::callback(fn ($message): bool => (string) $message === $this->successMessage()));
        $this->redirect->expects(self::once())->method('setPath')->with('newsletter/problem/index');

        $this->controller()->execute();
    }

    public function testEveryPostedRowIsActedOn(): void
    {
        $rows = [$this->createMock(Problem::class), $this->createMock(Problem::class)];
        foreach ($rows as $row) {
            $row->expects(self::once())->method($this->walkedMethod());
        }
        $collection = $this->createPartialMock(Collection::class, ['addSubscriberInfo', 'addFieldToFilter', 'getResource', 'load', 'getItems']);
        $collection->method('addSubscriberInfo')->willReturnSelf();
        $collection->method('addFieldToFilter')->willReturnSelf();
        $collection->method('getResource')->willReturn($this->collection->getResource());
        $collection->method('load')->willReturnSelf();
        $collection->method('getItems')->willReturn($rows);
        $this->collectionFactory->method('create')->willReturn($collection);
        $this->params = ['problem' => ['3', '5']];

        $this->controller()->execute();
    }

    public function testNothingSelectedTouchesNothing(): void
    {
        $this->params = ['problem' => ['', '0']];
        $this->collectionFactory->expects(self::never())->method('create');
        $this->messages->expects(self::never())->method('addSuccessMessage');
        $this->redirect->expects(self::once())->method('setPath')->with('newsletter/problem/index');

        $this->controller()->execute();
    }

    private function isAllowed(): bool
    {
        $method = new \ReflectionMethod($this->controllerClass(), '_isAllowed');

        return $method->invoke($this->controller());
    }
}
