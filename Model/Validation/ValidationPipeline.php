<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Validation;

use Nebula\CrudGenerator\Model\Generator\GeneratedFile;

class ValidationPipeline
{
    public function __construct(
        private readonly PhpLintValidator $phpLint,
        private readonly JsonSchemaValidator $jsonSchema,
        private readonly XmlXsdValidator $xmlXsd,
    ) {
    }

    /**
     * @param GeneratedFile[] $files
     */
    public function validate(array $files): ValidationResult
    {
        $result = new ValidationResult();
        $result->merge($this->phpLint->validate($files));
        $result->merge($this->jsonSchema->validate($files));
        $result->merge($this->xmlXsd->validate($files));
        return $result;
    }
}
