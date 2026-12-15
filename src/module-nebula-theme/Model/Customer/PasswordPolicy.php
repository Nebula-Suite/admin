<?php

declare(strict_types=1);

namespace Nebula\Theme\Model\Customer;

use Magento\Customer\Api\AccountManagementInterface;
use Magento\Customer\Model\AccountManagement;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Stdlib\StringUtils;

/**
 * The four rules core applies to a customer password, restated.
 *
 * Restated rather than called, because `AccountManagement::checkPasswordStrength()`
 * is `protected` and there is no public seam onto it. So this reads the same two
 * config paths and enforces the same four rules, and the tests assert each one
 * separately: a password an administrator sets must not be weaker than one the
 * storefront would have refused from the customer.
 *
 * The extension this feature follows checks the minimum length and nothing else,
 * which is how an admin-set password ends up below the store's own policy with
 * nothing reporting it.
 *
 * {@see describe()} exists so the hint under the field and the check behind it
 * cannot drift: the dialog states the rule this class is about to enforce.
 */
class PasswordPolicy
{
    /**
     * @param \Magento\Framework\App\Config\ScopeConfigInterface $scopeConfig
     * @param \Magento\Framework\Stdlib\StringUtils $string
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StringUtils $string
    ) {
    }

    /**
     * Refuse a password core would refuse.
     *
     * @param string $password
     * @return void
     * @throws \Magento\Framework\Exception\InputException
     */
    public function validate(string $password): void
    {
        $length = $this->string->strlen($password);

        if ($length > AccountManagementInterface::MAX_PASSWORD_LENGTH) {
            throw new InputException(
                __(
                    'Please enter a password with at most %1 characters.',
                    AccountManagementInterface::MAX_PASSWORD_LENGTH
                )
            );
        }

        $minimum = $this->getMinimumLength();

        if ($length < $minimum) {
            throw new InputException(
                __('The password needs at least %1 characters. Create a new password and try again.', $minimum)
            );
        }

        if ($this->string->strlen(trim($password)) !== $length) {
            throw new InputException(
                __("The password can't begin or end with a space. Verify the password and try again.")
            );
        }

        $required = $this->getRequiredCharacterClasses();

        if ($this->countCharacterClasses($password) < $required) {
            throw new InputException(
                __(
                    'Minimum of different classes of characters in password is %1.'
                    . ' Classes of characters: Lower Case, Upper Case, Digits, Special Characters.',
                    $required
                )
            );
        }
    }

    /**
     * The policy as a sentence, for the hint under the field.
     *
     * @return string
     */
    public function describe(): string
    {
        return (string) __(
            'At least %1 characters, from at least %2 of: lower case, upper case, digits, special characters.',
            $this->getMinimumLength(),
            $this->getRequiredCharacterClasses()
        );
    }

    /**
     * @return int
     */
    public function getMinimumLength(): int
    {
        return (int) $this->scopeConfig->getValue(AccountManagement::XML_PATH_MINIMUM_PASSWORD_LENGTH);
    }

    /**
     * @return int
     */
    public function getRequiredCharacterClasses(): int
    {
        return (int) $this->scopeConfig->getValue(
            AccountManagement::XML_PATH_REQUIRED_CHARACTER_CLASSES_NUMBER
        );
    }

    /**
     * How many of the four classes the password draws on.
     *
     * @param string $password
     * @return int
     */
    private function countCharacterClasses(string $password): int
    {
        $classes = 0;

        foreach (['/[0-9]+/', '/[A-Z]+/', '/[a-z]+/', '/[^a-zA-Z0-9]+/'] as $pattern) {
            if (preg_match($pattern, $password)) {
                $classes++;
            }
        }

        return $classes;
    }
}
