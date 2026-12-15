<?php

declare(strict_types=1);

namespace Nebula\Component\Console\Command;

use Nebula\Component\Model\Diagnostics\UncompiledLessCheck;
use Nebula\Component\Model\Diagnostics\UtilityCoverageCheck;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `nebula:css:check` — every raw Tailwind utility an enabled module's admin
 * markup uses, against the stylesheet the admin actually loads.
 *
 * Exit 1 when anything is emitted nowhere, so it can gate a deploy or a CI
 * job. `nebula:doctor` prints the same numbers as one line; this command is
 * the list.
 *
 * It also WARNS, without touching the exit code, about enabled modules that style the admin
 * through `_module.less`, which Nebula never compiles (#186). Third parties by name, core counted:
 * measured on one install, 12 of the 14 modules shipping admin Less were `Magento_*`, and a
 * warning that is 86% noise gets skimmed. That warning is here rather than in
 * a gate because the affected population is third-party extensions on a merchant's install, which
 * only a command running on that install can see. See {@see UncompiledLessCheck}.
 */
class CssCheckCommand extends Command
{
    private const OPTION_MODULE = 'module';

    public function __construct(
        private readonly UtilityCoverageCheck $coverage,
        private readonly UncompiledLessCheck $less,
        ?string $name = null
    ) {
        parent::__construct($name);
    }

    protected function configure(): void
    {
        $this->setName('nebula:css:check')
            ->setDescription(
                'Report Tailwind utilities used by enabled modules\' admin markup that no loaded stylesheet emits'
            )
            ->addOption(
                self::OPTION_MODULE,
                'm',
                InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY,
                'Only these modules (Vendor_Module); repeatable'
            );
    }

    /**
     * Name every enabled module whose admin Less Nebula will never compile.
     *
     * Deliberately does not touch the return value. Owner decision 2026-09-19: this warns. A
     * module shipping Less is not doing anything wrong, it is using a route that stopped working,
     * and the person who needs to know is the one holding the install.
     */
    private function warnAboutLess(OutputInterface $output): void
    {
        ['third_party' => $findings, 'core' => $core] = $this->less->partition();

        if ($findings === [] && $core === []) {
            return;
        }

        $output->writeln('');

        if ($findings !== []) {
            $output->writeln(sprintf(
                '<comment>%d module(s) style the admin through Less, which Nebula never compiles. '
                . 'These screens render unstyled and nothing is logged:</comment>',
                count($findings)
            ));
            $output->writeln('');

            foreach ($findings as $module => $path) {
                $output->writeln(sprintf('  %-44s %s', $module, $path));
            }
        }

        // Counted, not named: core ships admin Less almost everywhere and Nebula replaces those
        // screens by design. Measured 12 of 14 on one install, which is enough noise to get the
        // whole warning skimmed. The number still says the check looked at them.
        if ($core !== []) {
            $output->writeln('');
            $output->writeln(sprintf(
                '%d Magento core module(s) also ship admin Less. Expected: Nebula replaces those '
                . 'screens, so they are counted rather than listed.',
                count($core)
            ));
        }

        if ($findings === []) {
            return;
        }

        $output->writeln('');
        $output->writeln(
            'Nebula\'s admin theme does not inherit Magento\'s Less pipeline. Ship the same rules as '
            . 'plain CSS at <info>view/adminhtml/web/css/module.css</info>, which is collected from every '
            . 'enabled module and needs no build step, and write them over the '
            . '<info>--nebula-*</info> tokens with literal fallbacks.'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $only = $input->getOption(self::OPTION_MODULE);
        $findings = $this->coverage->findings($only === [] ? null : $only);

        if ($findings['stylesheet'] === null) {
            $output->writeln('<error>No built stylesheet found: css/dist/app.css is missing from the admin theme.</error>');
            $output->writeln('Run <info>npm run build:css</info> in the theme, or install the packaged theme.');
            $this->warnAboutLess($output);

            return Command::FAILURE;
        }

        $output->writeln('');
        $output->writeln(sprintf(
            'Stylesheet: <info>%s</info> (%d class selectors)',
            $findings['stylesheet'],
            $findings['emitted']
        ));
        $output->writeln('');
        $output->writeln(sprintf('%-44s %6s %8s %8s', 'module', 'files', 'classes', 'missing'));

        $problems = [];
        foreach ($findings['modules'] as $module) {
            $count = count($module['missing']);
            $output->writeln(sprintf(
                '%-44s %6d %8d <fg=%s>%8d</>',
                $module['module'],
                $module['files'],
                $module['used'],
                $count === 0 ? 'green' : 'red',
                $count
            ));

            foreach ($module['missing'] as $token => $files) {
                $problems[] = sprintf(
                    '  %-30s %-28s %s',
                    $module['module'],
                    $token,
                    implode(', ', array_slice(array_unique($files), 0, 2))
                );
            }
        }

        $this->warnAboutLess($output);

        if ($problems === []) {
            $output->writeln('');
            $output->writeln('<info>Every admin utility in scope is emitted.</info>');

            return Command::SUCCESS;
        }

        $output->writeln('');
        $output->writeln('<error>Admin classes used but emitted nowhere. These render as nothing at all:</error>');
        $output->writeln('');
        foreach ($problems as $line) {
            $output->writeln($line);
        }
        $output->writeln('');
        $output->writeln(
            'Either build a project stylesheet that scans the module (<info>build-css.mjs --project</info> into a '
            . 'child theme), ship the classes in the module\'s own <info>view/adminhtml/web/css/*.css</info>, or use '
            . 'Nebula\'s component vocabulary (<info>.nebula-btn</info>, <info>.nebula-alert</info>) instead of a raw utility.'
        );

        return Command::FAILURE;
    }
}
