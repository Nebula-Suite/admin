<?php

declare(strict_types=1);

namespace Nebula\LandingPage\Model\Source;

use Magento\ImportExport\Model\Import;
use Magento\ImportExport\Model\Source\Import\AbstractBehavior;

/**
 * Add/Update and Delete. Magento's Replace behavior has no meaning for a page that is matched by
 * URL key, so it is not offered.
 */
class ImportBehavior extends AbstractBehavior
{
    /**
     * @return array<string, \Magento\Framework\Phrase>
     */
    public function toArray()
    {
        return [
            Import::BEHAVIOR_ADD_UPDATE => __('Add/Update'),
            Import::BEHAVIOR_DELETE => __('Delete'),
        ];
    }

    public function getCode()
    {
        return 'nebula_landing_page';
    }
}
