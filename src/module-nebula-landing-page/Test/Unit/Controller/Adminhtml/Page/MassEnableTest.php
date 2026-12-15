<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Test\Unit\Controller\Adminhtml\Page;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Phrase;
use Nebula\LandingPage\Api\V1\Data\LandingPageInterface;
use Nebula\LandingPage\Api\V1\LandingPageRepositoryInterface;
use Nebula\LandingPage\Controller\Adminhtml\Page\MassEnable;
use PHPUnit\Framework\TestCase;

/**
 * A page that cannot be enabled because its key is taken says so, instead of staying Disabled
 * behind a bare count.
 */
class MassEnableTest extends TestCase
{
    public function testACollisionIsShownToTheAdmin(): void
    {
        $page = $this->createMock(LandingPageInterface::class);
        $repository = $this->createMock(LandingPageRepositoryInterface::class);
        $repository->method('getById')->willReturn($page);
        $repository->method('save')->willThrowException(
            new LocalizedException(new Phrase('The URL key "x" is already used by a landing page in store view "Beauty". Pick another one.'))
        );

        $request = $this->createMock(RequestInterface::class);
        $request->method('getParam')->willReturnMap([['ids', null, [5]]]);

        $messages = $this->createMock(ManagerInterface::class);
        $errors = [];
        $messages->method('addErrorMessage')->willReturnCallback(
            function ($message) use (&$errors, $messages) {
                $errors[] = (string) $message;

                return $messages;
            }
        );
        $messages->expects($this->never())->method('addSuccessMessage');

        $factory = $this->createMock(RedirectFactory::class);
        $redirect = $this->createMock(Redirect::class);
        $redirect->method('setPath')->willReturnSelf();
        $factory->method('create')->willReturn($redirect);

        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($request);
        $context->method('getMessageManager')->willReturn($messages);
        $context->method('getResultRedirectFactory')->willReturn($factory);

        (new MassEnable($context, $repository))->execute();

        $this->assertStringContainsString('store view "Beauty"', implode("\n", $errors));
    }
}
