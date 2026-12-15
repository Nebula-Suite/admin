<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Validation;

use JsonSchema\Validator;
use Nebula\CrudGenerator\Model\Generator\GeneratedFile;

class JsonSchemaValidator
{
    public function __construct(
        private readonly string $gridSchemaPath,
        private readonly string $formSchemaPath,
    ) {
    }

    /**
     * @param GeneratedFile[] $files
     */
    public function validate(array $files): ValidationResult
    {
        $result = new ValidationResult();
        foreach ($files as $file) {
            if (!$file->isJson()) {
                continue;
            }
            $schemaPath = $this->schemaFor($file->relativePath);
            if ($schemaPath === null) {
                continue;
            }
            $data = json_decode($file->contents);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $result->addIssue($file->relativePath, 'Invalid JSON: ' . json_last_error_msg());
                continue;
            }
            $validator = new Validator();
            $validator->validate($data, (object) ['$ref' => 'file://' . realpath($schemaPath)]);
            if (!$validator->isValid()) {
                foreach ($validator->getErrors() as $error) {
                    $result->addIssue($file->relativePath, $error['property'] . ': ' . $error['message']);
                }
            }
        }
        return $result;
    }

    private function schemaFor(string $path): ?string
    {
        if (str_contains($path, '/grid/')) {
            return $this->gridSchemaPath;
        }
        if (str_contains($path, '/form/')) {
            return $this->formSchemaPath;
        }
        return null;
    }
}
