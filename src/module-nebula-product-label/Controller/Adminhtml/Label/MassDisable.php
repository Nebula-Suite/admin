<?php

declare(strict_types=1);

namespace Nebula\ProductLabel\Controller\Adminhtml\Label;

use Magento\Framework\Phrase;
use Nebula\ProductLabel\Api\V1\Data\LabelInterface;

class MassDisable extends AbstractMassAction
{
    protected function applyTo(LabelInterface $label): void
    {
        $label->setIsActive(false);
        $this->repository->save($label);
    }

    protected function successMessage(int $count): Phrase
    {
        return __('%1 product label(s) were disabled.', $count);
    }
}
