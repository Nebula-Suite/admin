<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Validation;

use Nebula\CrudGenerator\Model\Generator\GeneratedFile;

class PhpLintValidator
{
    /**
     * @param GeneratedFile[] $files
     */
    public function validate(array $files): ValidationResult
    {
        $result = new ValidationResult();
        foreach ($files as $file) {
            if (!$file->isPhp()) {
                continue;
            }
            $base = tempnam(sys_get_temp_dir(), 'crudgen');
            $tmp = $base . '.php';
            file_put_contents($tmp, $file->contents);
            // Use PHP_BINARY (the interpreter running this process) rather than the bare
            // "php" command: on hosts where "php" resolves to a version-switcher wrapper
            // script (e.g. MageBox), the wrapper's re-entrancy guard rejects a second
            // invocation from within an already-wrapped PHP process (such as PHPUnit).
            $output = [];
            exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($tmp) . ' 2>&1', $output, $code);
            if (is_file($tmp)) {
                unlink($tmp);
            }
            if (is_file($base)) {
                unlink($base);
            }
            if ($code !== 0) {
                $result->addIssue($file->relativePath, trim(implode("\n", $output)));
            }
        }
        return $result;
    }
}
