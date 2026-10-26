<?php

declare(strict_types=1);

namespace Nebula\Media\Model\Pdf;

interface PdfSanitizerInterface
{
    /**
     * Rewrites a PDF in place without its active content. Never throws and never removes the file:
     * when it cannot sanitize, the original stays as uploaded.
     *
     * @param string $path
     * @return bool True when the file was rewritten.
     */
    public function sanitize(string $path): bool;
}
