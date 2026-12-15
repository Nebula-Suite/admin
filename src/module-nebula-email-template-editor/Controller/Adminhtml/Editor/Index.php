<?php

declare(strict_types=1);

namespace Nebula\EmailTemplateEditor\Controller\Adminhtml\Editor;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\PageFactory;

/**
 * The Nebula email editor page.
 *
 * One route serves all three editing modes — `template` (default), `header`,
 * `footer` — switched via the `mode` request param; `id` additionally selects
 * an existing DB template in `template` mode
 * (`nebulaemail/editor/id/{id}` / bare `nebulaemail/editor` for a new one).
 * `Block\Adminhtml\Editor` reads both directly off the request and builds the
 * page's config blob; this controller only owns page chrome.
 */
class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Email::template';

    /** @var array<string,string> mode => page title, mirrors Block\Adminhtml\Editor's mode sanitization. */
    private const MODE_TITLES = [
        'header' => 'Edit Email Header',
        'footer' => 'Edit Email Footer',
        'template' => 'Email Template Editor',
    ];

    public function __construct(
        Context $context,
        private readonly PageFactory $resultPageFactory
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Nebula_Menu::marketing_email_templates');

        $mode = (string) $this->getRequest()->getParam('mode', 'template');
        $title = self::MODE_TITLES[$mode] ?? self::MODE_TITLES['template'];
        $resultPage->getConfig()->getTitle()->prepend((string) __($title));

        return $resultPage;
    }
}
