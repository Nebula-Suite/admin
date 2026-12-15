<?php

declare(strict_types=1);

namespace Nebula\Grid\Console\Command;

use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Indexer\IndexerRegistry;
use Nebula\Grid\Model\Category\TreeIntegrity;
use Nebula\Grid\Model\Category\TreeInvariant;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Detect and repair category tree inconsistencies, in whichever direction the evidence points.
 *
 *   bin/magento nebula:catalog:fix-category-tree --dry-run   # report only
 *   bin/magento nebula:catalog:fix-category-tree             # repair + reindex
 *
 * This replaces `fix-category-paths` and `fix-category-parents`, which were the same job split by
 * *assumed* direction: one rebuilt `path` from `parent_id`, the other `parent_id` from `path`, and
 * running the wrong one on the wrong damage moved categories for real. Direction is no longer the
 * operator's guess — {@see TreeInvariant} decides it per row from which two of the three columns
 * corroborate each other, so both kinds are repaired in one pass and neither can undo the other.
 */
class FixCategoryTree extends Command
{
    private const OPT_DRY_RUN = 'dry-run';

    public function __construct(
        private readonly TreeIntegrity $treeIntegrity,
        private readonly State $appState,
        private readonly IndexerRegistry $indexerRegistry,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName('nebula:catalog:fix-category-tree')
            ->setDescription('Detect and repair category parent_id/path/level inconsistencies.')
            ->addOption(
                self::OPT_DRY_RUN,
                null,
                InputOption::VALUE_NONE,
                'Report inconsistent categories without changing anything.'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->appState->setAreaCode(Area::AREA_ADMINHTML);
        } catch (\Throwable) {
            // Area already set.
        }

        $dryRun = (bool) $input->getOption(self::OPT_DRY_RUN);
        $plan = $this->treeIntegrity->repair($dryRun);

        if ($plan['repairs'] === [] && $plan['blocked'] === []) {
            $output->writeln('<info>Category tree is consistent. Nothing to repair.</info>');

            return Command::SUCCESS;
        }

        foreach ($plan['repairs'] as $finding) {
            $output->writeln($this->describe($finding, $dryRun));
        }

        foreach ($plan['blocked'] as $finding) {
            $output->writeln(sprintf(
                '<error>id=%d cannot be repaired automatically: parent_id=%d, path="%s", level=%d. '
                . 'No two columns agree, so the right answer is not in the row — check its children\'s '
                . 'paths and fix it by hand.</error>',
                $finding['entity_id'],
                $finding['parent_id'],
                $finding['path'],
                $finding['level']
            ));
        }

        if ($plan['repairs'] === []) {
            return Command::FAILURE;
        }

        if ($dryRun) {
            $output->writeln('<comment>Dry run: no changes made. Re-run without --dry-run to repair.</comment>');

            return Command::SUCCESS;
        }

        foreach (['catalog_category_product', 'catalog_product_category'] as $indexerId) {
            try {
                $this->indexerRegistry->get($indexerId)->reindexAll();
            } catch (\Throwable $e) {
                $output->writeln('<error>Reindex ' . $indexerId . ' failed: ' . $e->getMessage() . '</error>');
            }
        }
        $output->writeln('<info>Repaired and reindexed. Flush the cache to refresh the storefront.</info>');

        return $plan['blocked'] === [] ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * @param array<string, mixed> $finding
     */
    private function describe(array $finding, bool $dryRun): string
    {
        $verb = $dryRun ? 'would fix' : 'fixed';

        if ($finding['kind'] === TreeInvariant::PARENT_DRIFT) {
            return sprintf(
                '  <comment>%s</comment> id=%d parent_id %d -> %d  (path "%s" and level %d agree)',
                $verb,
                $finding['entity_id'],
                $finding['parent_id'],
                $finding['correct_parent'],
                $finding['path'],
                $finding['level']
            );
        }

        return sprintf(
            '  <comment>%s</comment> id=%d path "%s" -> "%s"  (parent_id %d and level agree)',
            $verb,
            $finding['entity_id'],
            $finding['path'],
            $finding['correct_path'],
            $finding['parent_id']
        );
    }
}
