<?php

declare(strict_types=1);

namespace Nebula\UiBridge\Console\Command;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\State as AppState;
use Magento\Framework\Config\ScopeInterface;
use Magento\Framework\Filesystem;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Nebula\UiBridge\Engine\Walker\AssembledConfigExtractor;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class CaptureFixturesCommand extends Command
{
    public function __construct(
        private readonly UiComponentFactory $uiComponentFactory,
        private readonly AssembledConfigExtractor $extractor,
        private readonly Filesystem $filesystem,
        private readonly AppState $appState,
        private readonly ObjectManagerInterface $objectManager,
        private readonly ConfigLoaderInterface $configLoader,
        private readonly ScopeInterface $scope
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('nebula:ui:capture-fixtures')
            ->setDescription('Capture assembled UI component config arrays as JSON test fixtures.')
            ->addArgument('name', InputArgument::REQUIRED, 'UI component name, e.g. cms_block_listing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->appState->setAreaCode('adminhtml');
        } catch (\Throwable) {
            // already set
        }
        $this->objectManager->configure($this->configLoader->load('adminhtml'));
        $this->scope->setCurrentScope('adminhtml');
        $name = (string) $input->getArgument('name');

        $component = $this->uiComponentFactory->create($name);
        $component->prepare();

        $assembled = $this->extractor->extract($component);

        $rel = 'app/code/Nebula/UiBridge/Test/Unit/_fixtures/captured/' . $name . '.assembled.json';
        $rootDir = $this->filesystem->getDirectoryWrite(DirectoryList::ROOT);
        $rootDir->writeFile($rel, \json_encode($assembled, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $output->writeln('<info>Wrote fixture:</info> ' . $rel);
        return Command::SUCCESS;
    }
}
