<?php

declare(strict_types=1);

namespace Nebula\Component\Console\Command;

use Magento\Framework\App\Filesystem\DirectoryList;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\Process;

/** A supported command lifecycle for setup DI, raw validation and the complete definition manifest. */
class DeployCompileCommand extends Command
{
    public function __construct(private readonly DirectoryList $directoryList)
    {
        parent::__construct('nebula:deploy:compile');
    }

    protected function configure(): void
    {
        $this->setDescription('Compile Magento DI, validate Nebula sources, then publish the full definitions manifest.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $root = $this->directoryList->getRoot();
        foreach (['setup:di:compile', 'nebula:lint', 'nebula:compile'] as $command) {
            $output->writeln('<info>Running ' . $command . '</info>');
            // Fresh processes ensure setup's preparation runs and subsequent steps use the new DI configuration.
            $process = new Process([PHP_BINARY, $root . '/bin/magento', $command, '--no-interaction'], $root);
            $process->setTimeout(null);
            $status = $process->run(static function (string $type, string $buffer) use ($output): void {
                $output->write($buffer);
            });
            if ($status !== 0) {
                return $status;
            }
        }
        return Command::SUCCESS;
    }
}
