<?php

declare(strict_types=1);

namespace Nebula\Media\Plugin;

use Magento\Cms\Model\Wysiwyg\Images\Storage;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * Core trusts a `file` upload's extension and declared MIME, so a renamed executable passes as a
 * PDF. This looks at the bytes and the size before core saves anything.
 */
class ValidatePdfUpload
{
    public const XML_PATH_MAX_SIZE_MB = 'nebula_media/upload/pdf_max_size_mb';

    private const DEFAULT_MAX_SIZE_MB = 10;
    private const MIME_TYPE = 'application/pdf';
    private const SIGNATURE = '%PDF-';

    public function __construct(private readonly ScopeConfigInterface $scopeConfig)
    {
    }

    /**
     * @param Storage $subject
     * @param string $targetPath
     * @param string|null $type Upload type; only `file` is checked.
     * @return array{0: string, 1: string|null}
     * @throws LocalizedException When the upload is not a PDF within the size limit.
     */
    public function beforeUploadFile(Storage $subject, $targetPath, $type = null): array
    {
        $upload = $_FILES['image'] ?? null;

        if ($type === 'file' && is_array($upload) && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $this->assertSize((int) ($upload['size'] ?? 0));
            $this->assertPdf((string) ($upload['tmp_name'] ?? ''), (string) ($upload['type'] ?? ''));
        }

        return [$targetPath, $type];
    }

    /**
     * @param int $bytes
     * @throws LocalizedException
     */
    private function assertSize(int $bytes): void
    {
        $limitMb = (int) $this->scopeConfig->getValue(self::XML_PATH_MAX_SIZE_MB) ?: self::DEFAULT_MAX_SIZE_MB;

        if ($bytes > $limitMb * 1024 * 1024) {
            throw new LocalizedException(__('The PDF is larger than the %1 MB limit.', $limitMb));
        }
    }

    /**
     * @param string $path Temporary upload path.
     * @param string $declaredMime What the browser said the file is.
     * @throws LocalizedException
     */
    private function assertPdf(string $path, string $declaredMime): void
    {
        $head = is_readable($path) ? (string) file_get_contents($path, false, null, 0, strlen(self::SIGNATURE)) : '';
        $detected = is_readable($path) ? (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path) : '';

        if ($head !== self::SIGNATURE || $detected !== self::MIME_TYPE || $declaredMime !== self::MIME_TYPE) {
            throw new LocalizedException(__('The file is not a valid PDF.'));
        }
    }
}
