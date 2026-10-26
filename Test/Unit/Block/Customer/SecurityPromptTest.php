<?php

declare(strict_types=1);

namespace Nebula\Passkey\Test\Unit\Block\Customer;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\View\Element\Template\Context;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Passkey\Api\V1\CustomerCredentialRepositoryInterface;
use Nebula\Passkey\Block\Customer\SecurityPrompt;
use Nebula\Passkey\Model\Totp\TotpSecretStorage;

/**
 * When the card speaks, and the four times it stays quiet.
 *
 * The quiet cases are the ones worth pinning. A prompt that keeps asking after
 * the customer has complied is how people learn to stop reading prompts, and one
 * that appears on the very page it is pointing at reads as broken.
 */
class SecurityPromptTest extends TestCase
{
    private function block(
        int $passkeys,
        bool $twoStepConfirmed,
        int $customerId = 42,
        string $action = 'customer_account_index'
    ): SecurityPrompt {
        // Http, not RequestInterface: getFullActionName() lives on the concrete
        // request, and a stub of the interface cannot be told about it.
        $request = $this->createStub(HttpRequest::class);
        $request->method('getFullActionName')->willReturn($action);

        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($request);

        // getCustomerId is a real method on Customer\Model\Session, unlike most of
        // what a session exposes, so it is stubbed by name rather than through __call.
        $session = $this->createStub(CustomerSession::class);
        $session->method('getCustomerId')->willReturn($customerId);

        $credentials = $this->createStub(CustomerCredentialRepositoryInterface::class);
        $credentials->method('countByCustomerId')->willReturn($passkeys);

        $storage = $this->createStub(TotpSecretStorage::class);
        $storage->method('isConfirmed')->willReturn($twoStepConfirmed);

        return new SecurityPrompt($context, $session, $credentials, $storage);
    }

    public function testItAsksACustomerWhoHasNeitherFactor(): void
    {
        self::assertTrue($this->block(0, false)->shouldRender());
    }

    public function testItStopsAskingOnceThereIsAPasskey(): void
    {
        self::assertFalse($this->block(1, false)->shouldRender());
    }

    public function testItStopsAskingOnceTwoStepIsConfirmed(): void
    {
        self::assertFalse($this->block(0, true)->shouldRender());
    }

    /**
     * An enrolment half finished is not protection. Until `isConfirmed()` says
     * so, the customer still has only a password.
     */
    public function testAnUnconfirmedTwoStepEnrolmentDoesNotCount(): void
    {
        self::assertTrue($this->block(0, false)->shouldRender());
    }

    public function testItSaysNothingToAGuest(): void
    {
        self::assertFalse($this->block(0, false, 0)->shouldRender());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function pagesItMustNotAppearOn(): array
    {
        return [
            'the passkey page' => ['nebulapasskey_account_passkey_index'],
            'the two-step page' => ['nebulapasskey_account_totp_index'],
            'the two-step challenge' => ['nebulapasskey_totp_challenge'],
        ];
    }

    #[DataProvider('pagesItMustNotAppearOn')]
    public function testItIsSilentWhereItWouldBeTellingSomebodyToDoWhatTheyAreDoing(string $action): void
    {
        self::assertFalse($this->block(0, false, 42, $action)->shouldRender());
    }
}
