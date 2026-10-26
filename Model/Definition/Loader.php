<?php

declare(strict_types=1);

namespace Nebula\Component\Model\Definition;

class Loader
{
    /**
     * What a definition type or id may look like: letters, digits, underscore. Nothing else.
     *
     * Both segments are spliced into a filesystem path below, and the id arrives straight from
     * the request in Grid/Data, Grid/Export and Form/{Load,Save,Validate}. Without this check
     * `id=../../../../composer` reads `<module>/view/adminhtml/grid/../../../../composer.json`
     * — any .json file PHP can read, parsed and rendered as a definition. Every shipped
     * definition id is [a-z0-9_]; the pattern is deliberately no wider than that, and it is
     * enforced here, at the one place ids become paths, rather than in each caller.
     *
     * The `D` modifier is load-bearing, and is what makes the first line true: without it `$`
     * also matches before a trailing newline, so `product_listing\n` satisfied a pattern
     * documented as refusing everything but letters, digits and underscore (Nebula-Admin#271).
     */
    private const SEGMENT_PATTERN = '/^[A-Za-z0-9_]+$/D';

    public function __construct(
        private readonly \Magento\Framework\Module\Dir\Reader $dirReader,
        private readonly \Magento\Framework\Filesystem\Driver\File $fileDriver,
        private readonly \Magento\Framework\Module\ModuleListInterface $moduleList,
        private readonly \Psr\Log\LoggerInterface $logger
    ) {
    }

    /**
     * Load definition files from all modules for the given type and id.
     *
     * @param string $type
     * @param string $id
     * @return array
     */
    public function load(string $type, string $id): array
    {
        $this->assertSegment($type, 'type');
        $this->assertSegment($id, 'id');

        $definitions = [];

        foreach ($this->moduleList->getNames() as $moduleName) {
            $moduleDir = $this->dirReader->getModuleDir('', $moduleName);
            $filePath = $moduleDir . '/view/adminhtml/' . $type . '/' . $id . '.json';

            try {
                if ($this->fileDriver->isExists($filePath)) {
                    $content = $this->fileDriver->fileGetContents($filePath);
                    $parsed = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
                    if (!is_array($parsed) || !str_starts_with(ltrim($content), '{')) {
                        throw new \UnexpectedValueException('Definition must be a JSON object: ' . $filePath);
                    }
                    $definitions[] = $parsed;
                }
            } catch (\Magento\Framework\Exception\FileSystemException $e) {
                $this->logger->warning('FileSystemException while loading definition file.', [
                    'file' => $filePath,
                    'type' => $type,
                    'id' => $id,
                    'exception' => $e->getMessage(),
                ]);
                throw $e;
            }
        }

        return $definitions;
    }

    /**
     * Refuse a type or id that could leave the definition directory. The message does not echo
     * the value: the rejected string is attacker-controlled and the log line already has it.
     *
     * @throws \InvalidArgumentException
     */
    private function assertSegment(string $value, string $what): void
    {
        if (preg_match(self::SEGMENT_PATTERN, $value) === 1) {
            return;
        }

        $this->logger->warning('Rejected a Nebula definition ' . $what . ' that is not [A-Za-z0-9_].', [
            $what => $value,
        ]);

        throw new \InvalidArgumentException(
            'A Nebula definition ' . $what . ' may only contain letters, digits and underscores.'
        );
    }
}
