<?php

declare(strict_types=1);

namespace Nebula\Core\Plugin;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Framework\View\Result\Page as ResultPage;
use Nebula\Core\Model\Config\Source\MenuPosition;
use Nebula\Core\Model\Config\Theme;

/**
 * Marks the admin body with the configured menu position, as a class and as an attribute.
 *
 * Until #277 this appended its token to the return of
 * `Page\Config\Renderer::renderElementAttributes()`, which is already a finished
 * `name="value" name="value"` string. The token therefore landed BESIDE the class attribute rather
 * than inside it, as a bare `nebula-menu-sidebar=""`, and `body.nebula-menu-top` never matched a
 * single element. Two rules had never applied: the horizontal-overflow guard in `app.css` and the
 * sidebar-toggle rule in `topbar.css`. Nothing errored, nothing was logged, and a grep found the
 * token in the CSS and in the rendered HTML, which is why it survived.
 *
 * Writing through `Page\Config` instead of through the renderer's output is what makes the class a
 * class. The page config owns the body's attributes and knows `class` is a list.
 *
 * **The bare attribute is kept deliberately.** It is the only marker on the page that is not also a
 * styling hook, so a test can assert the menu position without asserting a class that CSS may
 * legitimately move; #274's browser check reads exactly that. Emitting both costs one attribute
 * and keeps the two audiences apart.
 */
class AddMenuPositionBodyClass
{
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
    ) {
    }

    /**
     * @param ResultPage $subject
     * @param ResponseInterface $response
     * @return void
     */
    public function beforeRenderResult(ResultPage $subject, ResponseInterface $response): void
    {
        $position = $this->scopeConfig->getValue(Theme::XML_PATH_MENU_POSITION) ?: MenuPosition::SIDEBAR;
        $marker = 'nebula-menu-' . $position;

        // The page's own config, taken off the result being rendered rather than from the object
        // manager: the class has to land on the instance this page will render, and a second shared
        // instance would take the grant nowhere while reporting nothing.
        $config = $subject->getConfig();

        $config->addBodyClass($marker);
        $config->setElementAttribute(PageConfig::ELEMENT_TYPE_BODY, $marker, '');
    }
}
