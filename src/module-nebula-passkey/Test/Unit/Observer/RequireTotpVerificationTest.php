<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Observer;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\UrlInterface;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;
use Nebula\Passkey\Model\Totp\TotpSession;
use Nebula\Passkey\Observer\RequireTotpVerification;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which requests the second factor gate redirects to the challenge.
 */
class RequireTotpVerificationTest extends TestCase
{
    private const CHALLENGE_URL = 'https://shop.test/nebulapasskey/totp/challenge/';

    private ?string $redirectedTo = null;

    private bool $dispatchStopped = false;

    private ?int $responseCode = null;

    private ?string $responseBody = null;

    /** @var array<string, string> */
    private array $responseHeaders = [];

    protected function setUp(): void
    {
        $this->responseCode = null;
        $this->responseBody = null;
        $this->redirectedTo = null;
        $this->dispatchStopped = false;
    }

    public function testAnUnverifiedCustomerIsRedirectedFromAnyPage(): void
    {
        $this->dispatch('catalog_product_view');

        $this->assertTrue($this->dispatchStopped);
        $this->assertSame(self::CHALLENGE_URL, $this->redirectedTo);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function allowedActions(): array
    {
        return [
            'challenge' => ['nebulapasskey_totp_challenge'],
            'verify' => ['nebulapasskey_totp_verify'],
            'logout' => ['customer_account_logout'],
            'logout success' => ['customer_account_logoutsuccess'],
            'login' => ['customer_account_login'],
            'login post' => ['customer_account_loginpost'],
        ];
    }

    #[DataProvider('allowedActions')]
    public function testTheChallengeAndTheWaysOutStayReachable(string $action): void
    {
        $this->dispatch($action);

        $this->assertFalse($this->dispatchStopped);
        $this->assertNull($this->redirectedTo);
    }

    public function testPendingSectionLoadAnswersOkWithNoSections(): void
    {
        $this->dispatch('customer_section_load');

        $this->assertTrue($this->dispatchStopped);
        $this->assertNull($this->redirectedTo);
        $this->assertSame(200, $this->responseCode);
        $this->assertSame('{}', $this->responseBody);
        $this->assertSame(
            'max-age=0, must-revalidate, no-cache, no-store',
            $this->responseHeaders['Cache-Control'] ?? null
        );
        $this->assertSame('no-cache', $this->responseHeaders['Pragma'] ?? null);
    }

    public function testVerifiedSectionLoadRunsNormally(): void
    {
        $this->dispatch('customer_section_load', verified: true);

        $this->assertFalse($this->dispatchStopped);
        $this->assertNull($this->responseCode);
        $this->assertNull($this->responseBody);
    }

    public function testAVerifiedCustomerIsLeftAlone(): void
    {
        $this->dispatch('catalog_product_view', verified: true);

        $this->assertFalse($this->dispatchStopped);
        $this->assertNull($this->redirectedTo);
    }

    private function dispatch(string $fullActionName, bool $verified = false): void
    {
        $session = $this->createStub(CustomerSession::class);
        $session->method('isLoggedIn')->willReturn(true);
        $session->method('getCustomerId')->willReturn(42);

        $storage = $this->createStub(TotpSecretStorage::class);
        $storage->method('isConfirmed')->willReturn(true);

        $totpSession = $this->createStub(TotpSession::class);
        $totpSession->method('isVerified')->willReturn($verified);

        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturn(self::CHALLENGE_URL);

        $request = $this->createStub(HttpRequest::class);
        $request->method('getFullActionName')->willReturn($fullActionName);

        $response = $this->createStub(HttpResponse::class);
        $response->method('setRedirect')->willReturnCallback(function (string $url) use ($response) {
            $this->redirectedTo = $url;

            return $response;
        });

        $response->method('setHttpResponseCode')->willReturnCallback(function (int $code) use ($response) {
            $this->responseCode = $code;

            return $response;
        });
        $response->method('setHeader')->willReturnCallback(
            function (string $name, string $value) use ($response) {
                $this->responseHeaders[$name] = $value;

                return $response;
            }
        );
        $response->method('setBody')->willReturnCallback(function (string $body) use ($response) {
            $this->responseBody = $body;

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

        (new RequireTotpVerification($session, $storage, $totpSession, $actionFlag, $url))
            ->execute(new Observer(['event' => $event]));
    }
}
