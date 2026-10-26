<?php

declare(strict_types=1);

namespace Nebula\Theme\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Form\Block\EavForm;
use Nebula\Form\Model\Field\EavScope;

/**
 * The "Set Product as New" row's store-view question, which the generic field row cannot ask for it.
 */
class NewDates implements ArgumentInterface
{
    public function __construct(
        private readonly EavScope $eavScope
    ) {
    }

    /**
     * Whether a date follows the default at this store view, as core's "Use Default Value" box shows it.
     *
     * @param EavForm $form
     * @param string $code
     * @return bool|null Null where core offers no box: the default scope, a new product, a global attribute.
     */
    public function inheritsDefault(EavForm $form, string $code): ?bool
    {
        $attribute = $form->getAttribute($code);

        return $attribute === null
            ? null
            : $this->eavScope->inheritsDefault($form->getEntityTypeCode(), $form->getEntity(), $attribute);
    }
}
