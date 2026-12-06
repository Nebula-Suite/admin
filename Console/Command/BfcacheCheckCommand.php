<?php

declare(strict_types=1);

namespace Nebula\System\Console\Command;

use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Nebula\System\Model\Bfcache\Checker;
use Nebula\System\Model\Bfcache\StatusStore;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Probes the storefront for headers that block the browser back/forward cache.
 *
 *   bin/magento nebula:bfcache:check
 *
 * Exits 1 when a counted page is blocked. The result also drives the admin notice.
 */
class BfcacheCheckCommand extends Command
{
    public function __construct(
        private readonly Checker $checker,
        private readonly StatusStore $status,
        private readonly State $appState,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName('nebula:bfcache:check')
            ->setDescription('Check whether storefront pages can use the browser back/forward cache.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->appState->setAreaCode(Area::AREA_ADMINHTML);
        } catch (\Throwable) {
            // Area already set.
        }

        $results = $this->checker->check();
        $table = new Table($output);
        $table->setHeaders(['Page', 'Visitor', 'HTTP', 'FPC', 'Cache-Control', 'Blocker', 'URL']);
        foreach ($results as $result) {
            $table->addRow([
                $result->page . ($result->counts ? '' : ' (not counted)'),
                $result->visitor,
                $result->status,
                $result->fpc ?: '-',
                $result->cacheControl ?: '-',
                $result->blockers === [] ? 'none' : implode(', ', $result->blockers),
                $result->url,
            ]);
        }
        $table->render();

        $blockers = $this->checker->blockers($results);
        $this->status->save($blockers);
        if ($blockers === []) {
            $output->writeln('<info>Pages can use the back/forward cache.</info>');

            return Command::SUCCESS;
        }
        $output->writeln('<error>Blocked: ' . implode(', ', $blockers) . '</error>');

        return Command::FAILURE;
    }
}
