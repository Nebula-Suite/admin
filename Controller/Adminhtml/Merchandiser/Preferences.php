<?php

declare(strict_types=1);

namespace Nebula\Merchandiser\Controller\Adminhtml\Merchandiser;

use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Psr\Log\LoggerInterface;
use Nebula\Merchandiser\Controller\Adminhtml\AbstractJsonAction;
use Nebula\Merchandiser\Model\Preference\UserPreferences;

/**
 * Store the signed-in admin's merchandiser preferences.
 * `nebula/merchandiser/preferences`.
 *
 * Returns the *effective* set rather than what was posted, because the model
 * clamps: asking for 4000 products per page and being told 100 is the answer
 * the client needs in order to render honestly.
 */
class Preferences extends AbstractJsonAction implements HttpPostActionInterface
{
    public function __construct(
        Context $context,
        JsonFactory $jsonFactory,
        LoggerInterface $logger,
        private readonly UserPreferences $preferences
    ) {
        parent::__construct($context, $jsonFactory, $logger);
    }

    protected function handle(): array
    {
        return ['preferences' => $this->preferences->save($this->jsonBody())];
    }
}
