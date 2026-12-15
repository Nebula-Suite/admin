<?php

declare(strict_types=1);

namespace Nebula\User\Plugin;

use Magento\Backend\Controller\Adminhtml\System\Account\Save;
use Magento\Framework\App\RequestInterface;
use Nebula\Component\Model\Diagnostics\InertNoticePreference;
use Nebula\User\Model\OptionSource\InertNoticeChoice;

/**
 * Persists the Account Setting screen's diagnostics choice (#325).
 *
 * Core's account save writes a fixed set of user columns and knows nothing
 * about this field, so the value would be posted and dropped. It is not a
 * column either: it belongs in `admin_user.extra`, the same per-admin store
 * menu pinning uses, so it is written here rather than by widening core's
 * save.
 *
 * `before` and not `after`: core's controller redirects, and on a validation
 * failure it redirects back with the input still unsaved. Reading the request
 * before it runs keeps this independent of which way that goes, and writing a
 * display preference is not something a wrong current-password should undo.
 */
class SaveInertNoticeChoice
{
    public function __construct(
        private readonly InertNoticePreference $preference
    ) {
    }

    /**
     * @param \Magento\Backend\Controller\Adminhtml\System\Account\Save $subject
     * @return void
     */
    public function beforeExecute(Save $subject): void
    {
        /** @var RequestInterface $request */
        $request = $subject->getRequest();

        if (!$request->isPost()) {
            return;
        }

        $posted = $request->getPostValue('nebula_inert_notice');
        if ($posted === null) {
            // The field is absent whenever this screen is not the Nebula form
            // (another theme, or a POST from somewhere else). Absent is not the
            // same as "inherit", so nothing is written.
            return;
        }

        $this->preference->save(match ((string) $posted) {
            InertNoticeChoice::SHOW => true,
            InertNoticeChoice::HIDE => false,
            default => null,
        });
    }
}
