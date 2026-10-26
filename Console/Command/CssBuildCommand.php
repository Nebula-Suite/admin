<?php

declare(strict_types=1);

namespace Nebula\Component\Console\Command;

use Nebula\Component\Model\Css\ProjectEntryWriter;
use Nebula\Component\Model\Css\ProjectStylesheet;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * `nebula:css:build` — build the admin stylesheet for THIS install.
 *
 * Nebula ships one compiled stylesheet with the utilities its own build saw.
 * A third-party module's utilities are in it only if they happen to be in the
 * no-build vocabulary, or if a developer ran `build-css.mjs --project` into a
 * child theme. This is the merchant-facing version of that second route: it
 * composes an entry from the enabled modules, runs the theme's own build
 * script with Node, and writes `pub/media/nebula/app.css`, which the root
 * template serves instead of the packaged file for as long as it exists.
 *
 * It needs Node and the theme's `node_modules` (`npm ci` in the theme's
 * `web/`). When either is missing it says so and exits non-zero; the packaged
 * stylesheet keeps serving, so a failed build costs nothing but the utilities
 * it would have added. `--clear` goes back to the packaged file.
 */
class CssBuildCommand extends Command
{
    private const OPT_OUT = 'out';
    private const OPT_NODE = 'node';
    private const OPT_INCLUDE_CORE = 'include-core';
    private const OPT_DRY_RUN = 'dry-run';
    private const OPT_CLEAR = 'clear';

