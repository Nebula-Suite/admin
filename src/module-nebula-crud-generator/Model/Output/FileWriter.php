<?php

declare(strict_types=1);

namespace Nebula\CrudGenerator\Model\Output;

use Nebula\CrudGenerator\Model\Generator\GeneratedFile;

class FileWriter
{
    /**
     * @param GeneratedFile[] $files
     * @return string[] written absolute paths
     */
    public function write(array $files, string $baseDir, bool $force): array
    {
        $this->assertNoPathTraversal($files);

        if (!$force) {
            $collisions = $this->collisions($files, $baseDir);
            if ($collisions !== []) {
                throw new \RuntimeException(
                    "Refusing to overwrite existing files (use --force):\n  " . implode("\n  ", $collisions)
                );
            }
        }

        $written = [];
        // Original contents of files that existed BEFORE this run, so a mid-run
        // failure can restore them instead of deleting them (critical under
        // --force, where $written includes pre-existing, overwritten files).
        $backup = [];
        foreach ($files as $file) {
            $target = rtrim($baseDir, '/') . '/' . $file->relativePath;

            if (!array_key_exists($target, $backup) && is_file($target)) {
                $original = @file_get_contents($target);
                if ($original !== false) {
                    $backup[$target] = $original;
                }
            }

            $dir = dirname($target);
            if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                $this->rollBack($written, $backup);
                throw new \RuntimeException(
                    $this->rollBackMessage(sprintf('Could not create directory "%s".', $dir), $written, $backup)
                );
            }
            if (file_put_contents($target, $file->contents) === false) {
                $this->rollBack($written, $backup);
                throw new \RuntimeException(
                    $this->rollBackMessage(sprintf('Failed to write "%s".', $target), $written, $backup)
                );
            }
            $written[] = $target;
        }
        return $written;
    }

    /**
     * Undo a failed run. Files this run OVERWROTE are restored to their original
     * contents (from the backup); files this run newly CREATED are deleted. This
     * matters under --force: $written includes files that already existed, and
     * deleting those (the naive rollback) destroyed the user's module instead of
     * restoring it. Directories created along the way are left (empty dirs are
     * harmless). Best-effort: restore/unlink failures are swallowed so the
     * original failure is the one that surfaces.
     *
     * @param string[] $written absolute paths written so far
     * @param array<string, string> $backup path => original contents (pre-existing files only)
     */
    private function rollBack(array $written, array $backup): void
    {
        foreach ($written as $path) {
            if (array_key_exists($path, $backup)) {
                @file_put_contents($path, $backup[$path]);
            } elseif (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * @param string[] $written
     * @param array<string, string> $backup
     */
    private function rollBackMessage(string $reason, array $written, array $backup): string
    {
        $restored = 0;
        $removed = 0;
        foreach ($written as $path) {
            if (array_key_exists($path, $backup)) {
                $restored++;
            } else {
                $removed++;
            }
        }

        return sprintf(
            '%s Rolled back: removed %d newly-created file(s) and restored %d overwritten file(s).',
            $reason,
            $removed,
            $restored
        );
    }

    /**
     * @param GeneratedFile[] $files
     */
    private function assertNoPathTraversal(array $files): void
    {
        foreach ($files as $file) {
            if (preg_match('#(^|/)\.\.(/|$)#', $file->relativePath)) {
                throw new \RuntimeException(sprintf(
                    'Refusing to write outside the target directory: "%s" contains a ".." path segment.',
                    $file->relativePath
                ));
            }
        }
    }

    /**
     * @param GeneratedFile[] $files
     * @return string[]
     */
    public function collisions(array $files, string $baseDir): array
    {
        $collisions = [];
        foreach ($files as $file) {
            $target = rtrim($baseDir, '/') . '/' . $file->relativePath;
            if (is_file($target)) {
                $collisions[] = $file->relativePath;
            }
        }
        return $collisions;
    }
}
