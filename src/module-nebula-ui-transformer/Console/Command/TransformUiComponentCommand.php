<?php

declare(strict_types=1);

namespace Nebula\UiTransformer\Console\Command;

use Magento\Framework\Console\Cli;
use Nebula\UiTransformer\Model\MigrationRunner;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class TransformUiComponentCommand extends Command
{
    private const ARGUMENT_PATH = 'path';
    private const OPTION_OUTPUT_DIR = 'output-dir';

    public function __construct(
        private readonly MigrationRunner $migrationRunner
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('nebula:ui:transform')
            ->setDescription('Generate draft Nebula JSON and layout stubs from Magento UI component XML')
            ->addArgument(
                self::ARGUMENT_PATH,
                InputArgument::REQUIRED,
                'Module path, ui_component directory, or single ui_component XML file'
            )
            ->addOption(
                self::OPTION_OUTPUT_DIR,
                null,
                InputOption::VALUE_REQUIRED,
                'Optional output directory. Defaults to var/nebula-ui-transformer/<source-name>'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $path = (string) $input->getArgument(self::ARGUMENT_PATH);
        $outputDir = $input->getOption(self::OPTION_OUTPUT_DIR);
        $outputDir = is_string($outputDir) && $outputDir !== '' ? $outputDir : null;

        try {
            $summary = $this->migrationRunner->run($path, $outputDir);
        } catch (\Throwable $exception) {
            $output->writeln('<error>' . $exception->getMessage() . '</error>');

            return Cli::RETURN_FAILURE;
        }

        $output->writeln('<info>Source:</info> ' . $summary['source']['sourcePath']);
        $output->writeln('<info>Output:</info> ' . $summary['outputDir']);
        $output->writeln('<info>Components:</info> ' . (string) count($summary['components']));
        $output->writeln('');

        foreach ($summary['components'] as $component) {
            $output->writeln(sprintf(
                '<comment>%s</comment> [%s]',
                $component['componentName'],
                $component['draftType']
            ));
            $output->writeln('  JSON: ' . $component['jsonPath']);

            if (!empty($component['layoutPaths'])) {
                foreach ($component['layoutPaths'] as $layoutPath) {
                    $output->writeln('  Layout: ' . $layoutPath);
                }
            }

            if (!empty($component['warnings'])) {
                foreach ($component['warnings'] as $warning) {
                    $output->writeln('  Warning: ' . $warning);
                }
            }

            $output->writeln('');
        }

        $output->writeln('<info>Done.</info>');

        return Cli::RETURN_SUCCESS;
    }
}