    public function __construct(
        private readonly ProjectStylesheet $project,
        private readonly ProjectEntryWriter $entryWriter,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName('nebula:css:build')
            ->setDescription('Build the admin stylesheet with every enabled module scanned, and serve it instead of the packaged one')
            ->addOption(self::OPT_OUT, null, InputOption::VALUE_REQUIRED, 'Write the stylesheet here instead of pub/media/nebula/app.css (then nothing serves it for you)')
            ->addOption(self::OPT_NODE, null, InputOption::VALUE_REQUIRED, 'Node binary (default: $NEBULA_NODE, then `node` on PATH)')
            ->addOption(self::OPT_INCLUDE_CORE, null, InputOption::VALUE_NONE, 'Scan Magento_* and MageOS_* modules too')
            ->addOption(self::OPT_DRY_RUN, null, InputOption::VALUE_NONE, 'Write the entry and print the command; do not build')
            ->addOption(self::OPT_CLEAR, null, InputOption::VALUE_NONE, 'Remove the built stylesheet so the packaged one serves again');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($input->getOption(self::OPT_CLEAR)) {
            $removed = $this->project->remove();
            $output->writeln($removed
                ? '<info>Removed ' . $this->project->outputPath() . ' — the packaged stylesheet serves again.</info>'
                : 'Nothing to remove: no built stylesheet at ' . $this->project->outputPath() . '.');
            $output->writeln('Clear the page caches so the link changes: <info>bin/magento cache:clean block_html full_page</info>');

            return Command::SUCCESS;
        }

        $themeWeb = $this->project->themeWebDir();
        if ($themeWeb === null || !is_file($themeWeb . '/build-css.mjs')) {
            $output->writeln('<error>The Nebula theme (adminhtml/Nebula/backend) is not registered, or its web/build-css.mjs is missing.</error>');

            return Command::FAILURE;
        }

        $tailwind = $themeWeb . '/node_modules/.bin/tailwindcss';
        if (!is_file($tailwind)) {
            $output->writeln('<error>The theme\'s Node dependencies are not installed, so there is nothing to build with.</error>');
            $output->writeln('Install them once, then run this command again:');
            $output->writeln('  <info>cd ' . $themeWeb . ' && npm ci</info>');
            $output->writeln('Until then the packaged stylesheet keeps serving; nothing is broken, the extra utilities are simply not there.');

            return Command::FAILURE;
        }

        $node = $this->findNode((string) ($input->getOption(self::OPT_NODE) ?? ''));
        if ($node === null) {
            $output->writeln('<error>Node was not found.</error> Pass <info>--node=/path/to/node</info>, set <info>NEBULA_NODE</info>, or put `node` on the PATH of the user running this.');
            $output->writeln(
                'Alternatives that need no Node on this machine: build on another one with '
                . '`npm run build:css:project -- --out <child theme>/web/css/dist/app.css` and pick '
                . 'that child under Nebula › Settings › Admin Theme, or ship the classes in '
                . 'your module\'s view/adminhtml/web/css/module.css.'
            );

            return Command::FAILURE;
        }

        $out = (string) ($input->getOption(self::OPT_OUT) ?: $this->project->outputPath());
        $entryPath = $this->project->entryPath();
        $entry = $this->entryWriter->compose(dirname($entryPath), $themeWeb . '/css/source/app.css', (bool) $input->getOption(self::OPT_INCLUDE_CORE));

        if (!is_dir(dirname($entryPath)) && !@mkdir(dirname($entryPath), 0775, true)) {
            $output->writeln('<error>Cannot create ' . dirname($entryPath) . '</error>');

            return Command::FAILURE;
        }
        file_put_contents($entryPath, $entry['content']);
        if (!is_dir(dirname($out)) && !@mkdir(dirname($out), 0775, true)) {
            $output->writeln('<error>Cannot create ' . dirname($out) . '</error>');

            return Command::FAILURE;
        }

        $command = [$node, 'build-css.mjs', '--entry', $entryPath, '--out', $out];
        $output->writeln(sprintf(
            'Entry: %s (%d module(s)%s scanned)',
            $entryPath,
            count($entry['modules']),
            $entry['themes'] === [] ? '' : ', ' . count($entry['themes']) . ' theme(s)'
        ));

        if ($input->getOption(self::OPT_DRY_RUN)) {
            $output->writeln('Would run, in ' . $themeWeb . ':');
            $output->writeln('  <info>' . implode(' ', array_map('escapeshellarg', $command)) . '</info>');

            return Command::SUCCESS;
        }

        $process = new Process($command, $themeWeb, null, null, 300);
        $started = microtime(true);
        $process->run(function (string $type, string $buffer) use ($output): void {
            if ($output->isVerbose()) {
                $output->write($buffer);
            }
        });

        if (!$process->isSuccessful()) {
            $output->writeln('<error>The build failed (exit ' . $process->getExitCode() . ').</error>');
            $output->writeln(trim($process->getErrorOutput() . "\n" . $process->getOutput()));
            $output->writeln('The packaged stylesheet keeps serving.');

            return Command::FAILURE;
        }

        $bytes = (int) @filesize($out);
        $isServed = realpath($out) === realpath($this->project->outputPath()) || $out === $this->project->outputPath();
        if ($isServed) {
            $this->project->writeManifest([
                'built_at' => date('c'),
                'seconds' => round(microtime(true) - $started, 2),
                'bytes' => $bytes,
                'sha1' => (string) @sha1_file($out),
                'modules' => $entry['modules'],
                'themes' => $entry['themes'],
                'include_core' => (bool) $input->getOption(self::OPT_INCLUDE_CORE),
                'theme_web' => $themeWeb,
                'entry' => $entryPath,
            ]);
        }

        $output->writeln(sprintf(
            '<info>Built %s</info> (%s KB, %.1fs).',
            $out,
            number_format($bytes / 1024, 1),
            microtime(true) - $started
        ));
        if ($isServed) {
            $output->writeln('The admin serves it instead of the packaged stylesheet from the next request. Clear the page caches so cached pages pick up the new link:');
            $output->writeln('  <info>bin/magento cache:clean block_html full_page</info>');
            $output->writeln('Run this again after enabling or disabling a module, or after upgrading Nebula; <info>--clear</info> goes back to the packaged file.');
        } else {
            $output->writeln('Written outside pub/media/nebula/, so nothing serves it automatically.');
        }

        return Command::SUCCESS;
    }

    private function findNode(string $option): ?string
    {
        foreach ([$option, (string) getenv('NEBULA_NODE')] as $candidate) {
            if ($candidate !== '' && is_executable($candidate)) {
                return $candidate;
            }
        }

        return (new ExecutableFinder())->find('node');
    }
}
