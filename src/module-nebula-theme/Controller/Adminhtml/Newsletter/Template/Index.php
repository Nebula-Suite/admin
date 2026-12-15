<?php

declare(strict_types=1);

namespace Nebula\Theme\Controller\Adminhtml\Newsletter\Template;

use Magento\Framework\App\Action\HttpGetActionInterface;

/**
 * Newsletter Templates listing, rendered as a NebulaGrid.
 *
 * The vendor controller adds the legacy `Magento\Newsletter\Block\Adminhtml\Template`
 * content block, which builds its grid child programmatically in
 * `_prepareLayout()`. That block is a plain `Backend\Block\Template` (not a
 * `Widget\Grid\Container`), so neither the RemoveLegacyGridBlocks plugin nor a
 * layout `remove` can suppress it, and it is added after `loadLayout()`.
 *
 * This override renders the page without adding that legacy block; the Nebula
 * grid is supplied by the `newsletter_template_index` layout handle. Wired via
 * a DI preference on the vendor Index controller (etc/adminhtml/di.xml).
 *
 * The vendor `?ajax` branch (which forwarded to the legacy grid action) is
 * dropped: the NebulaGrid reloads the full page rather than fetching a grid
 * fragment.
 */
class Index extends \Magento\Newsletter\Controller\Adminhtml\Template\Index implements HttpGetActionInterface
{
    /**
     * @return void
     */
    public function execute()
    {
        $this->_view->loadLayout();
        $this->_setActiveMenu('Magento_Newsletter::newsletter_template');
        $this->_addBreadcrumb(__('Newsletter Templates'), __('Newsletter Templates'));
        $this->_view->getPage()->getConfig()->getTitle()->prepend(__('Newsletter Templates'));
        $this->_view->renderLayout();
    }
}
