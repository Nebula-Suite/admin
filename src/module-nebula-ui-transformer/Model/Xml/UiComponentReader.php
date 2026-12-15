<?php

declare(strict_types=1);

namespace Nebula\UiTransformer\Model\Xml;

class UiComponentReader
{
    public function read(string $filePath): UiComponentDocument
    {
        if (!is_file($filePath)) {
            throw new \InvalidArgumentException('UI component XML file not found: ' . $filePath);
        }

        $domDocument = new \DOMDocument();
        $domDocument->preserveWhiteSpace = false;
        $domDocument->formatOutput = false;

        $previousValue = libxml_use_internal_errors(true);
        $loaded = $domDocument->load($filePath);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($previousValue);

        if (!$loaded || !$domDocument->documentElement instanceof \DOMElement) {
            $message = 'Unable to parse UI component XML: ' . $filePath;
            if (!empty($errors)) {
                $message .= ' (' . trim($errors[0]->message) . ')';
            }

            throw new \RuntimeException($message);
        }

        return new UiComponentDocument($filePath, $domDocument, new \DOMXPath($domDocument));
    }
}
