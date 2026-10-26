<?php

declare(strict_types=1);

namespace Nebula\Media\Block\Adminhtml;

use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Magento\Cms\Helper\Wysiwyg\Images;

/**
 * The media surface's config, injected into the always-present picker modal.
 *
 * {@see Gallery} extends this for the standalone page, so the two cannot list different
 * endpoints. Capabilities are added on the way out by
 * {@see \Nebula\Media\Plugin\CapabilityConfig} rather than here, which is what keeps this
 * block from having to know that Nebula Pro exists.
 *
 * `getConfigJson()` is public and non-final on purpose: it is that plugin's interception point.
 *
 * THE BLOCK SUPPLIES ITS OWN BODY. `scripts.phtml` and `media/gallery.phtml` ask for the browser
 * and the delete dialog through {@see getBrowserHtml()} and {@see getDeleteDialogHtml()}, and if
 * the host did not declare them in layout this block builds them.
 *
 * That is a correction, and the bug it fixes is worth recording. Both templates used to pull the
 * browser in with a raw `include`, so they were self-contained: a host only had to declare THIS
 * block. Making the browser a real block (so contributions have somewhere to land) turned that
 * into a dependency on two aliased children, and the children were added to the two layout files
 * in this package and nowhere else. `module-nebula-cms` declares its own instance of this block,
 * because the CMS editor runs on the `admin-empty` page layout which has no `before.body.end` for
 * this package's `default.xml` to target, and that instance had no children. The result was a
 * picker modal on the CMS editor rendering its head and footer around nothing at all, with no
 * error anywhere: image upload in the editor simply stopped working.
 *
 * A shared layout handle does not fix that. The two hosts put this block in different containers
 * (`before.body.end` here, `js` there) under different names, so there is no single declaration
 * both can include, and the one that broke lives in another package. A block that can build its
 * own body needs nothing from the host but the block itself, which is the contract `scripts.phtml`
 * had all along.
 */
class Assets extends Template
{
    /** @var array<string, array{0: class-string, 1: string}> alias => [block class, template] */
    private const PICKER_PARTS = [
        'browser' => [Browser::class, 'Nebula_Media::media/browser.phtml'],
        'delete_dialog' => [Template::class, 'Nebula_Media::media/delete-dialog.phtml'],
    ];

    public function __construct(
        Context $context,
        private readonly Json $json,
        private readonly FormKey $formKey,
        private readonly Images $imagesHelper,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function shouldLoadAssets(): bool
    {
        return true;
    }

    public function getConfigJson(): string
    {
        return $this->json->serialize([
            'treeUrl' => $this->getUrl('nebulamedia/browser/tree'),
            'contentsUrl' => $this->getUrl('nebulamedia/browser/contents'),
            'uploadUrl' => $this->getUrl('nebulamedia/browser/upload'),
            'createDirectoryUrl' => $this->getUrl('nebulamedia/browser/createDirectory'),
            'deleteDirectoryUrl' => $this->getUrl('nebulamedia/browser/deleteDirectory'),
            'renameDirectoryUrl' => $this->getUrl('nebulamedia/browser/renameDirectory'),
            'deleteFileUrl' => $this->getUrl('nebulamedia/browser/deleteFile'),
            'renameUrl' => $this->getUrl('nebulamedia/browser/rename'),
            'moveUrl' => $this->getUrl('nebulamedia/browser/move'),
            'saveAltTextUrl' => $this->getUrl('nebulamedia/browser/saveAltText'),
            'formKey' => $this->formKey->getFormKey(),
            'defaultPathId' => $this->imagesHelper->idEncode('wysiwyg'),
        ]);
    }

    /**
     * The browser body: folder tree, grid, detail panel.
     */
    public function getBrowserHtml(): string
    {
        return $this->renderPickerPart('browser');
    }

    /**
     * The delete confirmation, positioned inside whichever frame hosts the browser.
     */
    public function getDeleteDialogHtml(): string
    {
        return $this->renderPickerPart('delete_dialog');
    }

    /**
     * Render a layout-declared child, or build it when the host declared none.
     *
     * Checked by child BLOCK rather than by empty HTML: a host that declares a child which
     * legitimately renders nothing would otherwise get it built a second time. Checked at render
     * time rather than in `_prepareLayout()` because a nested child is generated after its parent,
     * so during the parent's `_prepareLayout()` a layout-declared child does not exist yet and
     * every host would get a duplicate.
     *
     * A host that DOES declare the child keeps it, which is what preserves the stable
     * `nebula.media.browser` name that contributed capabilities target with `referenceBlock`. A
     * host that does not gets a working, contribution-free picker, which is exactly what the
     * always-present modal is meant to be.
     */
    private function renderPickerPart(string $alias): string
    {
        if ($this->getChildBlock($alias)) {
            return $this->getChildHtml($alias);
        }

        [$class, $template] = self::PICKER_PARTS[$alias];

        return $this->getLayout()
            ->createBlock($class, '', ['data' => ['template' => $template]])
            ->toHtml();
    }
}
