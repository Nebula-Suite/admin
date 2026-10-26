<?php

declare(strict_types=1);

namespace Nebula\Theme\Plugin;

use Magento\Catalog\Controller\Adminhtml\Product\Gallery\Upload;
use Magento\Catalog\Model\Product\Media\Config as ProductMediaConfig;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Filesystem;
use Magento\Framework\Image\AdapterFactory;
use Magento\MediaStorage\Model\File\UploaderFactory;
use Psr\Log\LoggerInterface;
use Nebula\Theme\Model\ProductImageFormats;

/**
 * Lets the product gallery accept the formats this install can actually process.
 *
 * Magento's controller holds its allowlist in a hardcoded `private $allowedMimeTypes` with no
 * constructor argument and no accessor, so there is nothing for di.xml or a plugin to widen —
 * measured 2026-08-21. `execute()` is public, which leaves this seam and no other.
 *
 * It is deliberately NOT a rewrite of `execute()`. Anything Magento already accepts takes Magento's
 * own path untouched, so jpg/png/gif uploads are not affected by this file existing. Only a format
 * Magento refuses and {@see ProductImageFormats} vouches for is handled here, and any failure at all
 * falls through to `$proceed()` — so the worst case is the behaviour that was there before, never
 * something worse. Same bargain as Nebula Image's `NebulaOwnedUpload` makes for the media library.
 *
 * The response shape is Magento's, reproduced because the JS on the other end is Magento's too: the
 * `.tmp` suffix on `file` and the tmp-media `url` are what the product form's uploader reads. The
 * `catalog_product_gallery_upload_image_after` event is dispatched for the same reason — anything
 * listening for an uploaded product image should not care which formats we added.
 *
 * On a default install this does nothing: the Gd2 adapter vouches for no modern format, so
 * `isModernFormat()` is false for everything and every upload goes to `$proceed()`.
 */
class WidenProductGalleryUpload
{
    public function __construct(
        private readonly ProductImageFormats $formats,
        private readonly UploaderFactory $uploaderFactory,
        private readonly AdapterFactory $adapterFactory,
        private readonly Filesystem $filesystem,
        private readonly ProductMediaConfig $productMediaConfig,
        private readonly RawFactory $resultRawFactory,
        private readonly EventManager $eventManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param Upload $subject
     * @param callable $proceed
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function aroundExecute(Upload $subject, callable $proceed)
    {
        if (!$this->formats->isModernFormat($this->uploadedExtension())) {
            return $proceed();
        }

        try {
            return $this->upload($subject);
        } catch (\Throwable $e) {
            // Never leave the merchant worse off than Magento's own refusal message.
            $this->logger->info('Nebula: product gallery upload fell back to Magento: ' . $e->getMessage());

            return $proceed();
        }
    }

    /**
     * The extension of the posted file, or '' when there is nothing to look at. Read from $_FILES
     * rather than from the request, because the uploader has not run yet and this has to answer
     * before anything is validated or moved.
     */
    private function uploadedExtension(): string
    {
        $name = $_FILES['image']['name'] ?? null;

        if (!is_string($name) || $name === '') {
            return '';
        }

        return strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
    }

    /**
     * @return \Magento\Framework\Controller\ResultInterface
     */
    private function upload(Upload $subject)
    {
        $uploader = $this->uploaderFactory->create(['fileId' => 'image']);
        $uploader->setAllowedExtensions($this->formats->getExtensions());
        // The same content-based gate Magento applies. The adapter reaching this line is one that
        // vouched for the format, so this validates rather than rejecting on sight.
        $uploader->addValidateCallback(
            'catalog_product_image',
            $this->adapterFactory->create(),
            'validateUploadFile'
        );
        $uploader->setAllowRenameFiles(true);
        // Dispersion ON: product images live at /a/b/name.ext and the catalog's media config
        // assumes it. This is the one place the media library's upload service could not be reused.
        $uploader->setFilesDispersion(true);

        $result = $uploader->save(
            $this->filesystem->getDirectoryRead(DirectoryList::MEDIA)
                ->getAbsolutePath($this->productMediaConfig->getBaseTmpMediaPath())
        );

        if (!is_array($result) || empty($result['file'])) {
            throw new \RuntimeException('The upload returned no file.');
        }

        $this->eventManager->dispatch(
            'catalog_product_gallery_upload_image_after',
            ['result' => $result, 'action' => $subject]
        );

        unset($result['tmp_name'], $result['path']);
        $result['url'] = $this->productMediaConfig->getTmpMediaUrl($result['file']);
        $result['file'] = $result['file'] . '.tmp';

        $response = $this->resultRawFactory->create();
        $response->setHeader('Content-type', 'text/plain');
        $response->setContents(json_encode($result));

        return $response;
    }
}
