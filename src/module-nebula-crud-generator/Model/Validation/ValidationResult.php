<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Validation;

class ValidationResult
{
    /** @var array<int, array{path: string, message: string}> */
    private array $issues = [];

    public function addIssue(string $path, string $message): void
    {
        $this->issues[] = ['path' => $path, 'message' => $message];
    }

    public function isValid(): bool
    {
        return $this->issues === [];
    }

    /**
     * @return array<int, array{path: string, message: string}>
     */
    public function issues(): array
    {
        return $this->issues;
    }

    public function merge(ValidationResult $other): void
    {
        foreach ($other->issues() as $issue) {
            $this->issues[] = $issue;
        }
    }
}
