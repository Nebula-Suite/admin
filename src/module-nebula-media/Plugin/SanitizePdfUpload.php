<?php

declare(strict_types=1);

namespace Nebula\Media\Plugin;

use Magento\Cms\Model\Wysiwyg\Images\Storage;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\Media\Model\Pdf\PdfSanitizerInterface;

/**
 * Optionally strips active content from an uploaded PDF before core saves it. Runs after
 * ValidatePdfUpload, so only a file already known to be a PDF within the size cap gets here.
 */
class SanitizePdfUpload
{
    public const XML_PATH_ENABLED = 'nebula_media/upload/pdf_sanitize';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly PdfSanitizerInterface $sanitizer
    ) {
    }

    /**
     * @param Storage $subject
     * @param string $targetPath
     * @param string|null $type Upload type; only `file` is sanitized.
     * @return array{0: string, 1: string|null}
     */
    public function beforeUploadFile(Storage $subject, $targetPath, $type = null): array
    {
        $upload = $_FILES['image'] ?? null;

        if (
            $type === 'file'
            && is_array($upload)
            && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
            && $this->scopeConfig->isSetFlag(self::XML_PATH_ENABLED)
            && $this->sanitizer->sanitize((string) ($upload['tmp_name'] ?? ''))
        ) {
            clearstatcache(true, $upload['tmp_name']);
            $_FILES['image']['size'] = filesize($upload['tmp_name']);
        }

        return [$targetPath, $type];
    }
}
