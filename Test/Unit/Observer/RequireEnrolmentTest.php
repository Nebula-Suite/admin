<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Observer;

use Magento\Framework\App\Action\Action;
use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\UrlInterface;
use Nebula\Passkey\Model\Enrolment\CurrentCustomerStatus;
use Nebula\Passkey\Model\Enrolment\EnrolmentSession;
use Nebula\Passkey\Model\Enrolment\EnrolmentStatus;
use Nebula\Passkey\Observer\RequireEnrolment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which requests the enrolment gate redirects.
 */
class RequireEnrolmentTest extends TestCase
{
    private const ENROL_URL = 'https://shop.test/passkey/account_enrolment/';

    private ?string $redirectedTo = null;

    private bool $dispatchStopped = false;

    protected function setUp(): void
    {
        $this->redirectedTo = null;
        $this->dispatchStopped = false;
    }

    public function testABlockedCustomerIsRedirectedFromAnyPage(): void
    {
        $this->dispatch(new EnrolmentStatus(true), 'catalog_product_view');

        $this->assertRedirected();
    }

    public function testABlockedCustomerIsRedirectedEvenOnAPost(): void
    {
        $this->dispatch(new EnrolmentStatus(true), 'checkout_cart_add', method: 'POST');

        $this->assertRedirected();
    }

    public function testNothingHappensWhenEnrolmentIsNotRequired(): void
    {
        $this->dispatch(new EnrolmentStatus(false), 'catalog_product_view');

        $this->assertNotRedirected();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function allowedActions(): array
    {
        return [
            'enrolment page' => ['nebulapasskey_account_enrolment_index'],
            'passkey set-up' => ['nebulapasskey_account_passkey_registrationoptions'],
            'totp set-up' => ['nebulapasskey_account_totp_setup'],
            'logout' => ['customer_account_logout'],
            'private content' => ['customer_section_load'],
        ];
    }

    #[DataProvider('allowedActions')]
    public function testTheWaysToEnrolAndOutStayReachable(string $action): void
    {
        $this->dispatch(new EnrolmentStatus(true), $action);

        $this->assertNotRedirected();
    }

    public function testInGraceTheFirstPageViewIsRedirected(): void
    {
        $this->dispatch($this->inGrace(), 'customer_account_index');

        $this->assertRedirected();
    }

    public function testInGraceAPostponedSessionIsLeftAlone(): void
    {
        $this->dispatch($this->inGrace(), 'customer_account_index', deferred: true);

        $this->assertNotRedirected();
    }

    public function testInGraceAPostIsNeverInterrupted(): void
    {
        $this->dispatch($this->inGrace(), 'checkout_cart_add', method: 'POST');

        $this->assertNotRedirected();
    }

    public function testInGraceAnAjaxCallIsNeverInterrupted(): void
    {
        $this->dispatch($this->inGrace(), 'catalog_product_view', ajax: true);

        $this->assertNotRedirected();
    }

    private function inGrace(): EnrolmentStatus
    {
        return new EnrolmentStatus(true, time() + 86400);
    }

    private function dispatch(
        EnrolmentStatus $status,
        string $fullActionName,
        string $method = 'GET',
        bool $ajax = false,
        bool $deferred = false
    ): void {
        $current = $this->createStub(CurrentCustomerStatus::class);
        $current->method('get')->willReturn($status);

        $session = $this->createStub(EnrolmentSession::class);
        $session->method('isDeferred')->willReturn($deferred);

        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturn(self::ENROL_URL);

        $request = $this->createStub(HttpRequest::class);
        $request->method('getFullActionName')->willReturn($fullActionName);
        $request->method('isGet')->willReturn($method === 'GET');
        $request->method('isAjax')->willReturn($ajax);

        $response = $this->createStub(HttpResponse::class);
        $response->method('setRedirect')->willReturnCallback(function (string $url) use ($response) {
            $this->redirectedTo = $url;

            return $response;
        });

        $controller = $this->createStub(Action::class);
        $controller->method('getResponse')->willReturn($response);

        $actionFlag = $this->createStub(ActionFlag::class);
        $actionFlag->method('set')->willReturnCallback(function (string $action, string $flag) use ($actionFlag) {
            $this->dispatchStopped = $flag === Action::FLAG_NO_DISPATCH;

            return $actionFlag;
        });

        $event = new Event(['request' => $request, 'controller_action' => $controller]);

        (new RequireEnrolment($current, $session, $actionFlag, $url))
            ->execute(new Observer(['event' => $event]));
    }

    private function assertRedirected(): void
    {
        $this->assertTrue($this->dispatchStopped);
        $this->assertSame(self::ENROL_URL, $this->redirectedTo);
    }

    private function assertNotRedirected(): void
    {
        $this->assertFalse($this->dispatchStopped);
        $this->assertNull($this->redirectedTo);
    }
}
