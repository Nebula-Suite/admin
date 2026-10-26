<?php

declare(strict_types=1);

namespace Nebula\Media\Plugin;

use Magento\Cms\Model\Wysiwyg\Images\Storage;
use Nebula\Media\Model\Index\MediaIndexer;

/**
 * Core makes a thumbnail of every upload by opening it as an image, which throws for a PDF
 * after the file is already saved and turns a good upload into an error.
 */
class SkipThumbnailForFiles
{
    /**
     * @param Storage $subject
     * @param callable $proceed
     * @param string $source
     * @param bool $keepRatio
     * @return string|false
     */
    public function aroundResizeFile(Storage $subject, callable $proceed, $source, $keepRatio = true)
    {
        $extension = strtolower((string) pathinfo((string) $source, PATHINFO_EXTENSION));

        if (in_array($extension, MediaIndexer::FILE_EXTENSIONS, true)) {
            return false;
        }

        return $proceed($source, $keepRatio);
    }
}
