<?php

declare(strict_types=1);

namespace Nebula\Media\Console\Command;

use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Nebula\Media\Model\Index\MediaIndexer;
use Nebula\Media\Model\ResourceModel\AssetIndex;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Build the media listing index.
 *
 * The media page reads this index instead of walking the filesystem, so a library that has never
 * been indexed shows an empty page with a "not indexed" notice rather than a wrong one. Running
 * this is therefore part of installing the feature, not an optimisation to apply later, which is
 * why it prints what to do next rather than just a count.
 *
 * Safe to run repeatedly and safe to interrupt. A directory whose mtime has not moved since the
 * last run is skipped without being read, and each directory is written before the next is read,
 * so an interrupted run leaves the finished directories correct and the rest merely stale.
 *
 * `--force` exists because a directory's mtime does not change when a file inside it is edited in
 * place. The per-file mtime check still catches that on any directory we do walk; `--force` is what
 * makes us walk them all.
 */
class IndexMediaCommand extends Command
{
    private const ARG_PATH = 'path';
    private const OPT_FORCE = 'force';

    public function __construct(
        private readonly MediaIndexer $indexer,
        private readonly AssetIndex $assetIndex,
        private readonly State $appState
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('nebula:media:index')
            ->setDescription('Build the Nebula media listing index')
            ->addArgument(
                self::ARG_PATH,
                InputArgument::OPTIONAL,
                'Media-relative subtree to index, e.g. "wysiwyg". Defaults to the whole media root.',
                ''
            )
            ->addOption(
                self::OPT_FORCE,
                'f',
                InputOption::VALUE_NONE,
                'Walk every directory even if its mtime has not moved, and re-read every file'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // The indexer resolves media paths and reads config; both want a real area. Set rather
        // than assumed, because a CLI process has none by default and the failure is obscure.
        try {
            $this->appState->setAreaCode(Area::AREA_ADMINHTML);
        } catch (Throwable) {
            // Already set by another command in the same process. Not a problem.
        }

        $root = (string) $input->getArgument(self::ARG_PATH);
        $force = (bool) $input->getOption(self::OPT_FORCE);

        $started = microtime(true);
        $directories = 0;
        $skipped = 0;
        $files = 0;
        $updated = 0;
        $removed = 0;

        $output->writeln(sprintf(
            '<info>Indexing %s</info>%s',
            $root === '' ? 'the whole media root' : $root,
            $force ? ' (forced)' : ''
        ));

        try {
            foreach ($this->indexer->reindex($root, $force) as $result) {
                $directories++;

                if ($result['skipped']) {
                    $skipped++;
                    continue;
                }

                $files += $result['files'];
                $updated += $result['updated'];
                $removed += $result['removed'];

                if ($output->isVerbose()) {
                    $output->writeln(sprintf(
                        '  %s: %d file(s), %d updated, %d removed',
                        $result['directory'],
                        $result['files'],
                        $result['updated'],
                        $result['removed']
                    ));
                }
            }
        } catch (Throwable $exception) {
            // Whatever was written before this point is correct and stays. Say so, because the
            // obvious assumption on a failed index is that it has to be started again.
            $output->writeln('<error>Indexing stopped: ' . $exception->getMessage() . '</error>');
            $output->writeln('Directories already indexed are up to date; re-run to continue.');

            return Command::FAILURE;
        }

        $summary = $this->assetIndex->getSummary();

        $output->writeln(sprintf(
            '<info>Done in %.1fs.</info> %d director%s walked, %d unchanged and skipped.',
            microtime(true) - $started,
            $directories - $skipped,
            $directories - $skipped === 1 ? 'y' : 'ies',
            $skipped
        ));
        $output->writeln(sprintf(
            '  %d file(s) seen, %d row(s) written, %d row(s) removed.',
            $files,
            $updated,
            $removed
        ));
        $output->writeln(sprintf(
            '  Index now holds %d browsable asset(s) across %d director%s.',
            $summary['assets'],
            $summary['directories'],
            $summary['directories'] === 1 ? 'y' : 'ies'
        ));

        if ($summary['assets'] === 0) {
            // The likeliest cause by far, and it is a config question rather than a bug.
            $output->writeln(
                '<comment>No browsable assets. Only folders in '
                . 'system/media_storage_configuration/allowed_resources/media_gallery_image_folders '
                . 'are listed; everything else is indexed but hidden.</comment>'
            );
        }

        return Command::SUCCESS;
    }
}
