<?php

declare(strict_types=1);

namespace Nebula\Media\Controller\Adminhtml\Gallery;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\PageFactory;

/**
 * The Media page.
 *
 * Magento's own gallery (`media_gallery/media/index`) is a Knockout UI
 * component, so under a theme with no RequireJS it renders an empty page.
 * `NebulaMenu` removed the menu entry rather than link to a blank screen, which
 * left the admin with no way to browse media outside an editor — the picker
 * existed, but only ever as a modal opened from a field.
 *
 * This is the same picker with the dialog taken off: one route, one layout
 * handle, and the shared browser partial. Nothing about media handling is new
 * here; the controllers under `Adminhtml\Browser` already did the work.
 */
class Index extends Action implements HttpGetActionInterface
{
    /**
     * Same resource as core's gallery, so a role that could see one can see the
     * other and nothing has to be re-granted.
     */
    public const ADMIN_RESOURCE = 'Magento_Cms::media_gallery';

    public function __construct(
        Context $context,
        private readonly PageFactory $resultPageFactory
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        $resultPage = $this->resultPageFactory->create();
        $resultPage->setActiveMenu('Nebula_Menu::content_media_gallery');
        // "Media", matching the menu item. Pages / Blocks / Widgets / Design are all single
        // nouns; "Media Gallery" read as a tool the way "Widget Instances" used to, and it
        // was also half of the pair of names this page and Nebula Pro's Media Manager used to
        // split between them.
        $resultPage->getConfig()->getTitle()->prepend(__('Media'));

        return $resultPage;
    }
}
