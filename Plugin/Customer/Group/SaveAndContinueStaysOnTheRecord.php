<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin\Customer\Group;

use Magento\Customer\Controller\Adminhtml\Group\Save;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultInterface;
use Nebula\Theme\Model\Customer\Group\LastSavedGroup;

/**
 * Makes Customer Group's Save and Continue actually continue.
 *
 * `Magento\Customer\Controller\Adminhtml\Group\Save::execute` has no `back`
 * handling at all. Its success path is `setPath('customer/group')`
 * unconditionally, and the only branch that reaches `customer/group/edit` is
 * the `catch`. So the button saved the record and went to the grid: Save
 * wearing a second label.
 *
 * Every other screen Nebula puts that button on works, because core's other
 * save controllers read `getParam('back')` — which is exactly why this one is
 * easy to miss. It was found by completing the action, not by reading code.
 *
 * WHY THE VALUE IS NOT `edit`. `form-shell.phtml` calls
 * `saveWithBack($refs.form, 'continue')`, so the posted value is `continue`.
 * Core is inconsistent about what it expects there — `mage/backend/form.js`
 * writes `back: 'edit'`, CMS Page and CMS Block switch on `continue`,
 * `close` and `duplicate` — so nothing here compares the value. Any non-empty
 * `back` means stay on the record, which is the only thing every producer of
 * that parameter agrees on. `form.ts` REMOVES the input entirely for a plain
 * Save, so absence is unambiguous.
 *
 * WHY THE ID COMES FROM A SECOND PLUGIN. On an edit the request carries `id`.
 * On a create it does not, and core throws away the entity the repository
 * returns, so there is nothing on the controller naming the row it just made.
 * {@see RecordLastSavedGroup} notes it on the way past.
 *
 * That holder is also the success signal. The controller performs exactly one
 * save, a save that throws never returns, and on failure core already redirects
 * to the edit page with the message. So an empty holder means leave core's
 * redirect alone, in every case.
 */
class SaveAndContinueStaysOnTheRecord
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly LastSavedGroup $lastSavedGroup
    ) {
    }

    /**
     * @param \Magento\Customer\Controller\Adminhtml\Group\Save $subject
     * @param \Magento\Framework\Controller\ResultInterface $result
     * @return \Magento\Framework\Controller\ResultInterface
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterExecute(Save $subject, ResultInterface $result): ResultInterface
    {
        // A forward, not a redirect, is core's "no tax class was posted" branch.
        if (!$result instanceof Redirect) {
            return $result;
        }

        if ((string) $this->request->getParam('back', '') === '') {
            return $result;
        }

        $groupId = $this->lastSavedGroup->getId();
        if ($groupId === null) {
            return $result;
        }

        $result->setPath('customer/group/edit', ['id' => $groupId]);

        return $result;
    }
}
