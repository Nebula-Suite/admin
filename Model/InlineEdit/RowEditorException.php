<?php

declare(strict_types=1);

namespace Nebula\Grid\Model\InlineEdit;

/**
 * A refusal the admin is allowed to read.
 *
 * Separate from the generic failure path on purpose: these carry a message
 * written for the person who typed the value ("Identifier already exists"),
 * whereas anything else that goes wrong is logged and reported as a generic
 * failure so an internal detail never reaches the browser.
 */
class RowEditorException extends \Exception
{
    /**
     * @param string $message
     * @param array<string, string> $fieldErrors Column key => message, for errors that belong to one cell.
     */
    public function __construct(
        string $message,
        private readonly array $fieldErrors = []
    ) {
        parent::__construct($message);
    }

    /**
     * @param array<string, string> $fieldErrors
     */
    public static function forFields(array $fieldErrors): self
    {
        return new self((string) reset($fieldErrors), $fieldErrors);
    }

    /**
     * @return array<string, string>
     */
    public function getFieldErrors(): array
    {
        return $this->fieldErrors;
    }
}
