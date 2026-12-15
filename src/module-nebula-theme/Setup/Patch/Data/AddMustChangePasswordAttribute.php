<?php

declare(strict_types=1);

namespace Nebula\Theme\Setup\Patch\Data;

use Magento\Customer\Model\Customer;
use Magento\Customer\Setup\CustomerSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * `nebula_must_change_password`: this account is signed in on a password
 * somebody else chose.
 *
 * Magento has no such flag. Core can send a reset link, which the customer may
 * or may not use, and it can lock an account, which stops them entirely. There
 * is nothing in between, and "in between" is exactly where a support call
 * leaves an account: working, but on a credential an employee knows and read
 * out over a telephone.
 *
 * Set when an administrator sets a password, cleared the moment the customer
 * chooses their own. Nothing else writes it.
 */
class AddMustChangePasswordAttribute implements DataPatchInterface
{
    public const ATTRIBUTE = 'nebula_must_change_password';

    /**
     * @param \Magento\Framework\Setup\ModuleDataSetupInterface $moduleDataSetup
     * @param \Magento\Customer\Setup\CustomerSetupFactory $customerSetupFactory
     */
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly CustomerSetupFactory $customerSetupFactory
    ) {
    }

    /**
     * @return $this
     */
    public function apply(): self
    {
        $this->moduleDataSetup->startSetup();

        $customerSetup = $this->customerSetupFactory->create(['setup' => $this->moduleDataSetup]);

        $customerSetup->addAttribute(
            Customer::ENTITY,
            self::ATTRIBUTE,
            [
                'type' => 'int',
                'label' => 'Must Choose Their Own Password',
                'input' => 'boolean',
                'source' => \Magento\Eav\Model\Entity\Attribute\Source\Boolean::class,
                'required' => false,
                'default' => 0,
                'visible' => false,
                'user_defined' => false,
                'system' => false,
                'position' => 900,
                // Not on any form. An administrator does not set this by hand;
                // setting a password sets it, and the customer clears it.
                'used_in_forms' => [],
                'sort_order' => 900,
            ]
        );

        $this->moduleDataSetup->endSetup();

        return $this;
    }

    /**
     * @return array<int, string>
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @return array<int, string>
     */
    public function getAliases(): array
    {
        return ['Qoliber\\NebulaTheme\\Setup\\Patch\\Data\\AddMustChangePasswordAttribute'];
    }
}
