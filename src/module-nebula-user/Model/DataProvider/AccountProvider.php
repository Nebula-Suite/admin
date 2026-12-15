<?php

declare(strict_types=1);

namespace Nebula\User\Model\DataProvider;

use Magento\Backend\Model\Auth\Session;
use Nebula\Component\Api\V1\FormDataProviderInterface;
use Nebula\Component\Model\Diagnostics\InertNoticePreference;
use Nebula\User\Model\OptionSource\InertNoticeChoice;

/**
 * Form data for Account Setting: the signed-in administrator's own record.
 *
 * The only converted form with no identifier anywhere. There is no row to pick
 * and no id in the route, because the record is always whoever is asking, so the
 * subject comes from the auth session rather than from params.
 *
 * Neither password field is ever populated. `password` is the new one and starts
 * empty by design, and `current_password` is the identity check the save
 * controller demands before it will apply anything.
 */
class AccountProvider implements FormDataProviderInterface
{
    public function __construct(
        private readonly Session $authSession,
        private readonly InertNoticePreference $inertNoticePreference
    ) {
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function getData(array $config, array $params = []): array
    {
        $user = $this->authSession->getUser();

        if ($user === null) {
            return [];
        }

        // Read the columns by name rather than through magic getters. Magento
        // turns getFirstName() into `first_name`, and the column is `firstname`,
        // so the getters that look right return nothing at all.
        return [
            'user_id' => (string) $user->getId(),
            'username' => (string) $user->getData('username'),
            'firstname' => (string) $user->getData('firstname'),
            'lastname' => (string) $user->getData('lastname'),
            'email' => (string) $user->getData('email'),
            'interface_locale' => (string) $user->getData('interface_locale'),
            // #325. Their stored answer, not the resolved outcome: the select has
            // an inherit option and showing it as Always/Never would turn merely
            // opening this screen into a permanent choice.
            'nebula_inert_notice' => match ($this->inertNoticePreference->stored()) {
                true => InertNoticeChoice::SHOW,
                false => InertNoticeChoice::HIDE,
                null => InertNoticeChoice::INHERIT,
            },
        ];
    }
}
